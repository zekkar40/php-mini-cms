<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

$q = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
$page = parse_page($_GET['page'] ?? 1);

$whereClauses = ["p.status = 'published'"];
$params = [];

if ($q !== '') {
    $whereClauses[] = '(p.title LIKE ? OR p.content LIKE ?)';
    $likeVal = '%' . $q . '%';
    $params[] = $likeVal;
    $params[] = $likeVal;
}

$whereSql = implode(' AND ', $whereClauses);

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM posts p WHERE {$whereSql}");
$countStmt->execute($params);
$totalPosts = (int)$countStmt->fetchColumn();

$totalPages = max(1, (int)ceil($totalPosts / PER_PAGE));
$page = min($page, $totalPages);
$offset = ($page - 1) * PER_PAGE;

$postsStmt = $pdo->prepare(
    "SELECT p.id, p.title, p.slug, p.content, p.published_at, p.created_at,
            u.username AS author_name
     FROM posts p
     JOIN users u ON u.id = p.author_id
     WHERE {$whereSql}
     ORDER BY p.published_at DESC, p.id DESC
     LIMIT ? OFFSET ?"
);
$idx = 1;
foreach ($params as $val) {
    $postsStmt->bindValue($idx++, $val, PDO::PARAM_STR);
}
$postsStmt->bindValue($idx++, PER_PAGE, PDO::PARAM_INT);
$postsStmt->bindValue($idx, $offset, PDO::PARAM_INT);
$postsStmt->execute();
$posts = $postsStmt->fetchAll();

$tagsMap = fetch_tags_map($pdo, array_column($posts, 'id'));
$sidebarTags = fetch_sidebar_tags($pdo);

$pageTitle = 'Ana Sayfa';
require __DIR__ . '/includes/header.php';
?>
<div class="page-header">
    <div>
        <h1>Yayındaki Yazılar</h1>
        <p class="subtitle">
            <?php if ($q !== ''): ?>
                "<?= e($q) ?>" araması için <?= $totalPosts ?> sonuç bulundu.
            <?php else: ?>
                Editör onayından geçmiş <?= $totalPosts ?> yazı listeleniyor.
            <?php endif; ?>
        </p>
    </div>
    <?php if ($currentUser !== null): ?>
        <a href="<?= e(app_url('/panel/yazi/yeni')) ?>" class="btn btn-primary">+ Yeni Yazı</a>
    <?php endif; ?>
</div>

<div class="blog-grid">
    <section>
        <form method="get" action="<?= e(app_url('/')) ?>" class="search-bar">
            <input type="text" name="q" value="<?= e($q) ?>" placeholder="Başlık veya içerikte ara...">
            <button type="submit" class="btn btn-primary">Ara</button>
            <?php if ($q !== ''): ?>
                <a href="<?= e(app_url('/')) ?>" class="btn btn-outline">Temizle</a>
            <?php endif; ?>
        </form>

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
                                <a href="<?= e(app_url('/etiket/' . rawurlencode($t['slug']))) ?>" class="tag-chip">#<?= e($t['name']) ?></a>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>

            <?php if ($totalPages > 1): ?>
                <nav class="pagination">
                    <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                        <?php
                        $queryParams = ['page' => $p];
                        if ($q !== '') {
                            $queryParams['q'] = $q;
                        }
                        $pageUrl = app_url('/') . '?' . http_build_query($queryParams);
                        ?>
                        <a href="<?= e($pageUrl) ?>" class="page-link <?= $p === $page ? 'active' : '' ?>"><?= $p ?></a>
                    <?php endfor; ?>
                </nav>
            <?php endif; ?>
        <?php else: ?>
            <div class="empty-state">
                <p>Gösterilecek yayında yazı bulunamadı.</p>
                <?php if ($q !== ''): ?>
                    <a href="<?= e(app_url('/')) ?>" class="btn btn-outline">Tüm yazılara dön</a>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </section>

    <aside class="card">
        <h3 style="margin-top:0;">Etiketler</h3>
        <?php if (!empty($sidebarTags)): ?>
            <div class="tag-list">
                <?php foreach ($sidebarTags as $t): ?>
                    <a href="<?= e(app_url('/etiket/' . rawurlencode($t['slug']))) ?>" class="tag-chip">
                        #<?= e($t['name']) ?> <span class="tag-count">(<?= (int)$t['post_count'] ?>)</span>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <p class="subtitle">Henüz etiket eklenmemiş.</p>
        <?php endif; ?>
    </aside>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>