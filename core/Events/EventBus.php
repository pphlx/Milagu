<?php

declare(strict_types=1);

namespace Milagu\Core\Events;

use Milagu\Core\Db\Database;
use Throwable;

/**
 * Idempotent domain event bus + persistent outbox (milagu_events).
 * Enables decoupled cross-module workflows (e.g. billing.invoice.paid -> lms enrollment)
 * with zero cross-module SQL joins — works identically on 1-DB and multi-DB setups.
 */
final class EventBus
{
    /** @var array<string, list<array{id: string, handler: callable}>> */
    private array $listeners = [];

    private bool $tableReady = false;

    public function __construct(private readonly Database $db)
    {
    }

    public function subscribe(string $eventName, callable $handler, string $listenerId = ''): void
    {
        if (preg_match('/^[a-z][a-z0-9_]*\.[a-z][a-z0-9_.]*$/', $eventName) !== 1) {
            throw new \InvalidArgumentException('Invalid domain event name: ' . $eventName);
        }
        $this->listeners[$eventName][] = [
            'id' => $listenerId !== '' ? $listenerId : 'listener_' . (count($this->listeners[$eventName] ?? []) + 1),
            'handler' => $handler,
        ];
    }

    /**
     * Persists and dispatches an event idempotently.
     *
     * @param array<string, mixed> $payload
     * @return array{ok: bool, duplicate: bool, eventKey: string, dispatched: int, errors: list<string>}
     */
    public function emit(string $eventName, array $payload, ?string $idempotencyKey = null, int $version = 1): array
    {
        if (preg_match('/^[a-z][a-z0-9_]*\.[a-z][a-z0-9_.]*$/', $eventName) !== 1) {
            throw new \InvalidArgumentException('Invalid domain event name: ' . $eventName);
        }
        $this->ensureTable();

        $eventKey = $idempotencyKey !== null && trim($idempotencyKey) !== ''
            ? substr(trim($idempotencyKey), 0, 160)
            : $eventName . ':' . bin2hex(random_bytes(16));

        $existing = $this->db->fetchOne('SELECT id, status FROM milagu_events WHERE event_key = ?', [$eventKey]);
        if ($existing !== null) {
            return [
                'ok' => ($existing['status'] ?? '') === 'processed',
                'duplicate' => true,
                'eventKey' => $eventKey,
                'dispatched' => 0,
                'errors' => [],
            ];
        }

        $json = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($json === false) {
            throw new \RuntimeException('Failed to encode event payload as JSON.');
        }

        $now = gmdate('c');
        $this->db->execute(
            'INSERT INTO milagu_events (event_key, event_name, version, payload_json, status, attempts, created_at, processed_at, last_error)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$eventKey, $eventName, max(1, $version), $json, 'pending', 1, $now, null, '']
        );

        $dispatched = 0;
        $errors = [];
        $envelope = [
            'eventKey' => $eventKey,
            'name' => $eventName,
            'version' => max(1, $version),
            'payload' => $payload,
            'occurredAt' => $now,
        ];

        foreach ($this->listeners[$eventName] ?? [] as $listener) {
            try {
                ($listener['handler'])($envelope);
                $dispatched++;
            } catch (Throwable $e) {
                $errors[] = $listener['id'] . ': ' . $e->getMessage();
            }
        }

        $status = $errors === [] ? 'processed' : 'failed';
        $lastError = $errors === [] ? '' : substr(implode('; ', $errors), 0, 1000);
        $this->db->execute(
            'UPDATE milagu_events SET status = ?, processed_at = ?, last_error = ? WHERE event_key = ?',
            [$status, gmdate('c'), $lastError, $eventKey]
        );

        return [
            'ok' => $errors === [],
            'duplicate' => false,
            'eventKey' => $eventKey,
            'dispatched' => $dispatched,
            'errors' => $errors,
        ];
    }

    /** @return list<array<string, mixed>> */
    public function listEvents(int $limit = 50, ?string $eventName = null): array
    {
        $this->ensureTable();
        $limit = max(1, min(200, $limit));
        if ($eventName !== null && $eventName !== '') {
            return $this->db->fetchAll(
                "SELECT event_key, event_name, version, payload_json, status, attempts, created_at, processed_at, last_error
                 FROM milagu_events WHERE event_name = ? ORDER BY id DESC LIMIT {$limit}",
                [$eventName]
            );
        }
        return $this->db->fetchAll(
            "SELECT event_key, event_name, version, payload_json, status, attempts, created_at, processed_at, last_error
             FROM milagu_events ORDER BY id DESC LIMIT {$limit}"
        );
    }

    /**
     * Retries failed outbox events up to $maxAttempts (safe to run from tools/cron.php).
     *
     * @return array{retried: int, succeeded: int, failed: int}
     */
    public function retryFailed(int $maxAttempts = 5, int $limit = 50): array
    {
        $this->ensureTable();
        $maxAttempts = max(1, min(20, $maxAttempts));
        $limit = max(1, min(200, $limit));
        $rows = $this->db->fetchAll(
            "SELECT event_key, event_name, version, payload_json, attempts
             FROM milagu_events
             WHERE status = 'failed' AND attempts < ?
             ORDER BY id ASC LIMIT {$limit}",
            [$maxAttempts]
        );
        $retried = 0;
        $succeeded = 0;
        $failed = 0;
        foreach ($rows as $row) {
            $retried++;
            $key = (string) $row['event_key'];
            $name = (string) $row['event_name'];
            $payload = json_decode((string) $row['payload_json'], true);
            $envelope = [
                'eventKey' => $key,
                'name' => $name,
                'version' => (int) $row['version'],
                'payload' => is_array($payload) ? $payload : [],
                'occurredAt' => gmdate('c'),
                'retry' => true,
            ];
            $errors = [];
            foreach ($this->listeners[$name] ?? [] as $listener) {
                try {
                    ($listener['handler'])($envelope);
                } catch (Throwable $e) {
                    $errors[] = $listener['id'] . ': ' . $e->getMessage();
                }
            }
            $attempts = ((int) $row['attempts']) + 1;
            $status = $errors === [] ? 'processed' : 'failed';
            $lastError = $errors === [] ? '' : substr(implode('; ', $errors), 0, 1000);
            $this->db->execute(
                'UPDATE milagu_events SET status = ?, attempts = ?, processed_at = ?, last_error = ? WHERE event_key = ?',
                [$status, $attempts, gmdate('c'), $lastError, $key]
            );
            if ($errors === []) {
                $succeeded++;
            } else {
                $failed++;
            }
        }
        return ['retried' => $retried, 'succeeded' => $succeeded, 'failed' => $failed];
    }

    /** @return list<string> */
    public function registeredEvents(): array
    {
        $keys = array_keys($this->listeners);
        sort($keys);
        return $keys;
    }

    public function ensureTable(): void
    {
        if ($this->tableReady) {
            return;
        }
        $id = $this->db->autoIdColumn();
        $text = $this->db->textColumn();
        $sql = sprintf(
            'CREATE TABLE IF NOT EXISTS milagu_events (
                id %s,
                event_key VARCHAR(160) NOT NULL UNIQUE,
                event_name VARCHAR(120) NOT NULL,
                version INTEGER NOT NULL DEFAULT 1,
                payload_json %s NOT NULL,
                status VARCHAR(24) NOT NULL DEFAULT \'pending\',
                attempts INTEGER NOT NULL DEFAULT 0,
                created_at VARCHAR(40) NOT NULL,
                processed_at VARCHAR(40) NULL,
                last_error %s NOT NULL
            )',
            $id,
            $text,
            $text
        );
        $this->db->pdo()->exec($sql);
        $this->tableReady = true;
    }
}
