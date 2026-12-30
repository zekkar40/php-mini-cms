<?php
declare(strict_types=1);

// SQLite veritabanı web klasörünün dışında tutulur; tarayıcıdan indirilemez.
const DB_FILE = __DIR__ . '/../veritabani/mini_cms.sqlite';

function get_env_or_default(string $key, string $default): string
{
    $value = getenv($key);
    return ($value !== false && $value !== '') ? $value : $default;
}

// SQLite yalnızca İngilizce harflerde büyük/küçük duyarsızdır; Türkçe harfler için:
function tr_lower(?string $text): string
{
    return mb_strtolower(strtr((string)$text, ['İ' => 'i']), 'UTF-8');
}

function tr_like(?string $pattern, ?string $value): int
{
    $fold = fn(?string $t): string => str_replace('ı', 'i', tr_lower($t));
    $regex = strtr(preg_quote($fold($pattern), '/'), ['%' => '.*', '_' => '.']);
    return preg_match('/^' . $regex . '$/us', $fold($value));
}

function get_db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    if (!is_dir(dirname(DB_FILE))) {
        mkdir(dirname(DB_FILE), 0700, true);
    }
    $pdo = new PDO('sqlite:' . DB_FILE, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec('PRAGMA foreign_keys = ON');
    $pdo->exec('PRAGMA busy_timeout = 5000');
    $pdo->sqliteCreateFunction('like', 'tr_like', 2);
    $pdo->sqliteCreateFunction('lower', 'tr_lower', 1);

    return $pdo;
}

function init_db(PDO $pdo): void
{
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS users (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            username TEXT NOT NULL UNIQUE COLLATE NOCASE,
            email TEXT NOT NULL UNIQUE COLLATE NOCASE,
            password_hash TEXT NOT NULL,
            role TEXT NOT NULL DEFAULT 'author' CHECK (role IN ('author', 'editor', 'admin')),
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        )"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS posts (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            author_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
            title TEXT NOT NULL,
            slug TEXT NOT NULL UNIQUE,
            content TEXT NOT NULL,
            status TEXT NOT NULL DEFAULT 'draft' CHECK (status IN ('draft', 'pending', 'published', 'rejected')),
            rejection_note TEXT NULL,
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            published_at TEXT NULL DEFAULT NULL
        )"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS tags (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL UNIQUE COLLATE NOCASE,
            slug TEXT NOT NULL UNIQUE
        )"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS post_tags (
            post_id INTEGER NOT NULL REFERENCES posts(id) ON DELETE CASCADE,
            tag_id INTEGER NOT NULL REFERENCES tags(id) ON DELETE CASCADE,
            PRIMARY KEY (post_id, tag_id)
        )"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS login_attempts (
            attempt_key TEXT NOT NULL PRIMARY KEY,
            attempt_count INTEGER NOT NULL DEFAULT 0,
            last_attempt INTEGER NOT NULL DEFAULT 0
        )"
    );
}

function seed_db(PDO $pdo): void
{
    $sampleUsers = [
        ['admin', 'admin@minicms.local', get_env_or_default('ADMIN_PASSWORD', 'Admin123!'), 'admin'],
        ['editor', 'editor@minicms.local', get_env_or_default('EDITOR_PASSWORD', 'Editor123!'), 'editor'],
        ['yazar', 'yazar@minicms.local', get_env_or_default('YAZAR_PASSWORD', 'Yazar123!'), 'author'],
    ];

    $userStmt = $pdo->prepare(
        'INSERT OR IGNORE INTO users (username, email, password_hash, role) VALUES (?, ?, ?, ?)'
    );
    foreach ($sampleUsers as [$username, $email, $rawPassword, $role]) {
        $userStmt->execute([
            $username,
            $email,
            password_hash($rawPassword, PASSWORD_DEFAULT),
            $role,
        ]);
    }

    $sampleTags = [
        ['PHP', 'php'],
        ['MySQL', 'mysql'],
        ['Siber Güvenlik', 'siber-guvenlik'],
        ['Web Geliştirme', 'web-gelistirme'],
        ['SQL', 'sql'],
    ];

    $tagStmt = $pdo->prepare('INSERT OR IGNORE INTO tags (name, slug) VALUES (?, ?)');
    foreach ($sampleTags as [$name, $slug]) {
        $tagStmt->execute([$name, $slug]);
    }

    $authorStmt = $pdo->prepare('SELECT id FROM users WHERE username = ? LIMIT 1');
    $authorStmt->execute(['yazar']);
    $authorId = $authorStmt->fetchColumn();

    if ($authorId !== false) {
        $nowUtc = gmdate('Y-m-d H:i:s');
        $samplePosts = [
           [
                (int)$authorId,
                'PHP ile Çok Yazarlı Blog Mimarisi',
                'php-ile-cok-yazarli-blog-mimarisi',
                "Bu örnek yazı, Mini CMS projesinde SEO dostu URL (slug) ve etiketleme yapısının nasıl çalıştığını göstermek için eklendi.\n\nYazarlar içeriklerini taslak olarak kaydedip editör onayına gönderebilir. Editör onayladığında yazı ana sayfada yayına alınır.",
                'published',
                $nowUtc,
                ['php', 'mysql', 'web-gelistirme'],
            ],
            [
                (int)$authorId,
                'Web Uygulamalarında Temel Güvenlik Önlemleri',
                'web-uygulamalarinda-temel-guvenlik-onlemleri',
                "Bu yazı şu anda editör onayı bekliyor.\n\nParametreli SQL sorguları, CSRF token doğrulaması, şifre hashleme ve rol bazlı yetkilendirme her web projesinde kritik öneme sahiptir.",
                'pending',
                null,
                ['siber-guvenlik', 'sql'],
            ],
        ];

        $postCheckStmt = $pdo->prepare('SELECT id FROM posts WHERE slug = ? LIMIT 1');
        $postInsertStmt = $pdo->prepare(
            'INSERT INTO posts (author_id, title, slug, content, status, created_at, updated_at, published_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $tagFindStmt = $pdo->prepare('SELECT id FROM tags WHERE slug = ? LIMIT 1');
        $linkInsertStmt = $pdo->prepare('INSERT OR IGNORE INTO post_tags (post_id, tag_id) VALUES (?, ?)');

        foreach ($samplePosts as [$aId, $title, $slug, $content, $status, $pubAt, $tagSlugs]) {
            $postCheckStmt->execute([$slug]);
            if ($postCheckStmt->fetchColumn() !== false) {
                continue;
            }
            $postInsertStmt->execute([$aId, $title, $slug, $content, $status, $nowUtc, $nowUtc, $pubAt]);
            $postId = (int)$pdo->lastInsertId();

            foreach ($tagSlugs as $tSlug) {
                $tagFindStmt->execute([$tSlug]);
                $tagId = $tagFindStmt->fetchColumn();
                if ($tagId !== false) {
                    $linkInsertStmt->execute([$postId, (int)$tagId]);
                }
            }
        }
    }
}

function ensure_db_ready(): PDO
{
    $pdo = get_db();
    init_db($pdo);

    if ((int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() === 0) {
        seed_db($pdo);
    }

    return $pdo;
}
