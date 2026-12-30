<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

$username = is_string($_GET['username'] ?? null) ? trim($_GET['username']) : '';
$page = parse_page($_GET['page'] ?? 1);

if ($username === '') {
    render_error(404, 'Sayfa Bulunamadı', 'Aradığınız yazar bulunamadı.');
}

$authorStmt = $pdo->prepare('SELECT id, username, role, created_at FROM users WHERE username = ? LIMIT 1');
$authorStmt->execute([$username]);
$author = $authorStmt->fetch();

if ($author === false) {
    render_error(404, 'Sayfa Bulunamadı', 'Aradığınız yazar bulunamadı.');
}

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM posts WHERE author_id = ? AND status = 'published'");
$countStmt->execute([(int)$author['id']]);
$totalPosts = (int)$countStmt->fetchColumn();

$totalPages = max(1, (int)ceil($totalPosts / PER_PAGE));
$page = min($page, $totalPages);
$offset = ($page - 1) * PER_PAGE;

$postsStmt = $pdo->prepare(
    "SELECT p.id, p.title, p.slug, p.content, p.published_at, p.created_at,
            u.username AS author_name
     FROM posts p
     JOIN users u ON u.id = p.author_id
     WHERE p.author_id = ? AND p.status = 'published'
     ORDER BY p.published_at DESC, p.id DESC
     LIMIT ? OFFSET ?"
);
$postsStmt->bindValue(1, (int)$author['id'], PDO::PARAM_INT);
$postsStmt->bindValue(2, PER_PAGE, PDO::PARAM_INT);
$postsStmt->bindValue(3, $offset, PDO::PARAM_INT);
$postsStmt->execute();
$posts = $postsStmt->fetchAll();

$tagsMap = fetch_tags_map($pdo, array_column($posts, 'id'));

$pageTitle = 'Yazar: ' . $author['username'];
require __DIR__ . '/includes/header.php';
?>
<div class="page-header">
    <div>
        <h1><?= e($author['username']) ?></h1>
        <p class="subtitle">
            <span class="badge role-<?= e($author['role']) ?>"><?= e(ROLE_LABELS[$author['role']] ?? $author['role']) ?></span>
            · <?= $totalPosts ?> yayında yazı
        </p>
    </div>
    <a href="<?= e(app_url('/')) ?>" class="btn btn-outline">← Tüm Yazılar</a>
</div>

<?php if (!empty($posts)): ?>
    <?php foreach ($posts as $post): ?>
        <?php
        $postDate = substr((string)($post['published_at'] ?: $post['created_at']), 0, 10);
        $excerpt = mb_substr((string)$post['content'], 0, 240, 'UTF-8');
        $hasMore = mb_strlen((string)$post['content'], 'UTF-8') > 240;
        $ptags = $tagsMap[(int)$post['id']] ?? [];
        ?>
        <article class="post-card">
            <h2><a href="<?= e(app_url('/yazi/' . rawurlencode($post['slug']))) ?>"><?= e($post['title']) ?></a></h2>
            <div class="post-meta">
                <span><?= e($postDate) ?></span>
            </div>
            <p class="post-excerpt">
                <?= e($excerpt) ?><?= $hasMore ? '...' : '' ?>
            </p>
            <?php if (!empty($ptags)): ?>
                <div class="tag-list">
                    <?php foreach ($ptags as $t): ?>
                        <a href="<?= e(app_url('/etiket/' . rawurlencode($t['slug']))) ?>" class="tag-chip">#<?= e($t['name']) ?></a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </article>
    <?php endforeach; ?>

    <?php if ($totalPages > 1): ?>
        <nav class="pagination">
            <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                <a href="<?= e(app_url('/yazar/' . rawurlencode($author['username'])) . '?page=' . $p) ?>"
                   class="page-link <?= $p === $page ? 'active' : '' ?>"><?= $p ?></a>
            <?php endfor; ?>
        </nav>
    <?php endif; ?>
<?php else: ?>
    <div class="empty-state">
        <p>Bu yazarın henüz yayında bir yazısı bulunmuyor.</p>
    </div>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>