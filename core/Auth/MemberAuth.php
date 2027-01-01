<?php

declare(strict_types=1);

namespace Milagu\Core\Auth;

use Milagu\Core\Db\Database;
use Milagu\Core\Mail\MailMessage;
use Milagu\Core\Mail\MailRouter;
use Milagu\Core\Support\AuditLog;

/**
 * Unified end-user / member authentication (customers, students, clients, viewers).
 * Strictly separated from staff `users` (/admin/login) so members can never elevate to /admin.
 */
final class MemberAuth
{
    private const SESSION_KEY = '_milagu_member_id';
    private static ?string $dummyHash = null;
    private bool $tablesReady = false;

    public function __construct(
        private readonly Database $db,
        private readonly AuditLog $audit,
        private readonly ?MailRouter $mail = null,
    ) {
    }

    public function ensureTables(): void
    {
        if ($this->tablesReady) {
            return;
        }
        $id = $this->db->autoIdColumn();
        $this->db->pdo()->exec("CREATE TABLE IF NOT EXISTS core_members (
            id {$id},
            email VARCHAR(191) NOT NULL UNIQUE,
            password_hash VARCHAR(255) NOT NULL,
            name VARCHAR(120) NOT NULL,
            status VARCHAR(24) NOT NULL DEFAULT 'active',
            created_at VARCHAR(40) NOT NULL,
            updated_at VARCHAR(40) NOT NULL
        )");
        $this->db->pdo()->exec("CREATE TABLE IF NOT EXISTS core_password_resets (
            id {$id},
            member_id INTEGER NOT NULL,
            token_hash VARCHAR(64) NOT NULL UNIQUE,
            expires_at VARCHAR(40) NOT NULL,
            used_at VARCHAR(40) NULL,
            created_at VARCHAR(40) NOT NULL
        )");
        $this->tablesReady = true;
    }

    /** @return array{ok: bool, id?: int, error?: string} */
    public function register(string $email, string $password, string $name = ''): array
    {
        $this->ensureTables();
        $normalized = strtolower(trim($email));
        if (!filter_var($normalized, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'error' => 'Please enter a valid email address.'];
        }
        if (strlen($password) < 8) {
            return ['ok' => false, 'error' => 'Password must be at least 8 characters.'];
        }
        $existing = $this->db->fetchOne('SELECT id FROM core_members WHERE email = ?', [$normalized]);
        if ($existing !== null) {
            return ['ok' => false, 'error' => 'An account with this email already exists.'];
        }
        $safeName = trim($name) !== '' ? substr(trim($name), 0, 120) : explode('@', $normalized)[0];
        $now = gmdate('c');
        $this->db->execute(
            'INSERT INTO core_members (email, password_hash, name, status, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?)',
            [$normalized, Auth::hashPassword($password), $safeName, 'active', $now, $now]
        );
        $id = (int) $this->db->lastInsertId();
        $this->audit->record('member:' . $id, 'member.registered', hash('sha256', $normalized));
        return ['ok' => true, 'id' => $id];
    }

    /** @return array<string, mixed>|null */
    public function attemptLogin(string $email, string $password): ?array
    {
        $this->ensureTables();
        $normalized = strtolower(trim($email));
        $member = $this->db->fetchOne(
            'SELECT id, email, password_hash, name, status FROM core_members WHERE email = ?',
            [$normalized]
        );
        if ($member === null || ($member['status'] ?? '') !== 'active') {
            self::$dummyHash ??= Auth::hashPassword('milagu-member-timing-guard');
            password_verify($password, self::$dummyHash);
            return null;
        }
        if (!password_verify($password, (string) $member['password_hash'])) {
            return null;
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            if (!headers_sent()) {
                session_regenerate_id(true);
            }
            $_SESSION[self::SESSION_KEY] = (int) $member['id'];
        }
        unset($member['password_hash']);
        $this->audit->record('member:' . (int) $member['id'], 'member.login_ok', hash('sha256', $normalized));
        return $member;
    }

    /** @return array<string, mixed>|null */
    public function currentMember(): ?array
    {
        if (session_status() !== PHP_SESSION_ACTIVE || empty($_SESSION[self::SESSION_KEY])) {
            return null;
        }
        $this->ensureTables();
        $row = $this->db->fetchOne(
            "SELECT id, email, name, status, created_at FROM core_members WHERE id = ? AND status = 'active'",
            [(int) $_SESSION[self::SESSION_KEY]]
        );
        return is_array($row) ? $row : null;
    }

    public function logout(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            unset($_SESSION[self::SESSION_KEY]);
        }
    }

    /**
     * Issues a single-use 30-minute password reset token and sends it via MailRouter 'auth' channel.
     * Returns raw token ONLY in non-email callers/tests when needed; HTTP callers must never leak it.
     */
    public function requestPasswordReset(string $email, string $appBaseUrl = ''): ?string
    {
        $this->ensureTables();
        $normalized = strtolower(trim($email));
        $member = $this->db->fetchOne("SELECT id, email, name FROM core_members WHERE email = ? AND status = 'active'", [$normalized]);
        if ($member === null) {
            return null;
        }
        $token = bin2hex(random_bytes(24));
        $now = gmdate('c');
        $exp = gmdate('c', time() + 1800);
        $this->db->execute(
            'INSERT INTO core_password_resets (member_id, token_hash, expires_at, used_at, created_at) VALUES (?, ?, ?, NULL, ?)',
            [(int) $member['id'], hash('sha256', $token), $exp, $now]
        );

        $base = rtrim($appBaseUrl, '/');
        $link = ($base !== '' ? $base : '') . '/account/reset?token=' . rawurlencode($token);
        $this->mail?->send('auth', new MailMessage(
            to: (string) $member['email'],
            subject: 'Reset your password',
            html: '<p>Hi ' . htmlspecialchars((string) $member['name'], ENT_QUOTES, 'UTF-8') . ',</p>'
                . '<p>Use this link within 30 minutes to reset your password:</p>'
                . '<p><a href="' . htmlspecialchars($link, ENT_QUOTES, 'UTF-8') . '">' . htmlspecialchars($link, ENT_QUOTES, 'UTF-8') . '</a></p>',
        ));
        $this->audit->record('member:' . (int) $member['id'], 'member.reset_requested', '');
        return $token;
    }

    public function confirmPasswordReset(string $token, string $newPassword): bool
    {
        $this->ensureTables();
        if (strlen($token) < 16 || strlen($newPassword) < 8) {
            return false;
        }
        $row = $this->db->fetchOne(
            'SELECT id, member_id, expires_at, used_at FROM core_password_resets WHERE token_hash = ?',
            [hash('sha256', $token)]
        );
        if ($row === null || !empty($row['used_at']) || strtotime((string) $row['expires_at']) < time()) {
            return false;
        }
        $now = gmdate('c');
        $this->db->execute('UPDATE core_password_resets SET used_at = ? WHERE id = ?', [$now, (int) $row['id']]);
        $this->db->execute(
            'UPDATE core_members SET password_hash = ?, updated_at = ? WHERE id = ?',
            [Auth::hashPassword($newPassword), $now, (int) $row['member_id']]
        );
        $this->audit->record('member:' . (int) $row['member_id'], 'member.password_reset_ok', '');
        return true;
    }
}
