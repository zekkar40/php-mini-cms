<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

$slug = is_string($_GET['slug'] ?? null) ? trim($_GET['slug']) : '';
$page = parse_page($_GET['page'] ?? 1);

if ($slug === '') {
    render_error(404, 'Sayfa Bulunamadı', 'Aradığınız sayfa veya yazı bulunamadı (ya da henüz yayında değil).');
}

$tagStmt = $pdo->prepare('SELECT id, name, slug FROM tags WHERE slug = ? LIMIT 1');
$tagStmt->execute([$slug]);
$tag = $tagStmt->fetch();

if ($tag === false) {
    render_error(404, 'Sayfa Bulunamadı', 'Aradığınız etiket bulunamadı.');
}

$countStmt = $pdo->prepare(
    "SELECT COUNT(*)
     FROM posts p
     JOIN post_tags pt ON pt.post_id = p.id
     WHERE pt.tag_id = ? AND p.status = 'published'"
);
$countStmt->execute([(int)$tag['id']]);
$totalPosts = (int)$countStmt->fetchColumn();



$totalPages = max(1, (int)ceil($totalPosts / PER_PAGE));
$page = min($page, $totalPages);
$offset = ($page - 1) * PER_PAGE;

$postsStmt = $pdo->prepare(
    "SELECT p.id, p.title, p.slug, p.content, p.published_at, p.created_at,
            u.username AS author_name
     FROM posts p
     JOIN users u ON u.id = p.author_id
     JOIN post_tags pt ON pt.post_id = p.id
     WHERE pt.tag_id = ? AND p.status = 'published'
     ORDER BY p.published_at DESC, p.id DESC
     LIMIT ? OFFSET ?"
);
$postsStmt->bindValue(1, (int)$tag['id'], PDO::PARAM_INT);
$postsStmt->bindValue(2, PER_PAGE, PDO::PARAM_INT);
$postsStmt->bindValue(3, $offset, PDO::PARAM_INT);
$postsStmt->execute();
$posts = $postsStmt->fetchAll();

$tagsMap = fetch_tags_map($pdo, array_column($posts, 'id'));
$sidebarTags = fetch_sidebar_tags($pdo);

$pageTitle = 'Etiket: ' . $tag['name'];
require __DIR__ . '/includes/header.php';
?>
<div class="page-header">
    <div>
        <h1>#<?= e($tag['name']) ?></h1>
        <p class="subtitle">
            Bu etikete sahip <?= $totalPosts ?> yayında yazı
        </p>
    </div>
    <a href="<?= e(app_url('/')) ?>" class="btn btn-outline">← Tüm Yazılar</a>
</div>

<div class="blog-grid">
    <section>
        <?php if (!empty($posts)): ?>
            <?php foreach ($posts as $post): ?>
                <?php
                $postDate = substr((string)($post['published_at'] ?: $post['created_at']), 0, 10);
                $excerpt = mb_substr((string)$post['content'], 0, 220, 'UTF-8');
                $hasMore = mb_strlen((string)$post['content'], 'UTF-8') > 220;
                $ptags = $tagsMap[(int)$post['id']] ?? [];
                ?>
                <article class="post-card">
                    <h2><a href="<?= e(app_url('/yazi/' . rawurlencode($post['slug']))) ?>"><?= e($post['title']) ?></a></h2>
                    <div class="post-meta">
                        <span>Yazar: <a href="<?= e(app_url('/yazar/' . rawurlencode($post['author_name']))) ?>"><?= e($post['author_name']) ?></a></span>
                        <span>·</span>
                        <span><?= e($postDate) ?></span>
                        
                    </div>
                    <p class="post-excerpt">
                        <?= e($excerpt) ?><?= $hasMore ? '...' : '' ?>
                    </p>
                    <?php if (!empty($ptags)): ?>
                        <div class="tag-list">
                            <?php foreach ($ptags as $t): ?>
                                <a href="<?= e(app_url('/etiket/' . rawurlencode($t['slug']))) ?>"
                                   class="tag-chip <?= (int)$t['id'] === (int)$tag['id'] ? 'active' : '' ?>">#<?= e($t['name']) ?></a>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>

            <?php if ($totalPages > 1): ?>
                <nav class="pagination">
                    <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                        <a href="<?= e(app_url('/etiket/' . rawurlencode($tag['slug'])) . '?page=' . $p) ?>"
                           class="page-link <?= $p === $page ? 'active' : '' ?>"><?= $p ?></a>
                    <?php endfor; ?>
                </nav>
            <?php endif; ?>
        <?php else: ?>
            <div class="empty-state">
                <p>Bu etikette henüz yayında yazı yok.</p>
                <a href="<?= e(app_url('/')) ?>" class="btn btn-outline">Ana sayfaya dön</a>
            </div>
        <?php endif; ?>
    </section>

    <aside class="card">
        <h3 style="margin-top:0;">Tüm Etiketler</h3>
        <div class="tag-list">
            <?php foreach ($sidebarTags as $t): ?>
                <a href="<?= e(app_url('/etiket/' . rawurlencode($t['slug']))) ?>"
                   class="tag-chip <?= (int)$t['id'] === (int)$tag['id'] ? 'active' : '' ?>">
                    #<?= e($t['name']) ?> <span class="tag-count">(<?= (int)$t['post_count'] ?>)</span>
                </a>
            <?php endforeach; ?>
        </div>
    </aside>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>