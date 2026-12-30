<?php
declare(strict_types=1);

const BASE_PATH = '/mini_cms';
const PER_PAGE = 6;
const MAX_LOGIN_ATTEMPTS = 5;
const MAX_IP_LOGIN_ATTEMPTS = 20;
const LOCKOUT_SECONDS = 300;
const MAX_TAGS_PER_POST = 10;
const MAX_NEW_TAGS_PER_SAVE = 5;
const MAX_TOTAL_TAGS_FOR_AUTHOR = 50;

const ALLOWED_SLUG_TABLES = ['posts', 'tags'];
const ALLOWED_STATUSES = ['draft', 'pending', 'published', 'rejected'];
const ALLOWED_ROLES = ['author', 'editor', 'admin'];

const USERNAME_RE = '/^[a-zA-Z0-9_-]{3,30}$/';
const EMAIL_RE = '/^[^@\s]+@[^@\s]+\.[^@\s]+$/';

const STATUS_LABELS = [
    'draft' => 'Taslak',
    'pending' => 'Onay Bekliyor',
    'published' => 'Yayında',
    'rejected' => 'Reddedildi',
];

const ROLE_LABELS = [
    'author' => 'Yazar',
    'editor' => 'Editör',
    'admin' => 'Yönetici',
];

function e(?string $value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function app_url(string $path = '/'): string
{
    if ($path === '' || $path === '/') {
        return BASE_PATH . '/';
    }
    return BASE_PATH . (str_starts_with($path, '/') ? $path : '/' . $path);
}

function redirect(string $path): never
{
    header('Location: ' . $path);
    exit;
}

function utc_now_str(): string
{
    return gmdate('Y-m-d H:i:s');
}

function parse_page(mixed $value): int
{
    if (!is_numeric($value)) {
        return 1;
    }
    return max(1, (int)$value);
}

function slugify(string $text, string $fallback = 'icerik'): string
{
    $turkishMap = [
        'ç' => 'c', 'Ç' => 'c',
        'ğ' => 'g', 'Ğ' => 'g',
        'ı' => 'i', 'I' => 'i',
        'İ' => 'i',
        'ö' => 'o', 'Ö' => 'o',
        'ş' => 's', 'Ş' => 's',
        'ü' => 'u', 'Ü' => 'u',
    ];

    $cleaned = mb_strtolower(strtr($text, $turkishMap), 'UTF-8');

    // C#, C++ gibi etiketlerin birbirine karışmaması için özel sembolleri kelimeye çevir.
    $cleaned = strtr($cleaned, [
        '#' => ' sharp ',
        '+' => ' plus ',
    ]);

    if (class_exists('Normalizer')) {
        $normalized = Normalizer::normalize($cleaned, Normalizer::FORM_D);
        if ($normalized !== false) {
            $cleaned = preg_replace('/\p{Mn}/u', '', $normalized) ?? $normalized;
        }
    }

    $ascii = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $cleaned);
    if ($ascii !== false) {
        $cleaned = $ascii;
    }

    $cleaned = preg_replace('/[^a-z0-9\s-]/', '', $cleaned) ?? '';
    $cleaned = preg_replace('/[\s_-]+/', '-', $cleaned) ?? '';
    $cleaned = trim($cleaned, '-');

    return $cleaned !== '' ? $cleaned : $fallback;
}

function generate_unique_slug(
    PDO $pdo,
    string $table,
    string $text,
    ?int $excludeId = null,
    string $fallback = 'icerik'
): string {
    if (!in_array($table, ALLOWED_SLUG_TABLES, true)) {
        throw new InvalidArgumentException("İzin verilmeyen tablo adı: {$table}");
    }

    $baseSlug = rtrim(mb_substr(slugify($text, $fallback), 0, 180, 'UTF-8'), '-');
    $candidate = $baseSlug;
    $counter = 2;

    if ($excludeId !== null) {
        $stmt = $pdo->prepare("SELECT 1 FROM {$table} WHERE slug = ? AND id != ? LIMIT 1");
    } else {
        $stmt = $pdo->prepare("SELECT 1 FROM {$table} WHERE slug = ? LIMIT 1");
    }

    while (true) {
        if ($excludeId !== null) {
            $stmt->execute([$candidate, $excludeId]);
        } else {
            $stmt->execute([$candidate]);
        }

        if ($stmt->fetchColumn() === false) {
            return $candidate;
        }

        $candidate = "{$baseSlug}-{$counter}";
        $counter++;
    }
}

function get_csrf_token(): string
{
    if (!isset($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function validate_csrf(): bool
{
    $expected = $_SESSION['csrf_token'] ?? null;
    $provided = $_POST['csrf_token'] ?? null;
    if (!is_string($expected) || !is_string($provided)) {
        return false;
    }
    if ($expected === '' || $provided === '') {
        return false;
    }
    return hash_equals($expected, $provided);
}

function require_csrf(): void
{
    if (!validate_csrf()) {
        render_error(400, 'Geçersiz İstek', 'Geçersiz veya eksik CSRF doğrulama kodu.');
    }
}

function is_safe_next_url(?string $target): bool
{
    if ($target === null || $target === '') {
        return false;
    }
    if (preg_match('/[\x00-\x20\x7F]/', $target) === 1) {
        return false;
    }
    if (str_contains($target, '\\')) {
        return false;
    }
    if (!str_starts_with($target, '/') || str_starts_with($target, '//')) {
        return false;
    }
    $parts = parse_url($target);
    if ($parts === false) {
        return false;
    }
    return !isset($parts['scheme']) && !isset($parts['host']);
}

function flash(string $message, string $category = 'info'): void
{
    $_SESSION['_flashes'][] = ['message' => $message, 'category' => $category];
}

function get_flashes(): array
{
    $flashes = $_SESSION['_flashes'] ?? [];
    unset($_SESSION['_flashes']);
    return is_array($flashes) ? $flashes : [];
}

function render_error(int $code, string $title, string $message): never
{
    http_response_code($code);
    $errorPage = __DIR__ . '/error.php';
    if (is_file($errorPage)) {
        $errorCode = $code;
        $errorTitle = $title;
        $errorMessage = $message;
        require $errorPage;
        exit;
    }
    ?>
    <!DOCTYPE html>
    <html lang="tr">
    <head>
        <meta charset="UTF-8">
        <title><?= e((string)$code) ?> - <?= e($title) ?></title>
    </head>
    <body>
        <h1><?= e((string)$code) ?> — <?= e($title) ?></h1>
        <p><?= e($message) ?></p>
        <p><a href="<?= e(app_url('/')) ?>">Ana sayfaya dön</a></p>
    </body>
    </html>
    <?php
    exit;
}

function get_auth_user(PDO $pdo): ?array
{
    static $cached = null;
    static $cachedId = null;

    $userId = $_SESSION['user_id'] ?? null;
    if (!is_int($userId) && !(is_string($userId) && ctype_digit($userId))) {
        return null;
    }
    $userId = (int)$userId;

    if ($cached !== null && $cachedId === $userId) {
        return $cached;
    }

    $stmt = $pdo->prepare('SELECT id, username, email, role FROM users WHERE id = ? LIMIT 1');
    $stmt->execute([$userId]);
    $user = $stmt->fetch();

    if ($user === false) {
        $_SESSION = [];
        session_regenerate_id(true);
        $cached = null;
        $cachedId = null;
        return null;
    }

    $user['id'] = (int)$user['id'];
    $cached = $user;
    $cachedId = $userId;
    return $user;
}

function login_required(PDO $pdo): array
{
    $user = get_auth_user($pdo);
    if ($user === null) {
        flash('Bu sayfaya erişmek için önce giriş yapmalısınız.', 'warning');
        $next = $_SERVER['REQUEST_URI'] ?? app_url('/panel/yazilarim');
        redirect(app_url('/login') . '?next=' . rawurlencode($next));
    }
    return $user;
}

function role_required(PDO $pdo, array $allowedRoles): array
{
    $user = login_required($pdo);
    if (!in_array($user['role'], $allowedRoles, true)) {
        render_error(403, 'Yetkisiz Erişim', 'Bu sayfayı görüntüleme veya bu işlemi yapma yetkiniz bulunmuyor.');
    }
    return $user;
}

function get_pending_count(PDO $pdo, ?array $user): int
{
    if ($user === null || !in_array($user['role'], ['editor', 'admin'], true)) {
        return 0;
    }
    return (int)$pdo->query("SELECT COUNT(*) FROM posts WHERE status = 'pending'")->fetchColumn();
}

function fetch_tags_map(PDO $pdo, array $postIds): array
{
    if (!$postIds) {
        return [];
    }
    $ids = array_values(array_unique(array_map('intval', $postIds)));
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare(
        "SELECT pt.post_id, t.id, t.name, t.slug
         FROM post_tags pt
         JOIN tags t ON t.id = pt.tag_id
         WHERE pt.post_id IN ({$placeholders})
         ORDER BY t.name"
    );
    $stmt->execute($ids);

    $tagsMap = [];
    foreach ($ids as $id) {
        $tagsMap[$id] = [];
    }
    foreach ($stmt->fetchAll() as $row) {
        $tagsMap[(int)$row['post_id']][] = $row;
    }
    return $tagsMap;
}

function fetch_post_tags(PDO $pdo, int $postId): array
{
    $stmt = $pdo->prepare(
        'SELECT t.id, t.name, t.slug
         FROM post_tags pt
         JOIN tags t ON t.id = pt.tag_id
         WHERE pt.post_id = ?
         ORDER BY t.name'
    );
    $stmt->execute([$postId]);
    return $stmt->fetchAll();
}

function build_review_hash(array $post, array $tagIds): string
{
    $normalizedTagIds = array_values(array_unique(array_map('intval', $tagIds)));
    sort($normalizedTagIds);

    $parts = [
        (string)($post['title'] ?? ''),
        (string)($post['slug'] ?? ''),
        (string)($post['content'] ?? ''),
        implode(',', $normalizedTagIds),
    ];

    $payload = '';
    foreach ($parts as $part) {
        $payload .= strlen($part) . ':' . $part . ';';
    }

    return hash('sha256', $payload);
}

function fetch_sidebar_tags(PDO $pdo): array
{
    return $pdo->query(
        "SELECT t.id, t.name, t.slug,
                COUNT(CASE WHEN p.status = 'published' THEN 1 END) AS post_count
         FROM tags t
         LEFT JOIN post_tags pt ON pt.tag_id = t.id
         LEFT JOIN posts p ON p.id = pt.post_id
         GROUP BY t.id, t.name, t.slug
         HAVING post_count > 0
         ORDER BY post_count DESC, t.name"
    )->fetchAll();
}

function sync_post_tags(
    PDO $pdo,
    int $postId,
    array $selectedIdsRaw,
    string $newTagsRaw,
    bool $isPrivileged = false
): array {
    $finalTagIds = [];
    $warnings = [];
    $createdCount = 0;

    $candidateIds = [];
    foreach ($selectedIdsRaw as $rawId) {
        if (is_string($rawId) && ctype_digit($rawId)) {
            $candidateIds[] = (int)$rawId;
        }
    }
    $candidateIds = array_values(array_unique($candidateIds));

    if ($candidateIds) {
        $placeholders = implode(',', array_fill(0, count($candidateIds), '?'));
        $stmt = $pdo->prepare("SELECT id FROM tags WHERE id IN ({$placeholders})");
        $stmt->execute($candidateIds);
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $validId) {
            if (count($finalTagIds) >= MAX_TAGS_PER_POST) {
                $warnings['max_post'] = 'Bir yazıya en fazla ' . MAX_TAGS_PER_POST . ' etiket eklenebilir.';
                break;
            }
            $finalTagIds[(int)$validId] = (int)$validId;
        }
    }

    if ($newTagsRaw !== '') {
        $checkStmt = $pdo->prepare('SELECT id FROM tags WHERE LOWER(name) = LOWER(?) OR slug = ? LIMIT 1');
        $insertStmt = $pdo->prepare('INSERT INTO tags (name, slug) VALUES (?, ?)');
        $totalTags = $isPrivileged ? 0 : (int)$pdo->query('SELECT COUNT(*) FROM tags')->fetchColumn();

        foreach (explode(',', $newTagsRaw) as $item) {
            if (count($finalTagIds) >= MAX_TAGS_PER_POST) {
                $warnings['max_post'] = 'Bir yazıya en fazla ' . MAX_TAGS_PER_POST . ' etiket eklenebilir.';
                break;
            }

            $name = preg_replace('/\s+/u', ' ', trim($item)) ?? '';
            $len = mb_strlen($name, 'UTF-8');
            if ($len < 1 || $len > 40) {
                continue;
            }
            if (preg_match('/[\p{L}\p{N}]/u', $name) !== 1) {
                continue;
            }
            $baseSlug = slugify($name, '');
            if ($baseSlug === '') {
                continue;
            }

            $checkStmt->execute([$name, $baseSlug]);
            $existingId = $checkStmt->fetchColumn();
            if ($existingId !== false) {
                $finalTagIds[(int)$existingId] = (int)$existingId;
                continue;
            }

            if (!$isPrivileged) {
                if ($createdCount >= MAX_NEW_TAGS_PER_SAVE) {
                    $warnings['max_save'] = 'Yazar rolüyle tek seferde en fazla ' . MAX_NEW_TAGS_PER_SAVE . ' yeni etiket oluşturulabilir.';
                    continue;
                }
                if ($totalTags >= MAX_TOTAL_TAGS_FOR_AUTHOR) {
                    $warnings['max_total'] = 'Sistemdeki etiket sayısı sınırına (' . MAX_TOTAL_TAGS_FOR_AUTHOR . ') ulaşıldı; yeni etiketi yalnızca editör veya yönetici ekleyebilir.';
                    continue;
                }
            }

            $tagSlug = generate_unique_slug($pdo, 'tags', $name, null, 'etiket');
            $insertStmt->execute([$name, $tagSlug]);
            $newId = (int)$pdo->lastInsertId();
            $finalTagIds[$newId] = $newId;
            $createdCount++;
            $totalTags++;
        }
    }

    $delStmt = $pdo->prepare('DELETE FROM post_tags WHERE post_id = ?');
    $delStmt->execute([$postId]);

    if ($finalTagIds) {
        $tagIdList = array_values($finalTagIds);
        sort($tagIdList);
        $linkStmt = $pdo->prepare('INSERT OR IGNORE INTO post_tags (post_id, tag_id) VALUES (?, ?)');
        foreach ($tagIdList as $tagId) {
            $linkStmt->execute([$postId, $tagId]);
        }
    }

    return array_values($warnings);
}

function login_attempt_key(string $identifier, ?array $user): string
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    $accountPart = $user !== null ? 'u:' . $user['id'] : 'i:' . mb_strtolower($identifier, 'UTF-8');
    return hash('sha256', $ip . '|' . $accountPart);
}

function login_ip_key(): string
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    return hash('sha256', 'ip_only|' . $ip);
}

function consume_login_attempt(PDO $pdo, string $key, int $maxAttempts): bool
{
    $now = time();
    $cutoff = $now - LOCKOUT_SECONDS;
    $cap = $maxAttempts + 1;

    // Tek sorguda atomik artırım: eşzamanlı isteklerde sınırın aşılmasını önler.
    $stmt = $pdo->prepare(
        'INSERT INTO login_attempts (attempt_key, attempt_count, last_attempt)
         VALUES (?, 1, ?)
         ON CONFLICT (attempt_key) DO UPDATE SET
             attempt_count = CASE WHEN last_attempt < ? THEN 1 ELSE min(attempt_count + 1, CAST(? AS INTEGER)) END,
             last_attempt = CASE WHEN last_attempt < ? OR attempt_count < ? THEN ? ELSE last_attempt END
         RETURNING attempt_count'
    );
    $stmt->execute([$key, $now, $cutoff, $cap, $cutoff, $maxAttempts, $now]);
    $currentCount = (int)$stmt->fetchColumn();
    $stmt->closeCursor();

    return $currentCount <= $maxAttempts;
}

function release_login_attempt(PDO $pdo, string $key): void
{
    $stmt = $pdo->prepare(
        'UPDATE login_attempts
         SET attempt_count = max(attempt_count - 1, 0)
         WHERE attempt_key = ? AND attempt_count > 0'
    );
    $stmt->execute([$key]);
}

function clear_failed_logins(PDO $pdo, string $key): void
{
    $stmt = $pdo->prepare('DELETE FROM login_attempts WHERE attempt_key = ?');
    $stmt->execute([$key]);
}
