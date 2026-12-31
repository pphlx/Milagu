<?php

declare(strict_types=1);

namespace Milagu\Core\Media;

use Milagu\Core\Db\Database;

/**
 * Hardened media upload manager.
 * Blocks executable extensions, validates MIME type, stores randomized filenames,
 * and drops an .htaccess denying PHP execution inside site/uploads/.
 */
final class MediaManager
{
    public const MAX_BYTES = 10_485_760; // 10 MB

    /** @var array<string, list<string>> */
    public const ALLOWED_TYPES = [
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png' => ['image/png'],
        'webp' => ['image/webp'],
        'gif' => ['image/gif'],
        'svg' => ['image/svg+xml', 'text/plain', 'text/xml', 'application/xml'],
        'pdf' => ['application/pdf'],
    ];

    public function __construct(
        private readonly Database $db,
        private readonly string $uploadsDir,
    ) {
    }

    /**
     * Validates a candidate upload before moving it to storage.
     *
     * @return array{ok: bool, ext: string, mime: string, error: ?string}
     */
    public function validateUpload(string $originalName, string $tmpFilePath, int $sizeBytes): array
    {
        if ($sizeBytes <= 0 || $sizeBytes > self::MAX_BYTES) {
            return ['ok' => false, 'ext' => '', 'mime' => '', 'error' => 'File size must be between 1 byte and 10 MB.'];
        }

        $base = basename(str_replace('\\', '/', $originalName));
        if (str_contains($base, "\0") || str_starts_with($base, '.')) {
            return ['ok' => false, 'ext' => '', 'mime' => '', 'error' => 'Invalid filename.'];
        }

        $ext = strtolower(pathinfo($base, PATHINFO_EXTENSION));
        if (!array_key_exists($ext, self::ALLOWED_TYPES)) {
            return ['ok' => false, 'ext' => $ext, 'mime' => '', 'error' => "File extension '.{$ext}' is not allowed."];
        }

        // Guard against double-extension tricks like shell.php.jpg
        $lowerBase = strtolower($base);
        foreach (['.php', '.phtml', '.phar', '.htaccess', '.sh', '.exe'] as $banned) {
            if (str_contains($lowerBase, $banned)) {
                return ['ok' => false, 'ext' => $ext, 'mime' => '', 'error' => 'Filename contains a forbidden executable extension.'];
            }
        }

        $mime = '';
        if (is_file($tmpFilePath) && function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo !== false) {
                $detected = finfo_file($finfo, $tmpFilePath);
                $mime = is_string($detected) ? strtolower($detected) : '';
            }
        }

        if ($mime !== '' && !in_array($mime, self::ALLOWED_TYPES[$ext], true)) {
            return ['ok' => false, 'ext' => $ext, 'mime' => $mime, 'error' => "Detected MIME '{$mime}' does not match '.{$ext}'."];
        }

        // Active-script / XXE / embedded-HTML check on SVG uploads
        if ($ext === 'svg' && is_file($tmpFilePath)) {
            $content = (string) file_get_contents($tmpFilePath);
            if (self::containsDangerousSvg($content)) {
                return ['ok' => false, 'ext' => $ext, 'mime' => $mime, 'error' => 'SVG contains disallowed active script or unsafe markup.'];
            }
        }

        return ['ok' => true, 'ext' => $ext, 'mime' => $mime !== '' ? $mime : self::ALLOWED_TYPES[$ext][0], 'error' => null];
    }

    /**
     * Strict static sanitizer check for SVG uploads (blocks XSS, event handlers,
     * foreignObject HTML embedding, XXE/ENTITY declarations, and dangerous URIs).
     */
    public static function containsDangerousSvg(string $content): bool
    {
        if (str_contains($content, "\0")) {
            return true;
        }
        // Iteratively decode HTML entities to defeat double/nested entity obfuscation.
        $normalized = $content;
        for ($i = 0; $i < 3; $i++) {
            $next = html_entity_decode($normalized, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if ($next === $normalized) {
                break;
            }
            $normalized = $next;
        }
        $patterns = [
            '/<\s*(script|foreignobject|iframe|object|embed|applet|meta|link|base|animate|set)\b/i',
            '/<!\s*(entity|doctype)\b/i',
            '/\bon[a-z]+\s*=/i',
            '/\b(javascript|vbscript)\s*:/i',
            '/\bdata\s*:\s*(text\/html|application\/xhtml|image\/svg)/i',
            '/\b(xlink:)?href\s*=\s*["\']?\s*(javascript|vbscript|data):/i',
            '/@import\b|expression\s*\(/i',
            '/url\s*\(\s*["\']?\s*(?!#)/i',
        ];
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $normalized) === 1 || preg_match($pattern, $content) === 1) {
                return true;
            }
        }
        return false;
    }

    /**
     * Stores an uploaded file safely and inserts a media record.
     *
     * @return array{ok: bool, id?: int, path?: string, filename?: string, error?: string}
     */
    public function store(string $originalName, string $tmpFilePath, int $sizeBytes, string $actor, bool $isPhpUpload = true): array
    {
        $check = $this->validateUpload($originalName, $tmpFilePath, $sizeBytes);
        if (!$check['ok']) {
            return ['ok' => false, 'error' => (string) $check['error']];
        }

        $this->ensureUploadsProtected();

        $storedName = bin2hex(random_bytes(12)) . '.' . $check['ext'];
        $destPath = rtrim($this->uploadsDir, '\\/') . '/' . $storedName;
        $moved = $isPhpUpload ? move_uploaded_file($tmpFilePath, $destPath) : copy($tmpFilePath, $destPath);
        if (!$moved) {
            return ['ok' => false, 'error' => 'Failed to persist uploaded file.'];
        }

        $publicPath = '/media/' . $storedName;
        $this->db->execute(
            'INSERT INTO media (filename, path, mime, size_bytes, uploaded_by, created_at) VALUES (?, ?, ?, ?, ?, ?)',
            [basename($originalName), $publicPath, $check['mime'], $sizeBytes, $actor, gmdate('c')]
        );

        return [
            'ok' => true,
            'id' => (int) $this->db->lastInsertId(),
            'path' => $publicPath,
            'filename' => $storedName,
        ];
    }

    /** @return list<array<string, mixed>> */
    public function listAll(): array
    {
        return $this->db->fetchAll('SELECT id, filename, path, mime, size_bytes, uploaded_by, created_at FROM media ORDER BY id DESC');
    }

    public function resolveSafePath(string $storedName): ?string
    {
        if (preg_match('/^[a-f0-9]{24}\.(jpg|jpeg|png|webp|gif|svg|pdf)$/', $storedName) !== 1) {
            return null;
        }
        $path = rtrim($this->uploadsDir, '\\/') . '/' . $storedName;
        return is_file($path) ? $path : null;
    }

    public function delete(int $id): bool
    {
        $row = $this->db->fetchOne('SELECT id, path FROM media WHERE id = ?', [$id]);
        if ($row === null) {
            return false;
        }
        $storedName = basename((string) ($row['path'] ?? ''));
        $safePath = $this->resolveSafePath($storedName);
        if ($safePath !== null) {
            @unlink($safePath);
        }
        $this->db->execute('DELETE FROM media WHERE id = ?', [$id]);
        return true;
    }

    private function ensureUploadsProtected(): void
    {
        if (!is_dir($this->uploadsDir)) {
            @mkdir($this->uploadsDir, 0750, true);
        }
        $htaccess = rtrim($this->uploadsDir, '\\/') . '/.htaccess';
        if (!is_file($htaccess)) {
            $rules = "Options -Indexes -ExecCGI\n<FilesMatch \"\\.(php|phtml|phar|cgi|pl|py|sh)$\">\n  Require all denied\n</FilesMatch>\n";
            @file_put_contents($htaccess, $rules, LOCK_EX);
        }
    }
}
