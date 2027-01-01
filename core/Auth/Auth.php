<?php

declare(strict_types=1);

namespace Milagu\Core\Auth;

use Milagu\Core\Db\Database;
use Milagu\Core\Support\AuditLog;

final class Auth
{
    public const AGENT_SCOPES = [
        'schema:read',
        'content:read',
        'draft:write',
        'content:delete',
        'media:write',
        'menus:write',
        'settings:write',
        'tokens:write',
        'theme:preview',
        'publish:approve',
        'rollback:run',
    ];

    /** @var list<string> */
    private array $extraScopes = [];

    public function __construct(
        private readonly Database $db,
        private readonly AuditLog $audit,
    ) {
    }

    /** Registers a module-owned Agent API scope (format '<module>:<action>'). */
    public function registerScope(string $scope): void
    {
        if (preg_match('/^[a-z][a-z0-9_-]{1,31}:[a-z][a-z0-9_-]{1,31}$/', $scope) !== 1) {
            return;
        }
        if (!in_array($scope, self::AGENT_SCOPES, true) && !in_array($scope, $this->extraScopes, true)) {
            $this->extraScopes[] = $scope;
        }
    }

    /** @return list<string> */
    public function allAgentScopes(): array
    {
        return array_values(array_unique(array_merge(self::AGENT_SCOPES, $this->extraScopes)));
    }

    public static function hashPassword(string $password): string
    {
        $algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
        return password_hash($password, $algo);
    }

    public function createUser(string $email, string $password, string $name, string $role = 'admin'): int
    {
        $this->db->execute(
            'INSERT INTO users (email, password_hash, name, role, created_at) VALUES (?, ?, ?, ?, ?)',
            [strtolower(trim($email)), self::hashPassword($password), trim($name), $role, gmdate('c')]
        );
        return (int) $this->db->lastInsertId();
    }

    /** @var string|null Precomputed dummy hash to equalize unknown-user login timing. */
    private static ?string $dummyHash = null;

    /** @return array<string, mixed>|null */
    public function attemptLogin(string $email, string $password): ?array
    {
        $user = $this->db->fetchOne(
            'SELECT id, email, password_hash, name, role FROM users WHERE email = ?',
            [strtolower(trim($email))]
        );
        if ($user === null) {
            self::$dummyHash ??= self::hashPassword('milagu-timing-equalizer');
            password_verify($password, self::$dummyHash);
            $this->audit->record(mb_substr(trim($email), 0, 254), 'auth.login_failed');
            return null;
        }
        if (!password_verify($password, (string) $user['password_hash'])) {
            $this->audit->record(mb_substr(trim($email), 0, 254), 'auth.login_failed');
            return null;
        }

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
            $_SESSION['_milagu_user_id'] = (int) $user['id'];
        }
        $this->audit->record((string) $user['email'], 'auth.login_ok');
        unset($user['password_hash']);
        return $user;
    }

    public function logout(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION = [];
            if (ini_get('session.use_cookies')) {
                $params = session_get_cookie_params();
                setcookie(
                    session_name(),
                    '',
                    time() - 42000,
                    $params['path'],
                    $params['domain'],
                    $params['secure'],
                    $params['httponly'],
                );
            }
            session_destroy();
        }
    }

    /** @return array<string, mixed>|null */
    public function currentUser(): ?array
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return null;
        }
        $uid = $_SESSION['_milagu_user_id'] ?? null;
        if (!is_int($uid) && !is_string($uid)) {
            return null;
        }
        return $this->db->fetchOne(
            'SELECT id, email, name, role FROM users WHERE id = ?',
            [(int) $uid]
        );
    }

    /**
     * Generates a revocable, expiring MILAGU_AGENT_KEY token.
     * The plaintext token is returned ONCE; only its SHA-256 hash is stored.
     *
     * @param list<string> $scopes
     * @return array{id: int, label: string, token: string, scopes: list<string>, expiresAt: ?string}
     */
    public function issueAgentKey(string $label, array $scopes, ?string $expiresAt = null): array
    {
        $validScopes = array_values(array_intersect($scopes, $this->allAgentScopes()));
        $token = 'mlg_' . bin2hex(random_bytes(24));
        $hash = hash('sha256', $token);

        $this->db->execute(
            'INSERT INTO agent_keys (label, token_hash, scopes_json, expires_at, revoked, created_at) VALUES (?, ?, ?, ?, 0, ?)',
            [$label, $hash, (string) json_encode($validScopes), $expiresAt, gmdate('c')]
        );
        $id = (int) $this->db->lastInsertId();
        $this->audit->record('admin', 'agent_key.issued', $label, ['id' => $id, 'scopes' => $validScopes]);

        return [
            'id' => $id,
            'label' => $label,
            'token' => $token,
            'scopes' => $validScopes,
            'expiresAt' => $expiresAt,
        ];
    }

    /**
     * Verifies a bearer token and checks whether it has the required scope.
     *
     * @return array{id: int, label: string, scopes: list<string>}|null
     */
    public function verifyAgentKey(?string $token, string $requiredScope): ?array
    {
        if (!is_string($token) || !str_starts_with($token, 'mlg_')) {
            return null;
        }

        $row = $this->db->fetchOne(
            'SELECT id, label, scopes_json, expires_at, revoked FROM agent_keys WHERE token_hash = ?',
            [hash('sha256', $token)]
        );
        if ($row === null || (int) $row['revoked'] === 1) {
            return null;
        }

        $expiresAt = $row['expires_at'] ?? null;
        if (is_string($expiresAt) && $expiresAt !== '' && strtotime($expiresAt) < time()) {
            return null;
        }

        $scopes = json_decode((string) $row['scopes_json'], true);
        if (!is_array($scopes) || !in_array($requiredScope, $scopes, true)) {
            return null;
        }

        return [
            'id' => (int) $row['id'],
            'label' => (string) $row['label'],
            'scopes' => array_values(array_map('strval', $scopes)),
        ];
    }

    public function revokeAgentKey(int $id, string $actor): void
    {
        $this->db->execute('UPDATE agent_keys SET revoked = 1 WHERE id = ?', [$id]);
        $this->audit->record($actor, 'agent_key.revoked', (string) $id);
    }

    /** @return list<array<string, mixed>> */
    public function listAgentKeys(): array
    {
        return $this->db->fetchAll(
            'SELECT id, label, scopes_json, expires_at, revoked, created_at FROM agent_keys ORDER BY id DESC'
        );
    }

    /** @return list<array<string, mixed>> */
    public function listUsers(): array
    {
        return $this->db->fetchAll(
            'SELECT id, email, name, role, created_at FROM users ORDER BY id ASC'
        );
    }

    public function deleteUser(int $id, int $actingUserId, string $actor): bool
    {
        if ($id <= 0 || $id === $actingUserId) {
            return false;
        }
        $affected = $this->db->execute('DELETE FROM users WHERE id = ?', [$id]);
        if ($affected > 0) {
            $this->audit->record($actor, 'user.deleted', (string) $id);
            return true;
        }
        return false;
    }

    public function changePassword(int $userId, string $currentPassword, string $newPassword, string $actor): bool
    {
        if (strlen($newPassword) < 10) {
            return false;
        }
        $row = $this->db->fetchOne('SELECT password_hash FROM users WHERE id = ?', [$userId]);
        if ($row === null || !password_verify($currentPassword, (string) $row['password_hash'])) {
            return false;
        }
        $this->db->execute('UPDATE users SET password_hash = ? WHERE id = ?', [self::hashPassword($newPassword), $userId]);
        if (session_status() === PHP_SESSION_ACTIVE && (int) ($_SESSION['_milagu_user_id'] ?? 0) === $userId) {
            session_regenerate_id(true);
        }
        $this->audit->record($actor, 'auth.password_changed', (string) $userId);
        return true;
    }
}
