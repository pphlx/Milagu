<?php

declare(strict_types=1);

namespace Milagu\Modules\Streaming;

use Milagu\Core\Db\Database;
use RuntimeException;

/**
 * Isolated Streaming repository (strictly owns streaming_* tables; zero cross-module SQL joins).
 */
final class StreamingRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    /** @return list<array<string, mixed>> */
    public function listVideos(?string $status = 'published', int $limit = 100): array
    {
        $limit = max(1, min(200, $limit));
        if ($status !== null && $status !== '') {
            return $this->db->fetchAll(
                "SELECT id, slug, title, summary, stream_url, poster_url, media_kind, access_mode, duration_sec, view_count, status, created_at, updated_at
                 FROM streaming_videos WHERE status = ? ORDER BY id DESC LIMIT {$limit}",
                [$status]
            );
        }
        return $this->db->fetchAll(
            "SELECT id, slug, title, summary, stream_url, poster_url, media_kind, access_mode, duration_sec, view_count, status, created_at, updated_at
             FROM streaming_videos ORDER BY id DESC LIMIT {$limit}"
        );
    }

    /** @return array<string, mixed>|null */
    public function findBySlug(string $slug, bool $includeDraft = false): ?array
    {
        $sql = 'SELECT id, slug, title, summary, stream_url, poster_url, media_kind, access_mode, duration_sec, view_count, status, created_at, updated_at
                FROM streaming_videos WHERE slug = ?';
        if (!$includeDraft) {
            $sql .= " AND status = 'published'";
        }
        return $this->db->fetchOne($sql, [$slug]);
    }

    /** @param array<string, mixed> $data */
    public function saveVideo(array $data): int
    {
        $slug = strtolower(trim((string) ($data['slug'] ?? '')));
        $title = trim((string) ($data['title'] ?? ''));
        $streamUrl = trim((string) ($data['stream_url'] ?? ''));
        if (preg_match('/^[a-z0-9][a-z0-9-]{1,120}$/', $slug) !== 1 || $title === '') {
            throw new RuntimeException('Valid video slug and title are required.');
        }
        if ($streamUrl === '' || preg_match('#^https://#i', $streamUrl) !== 1) {
            throw new RuntimeException('Stream URL must use https:// (external CDN / HLS origin).');
        }
        $posterUrl = trim((string) ($data['poster_url'] ?? ''));
        if ($posterUrl !== '' && preg_match('#^https://#i', $posterUrl) !== 1) {
            $posterUrl = '';
        }
        $summary = substr(trim((string) ($data['summary'] ?? '')), 0, 500);
        $kindRaw = (string) ($data['media_kind'] ?? 'video');
        $kind = in_array($kindRaw, ['video', 'audio'], true) ? $kindRaw : 'video';
        $accessRaw = (string) ($data['access_mode'] ?? 'free');
        $access = in_array($accessRaw, ['free', 'paid', 'subscriber'], true) ? $accessRaw : 'free';
        $duration = max(0, (int) ($data['duration_sec'] ?? 0));
        $statusRaw = (string) ($data['status'] ?? 'published');
        $status = in_array($statusRaw, ['published', 'draft'], true) ? $statusRaw : 'published';
        $now = gmdate('c');

        $existing = $this->db->fetchOne('SELECT id FROM streaming_videos WHERE slug = ?', [$slug]);
        if ($existing !== null) {
            $id = (int) $existing['id'];
            $this->db->execute(
                'UPDATE streaming_videos SET title = ?, summary = ?, stream_url = ?, poster_url = ?, media_kind = ?, access_mode = ?, duration_sec = ?, status = ?, updated_at = ? WHERE id = ?',
                [$title, $summary, substr($streamUrl, 0, 500), substr($posterUrl, 0, 500), $kind, $access, $duration, $status, $now, $id]
            );
            return $id;
        }
        $this->db->execute(
            'INSERT INTO streaming_videos (slug, title, summary, stream_url, poster_url, media_kind, access_mode, duration_sec, view_count, status, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0, ?, ?, ?)',
            [$slug, $title, $summary, substr($streamUrl, 0, 500), substr($posterUrl, 0, 500), $kind, $access, $duration, $status, $now, $now]
        );
        return (int) $this->db->lastInsertId();
    }

    public function incrementView(int $videoId): void
    {
        $this->db->execute('UPDATE streaming_videos SET view_count = view_count + 1 WHERE id = ?', [$videoId]);
    }

    /** @return list<array<string, mixed>> */
    public function listComments(int $videoId, int $limit = 50): array
    {
        $limit = max(1, min(100, $limit));
        return $this->db->fetchAll(
            "SELECT id, video_id, author_name, author_role, body, likes_count, created_at
             FROM streaming_comments
             WHERE video_id = ?
             ORDER BY id DESC
             LIMIT {$limit}",
            [$videoId]
        );
    }

    public function addComment(int $videoId, string $authorName, string $body, string $authorRole = '', int $likesCount = 0): int
    {
        $author = substr(trim($authorName), 0, 120);
        $text = substr(trim($body), 0, 2000);
        if ($videoId <= 0 || $author === '' || $text === '') {
            throw new RuntimeException('Name and comment text are required.');
        }
        $role = substr(trim($authorRole), 0, 40);
        $likes = max(0, $likesCount);
        $this->db->execute(
            'INSERT INTO streaming_comments (video_id, author_name, author_role, body, likes_count, created_at)
             VALUES (?, ?, ?, ?, ?, ?)',
            [$videoId, $author, $role, $text, $likes, gmdate('c')]
        );
        return (int) $this->db->lastInsertId();
    }

    public function likeComment(int $videoId, int $commentId): bool
    {
        if ($videoId <= 0 || $commentId <= 0) {
            return false;
        }
        return $this->db->execute(
            'UPDATE streaming_comments SET likes_count = likes_count + 1 WHERE id = ? AND video_id = ?',
            [$commentId, $videoId]
        ) > 0;
    }

    /**
     * Idempotently grants a viewer entitlement to a gated video/audio stream.
     *
     * @return array{id: int, created: bool}
     */
    public function grantEntitlement(int $videoId, string $email, string $source = 'manual', ?string $expiresAt = null): array
    {
        $normalized = strtolower(trim($email));
        if ($videoId <= 0 || !filter_var($normalized, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Valid video and viewer email are required.');
        }
        $existing = $this->db->fetchOne(
            'SELECT id FROM streaming_entitlements WHERE video_id = ? AND viewer_email = ?',
            [$videoId, $normalized]
        );
        if ($existing !== null) {
            return ['id' => (int) $existing['id'], 'created' => false];
        }
        $this->db->execute(
            'INSERT INTO streaming_entitlements (video_id, viewer_email, source, expires_at, granted_at) VALUES (?, ?, ?, ?, ?)',
            [$videoId, $normalized, substr(trim($source), 0, 64), $expiresAt, gmdate('c')]
        );
        return ['id' => (int) $this->db->lastInsertId(), 'created' => true];
    }

    public function hasAccess(array $video, string $email): bool
    {
        if (($video['access_mode'] ?? 'free') === 'free') {
            return true;
        }
        $normalized = strtolower(trim($email));
        if ($normalized === '') {
            return false;
        }
        $row = $this->db->fetchOne(
            'SELECT expires_at FROM streaming_entitlements WHERE video_id = ? AND viewer_email = ?',
            [(int) $video['id'], $normalized]
        );
        if ($row === null) {
            return false;
        }
        $exp = (string) ($row['expires_at'] ?? '');
        return $exp === '' || strtotime($exp) >= time();
    }

    /** @return list<array<string, mixed>> */
    public function listEntitlements(int $limit = 100): array
    {
        $limit = max(1, min(200, $limit));
        return $this->db->fetchAll(
            "SELECT e.id, e.viewer_email, e.source, e.expires_at, e.granted_at, v.title AS video_title, v.slug AS video_slug
             FROM streaming_entitlements e
             INNER JOIN streaming_videos v ON v.id = e.video_id
             ORDER BY e.id DESC LIMIT {$limit}"
        );
    }
}
