<?php
/** Shared validation and query helpers for the JDM YouTube library. */

function jdm_video_slug(string $value): string
{
    $value = trim(mb_strtolower($value, 'UTF-8'));
    $value = preg_replace('/[^\pL\pN]+/u', '-', $value) ?? '';
    return trim($value, '-') ?: 'video';
}

function jdm_youtube_id(string $url): ?string
{
    if (strlen($url) > 500 || filter_var($url, FILTER_VALIDATE_URL) === false) return null;
    $parts = parse_url($url);
    if (!$parts || !isset($parts['host']) || isset($parts['user']) || isset($parts['pass'])) return null;
    if (!in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)) return null;
    if (isset($parts['port']) && !in_array((int)$parts['port'], [80, 443], true)) return null;
    $host = strtolower(rtrim($parts['host'], '.'));
    $path = trim($parts['path'] ?? '', '/');
    $id = null;
    if (in_array($host, ['youtube.com','www.youtube.com','m.youtube.com','youtube-nocookie.com','www.youtube-nocookie.com'], true)) {
        if ($path === 'watch') {
            parse_str($parts['query'] ?? '', $query);
            $id = $query['v'] ?? null;
        } elseif (preg_match('~^(?:shorts|embed|live)/([A-Za-z0-9_-]{11})$~', $path, $match)) {
            $id = $match[1];
        }
    } elseif (in_array($host, ['youtu.be','www.youtu.be'], true) && preg_match('~^([A-Za-z0-9_-]{11})$~', $path, $match)) {
        $id = $match[1];
    }
    return is_string($id) && preg_match('/^[A-Za-z0-9_-]{11}$/', $id) ? $id : null;
}

function jdm_video_origin(): string
{
    $origin = rtrim(SITE_URL, '/');
    if (str_starts_with(strtolower($origin), 'http://')) $origin = 'https://' . substr($origin, 7);
    return $origin;
}

function jdm_video_url(string $slug): string
{
    return jdm_video_origin() . '/videos/' . rawurlencode($slug);
}

function jdm_video_thumbnail(string $id): string
{
    return 'https://i.ytimg.com/vi/' . rawurlencode($id) . '/hqdefault.jpg';
}

function jdm_video_categories(PDO $pdo): array
{
    return $pdo->query('SELECT id,name,slug,description FROM video_categories ORDER BY name')->fetchAll();
}

function jdm_public_videos(PDO $pdo, int $limit = 12, int $offset = 0, string $search = '', int $category = 0): array
{
    $where = ['v.is_published = 1']; $params = [];
    if ($search !== '') { $where[] = '(v.title LIKE ? OR v.description LIKE ?)'; $params[] = '%' . $search . '%'; $params[] = '%' . $search . '%'; }
    if ($category > 0) { $where[] = 'v.category_id = ?'; $params[] = $category; }
    $params[] = max(1, min(48, $limit)); $params[] = max(0, $offset);
    $sql = 'SELECT v.*, c.name AS category_name FROM videos v JOIN video_categories c ON c.id=v.category_id WHERE ' . implode(' AND ', $where) . ' ORDER BY v.published_at DESC, v.id DESC LIMIT ? OFFSET ?';
    $stmt = $pdo->prepare($sql); $stmt->execute($params); return $stmt->fetchAll();
}

function jdm_video_count(PDO $pdo, string $search = '', int $category = 0): int
{
    $where = ['is_published=1']; $params = [];
    if ($search !== '') { $where[] = '(title LIKE ? OR description LIKE ?)'; $params[] = '%' . $search . '%'; $params[] = '%' . $search . '%'; }
    if ($category > 0) { $where[] = 'category_id=?'; $params[] = $category; }
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM videos WHERE ' . implode(' AND ', $where)); $stmt->execute($params); return (int)$stmt->fetchColumn();
}

function jdm_video_related(PDO $pdo, array $video, int $limit = 4): array
{
    $stmt = $pdo->prepare('SELECT v.*,c.name AS category_name FROM videos v JOIN video_categories c ON c.id=v.category_id WHERE v.is_published=1 AND v.id<>? ORDER BY (v.category_id=?) DESC, v.is_featured DESC, v.published_at DESC, v.id DESC LIMIT ?');
    $stmt->execute([(int)$video['id'], (int)$video['category_id'], max(1, min(8, $limit))]); return $stmt->fetchAll();
}

function jdm_video_is_bot(): bool
{
    $agent = strtolower(substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 300));
    return $agent === '' || preg_match('/bot|crawler|spider|facebookexternalhit|whatsapp|preview|slurp|monitor|uptime/i', $agent) === 1;
}
