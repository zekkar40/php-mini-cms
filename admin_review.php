<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

$user = role_required($pdo, ['editor', 'admin']);
$statusFilter = is_string($_GET['status'] ?? null) ? $_GET['status'] : 'pending';
if ($statusFilter !== 'all' && !in_array($statusFilter, ALLOWED_STATUSES, true)) {
    $statusFilter = 'pending';
}

$counts = [];
foreach (ALLOWED_STATUSES as $st) {
    $counts[$st] = 0;
}
foreach ($pdo->query('SELECT status, COUNT(*) AS cnt FROM posts GROUP BY status')->fetchAll() as $row) {
    $counts[$row['status']] = (int)$row['cnt'];
}
$counts['all'] = array_sum($counts);

if ($statusFilter === 'all') {
    $posts = $pdo->query(
        "SELECT p.*, u.username AS author_name
         FROM posts p
         JOIN users u ON u.id = p.author_id
         ORDER BY CASE p.status
             WHEN 'pending' THEN 1
             WHEN 'rejected' THEN 2
             WHEN 'draft' THEN 3
             WHEN 'published' THEN 4
         END, p.updated_at DESC, p.id DESC"
    )->fetchAll();
} else {
    $stmt = $pdo->prepare(
        'SELECT p.*, u.username AS author_name
         FROM posts p
         JOIN users u ON u.id = p.author_id
         WHERE p.status = ?
         ORDER BY p.updated_at DESC, p.id DESC'
    );
    $stmt->execute([$statusFilter]);
    $posts = $stmt->fetchAll();
}

$tagsMap = fetch_tags_map($pdo, array_column($posts, 'id'));

$pageTitle = 'Onay Paneli';
require __DIR__ . '/includes/header.php';
?>
<div class="page-header">
    <div>
        <h1>Editör / Yönetici Onay Paneli</h1>
        <p class="subtitle">Yazarlardan gelen yazıları incele, yayınla veya gerekçe yazarak reddet.</p>
    </div>
</div>

<div class="tabs">
    <a href="<?= e(app_url('/admin/onay?status=pending')) ?>" class="tab <?= $statusFilter === 'pending' ? 'active' : '' ?>">
        Onay Bekleyen (<?= $counts['pending'] ?>)
    </a>
    <a href="<?= e(app_url('/admin/onay?status=published')) ?>" class="tab <?= $statusFilter === 'published' ? 'active' : '' ?>">
        Yayında (<?= $counts['published'] ?>)
    </a>
    <a href="<?= e(app_url('/admin/onay?status=rejected')) ?>" class="tab <?= $statusFilter === 'rejected' ? 'active' : '' ?>">
        Reddedilen (<?= $counts['rejected'] ?>)
    </a>
    <a href="<?= e(app_url('/admin/onay?status=draft')) ?>" class="tab <?= $statusFilter === 'draft' ? 'active' : '' ?>">
        Taslak (<?= $counts['draft'] ?>)
    </a>
    <a href="<?= e(app_url('/admin/onay?status=all')) ?>" class="tab <?= $statusFilter === 'all' ? 'active' : '' ?>">
        Tümü (<?= $counts['all'] ?>)
    </a>
</div>

<?php if (!empty($posts)): ?>
    <?php foreach ($posts as $post): ?>
        <?php
        $excerpt = mb_substr((string)$post['content'], 0, 260, 'UTF-8');
        $hasMore = mb_strlen((string)$post['content'], 'UTF-8') > 260;
        $ptags = $tagsMap[(int)$post['id']] ?? [];
        ?>
        <div class="card">
            <div class="page-header" style="margin-bottom: 10px;">
                <div>
                    <h2 style="margin:0; font-size:1.2rem;">
                        <a href="<?= e(app_url('/yazi/' . rawurlencode($post['slug']))) ?>"><?= e($post['title']) ?></a>
                    </h2>
                    <div class="post-meta" style="margin: 6px 0 0;">
                        <span>Yazar: <strong><?= e($post['author_name']) ?></strong></span>
                        <span>·</span>
                        <span class="slug-preview">/yazi/<?= e($post['slug']) ?></span>
                        <span class="badge status-<?= e($post['status']) ?>"><?= e(STATUS_LABELS[$post['status']] ?? $post['status']) ?></span>
                    </div>
                </div>
                <div class="actions-cell">
                    <a href="<?= e(app_url('/yazi/' . rawurlencode($post['slug']))) ?>" class="btn btn-sm btn-outline">Önizle</a>
                    <a href="<?= e(app_url('/panel/yazi/' . (int)$post['id'] . '/duzenle')) ?>" class="btn btn-sm btn-outline">Düzenle</a>
                    <?php if ($post['status'] === 'pending'): ?>
                        <?php $reviewHash = build_review_hash($post, array_column($ptags, 'id')); ?>
                        <form method="post" action="<?= e(app_url('/admin/yazi/' . (int)$post['id'] . '/yayinla')) ?>" class="inline-form">
                            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                            <input type="hidden" name="review_hash" value="<?= e($reviewHash) ?>">
                            <button type="submit" class="btn btn-sm btn-success">Onayla ve Yayınla</button>
                        </form>
                    <?php elseif ($post['status'] === 'published'): ?>
                        <form method="post" action="<?= e(app_url('/admin/yazi/' . (int)$post['id'] . '/yayindan-kaldir')) ?>" class="inline-form">
                            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                            <button type="submit" class="btn btn-sm btn-warning">Yayından Kaldır</button>
                        </form>
                    <?php endif; ?>
                    <?php if ($user['role'] === 'admin' || (int)$post['author_id'] === $user['id']): ?>
                        <form method="post" action="<?= e(app_url('/panel/yazi/' . (int)$post['id'] . '/sil')) ?>"
                              class="inline-form" onsubmit="return confirm('Bu yazıyı kalıcı olarak silmek istediğine emin misin?');">
                            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                            <input type="hidden" name="next" value="<?= e(app_url('/admin/onay?status=' . rawurlencode($statusFilter))) ?>">
                            <button type="submit" class="btn btn-sm btn-danger">Sil</button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>

            <p class="post-excerpt" style="margin-bottom: 10px;">
                <?= e($excerpt) ?><?= $hasMore ? '...' : '' ?>
            </p>

            <?php if (!empty($ptags)): ?>
                <div class="tag-list" style="margin-bottom: 8px;">
                    <?php foreach ($ptags as $t): ?>
                        <span class="tag-chip">#<?= e($t['name']) ?></span>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <?php if ($post['status'] === 'rejected' && !empty($post['rejection_note'])): ?>
                <div class="note-box">
                    <strong>Mevcut red gerekçesi:</strong> <?= e($post['rejection_note']) ?>
                </div>
            <?php endif; ?>

            <?php if ($post['status'] === 'pending'): ?>
                <form method="post" action="<?= e(app_url('/admin/yazi/' . (int)$post['id'] . '/reddet')) ?>" class="reject-box">
                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                    <input type="text" name="rejection_note" required minlength="3" maxlength="500"
                           placeholder="Red gerekçesi (ör. Kaynak eksik veya başlık düzenlenmeli)...">
                    <button type="submit" class="btn btn-sm btn-danger">Gerekçeyle Reddet</button>
                </form>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>
<?php else: ?>
    <div class="empty-state">
        <p>Bu sekmede incelenecek yazı yok.</p>
    </div>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>