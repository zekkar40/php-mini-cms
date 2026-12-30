<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

$user = login_required($pdo);
$statusFilter = is_string($_GET['status'] ?? null) ? $_GET['status'] : 'all';
if ($statusFilter !== 'all' && !in_array($statusFilter, ALLOWED_STATUSES, true)) {
    $statusFilter = 'all';
}

if ($statusFilter === 'all') {
    $stmt = $pdo->prepare(
        'SELECT * FROM posts WHERE author_id = ? ORDER BY updated_at DESC, id DESC'
    );
    $stmt->execute([$user['id']]);
} else {
    $stmt = $pdo->prepare(
        'SELECT * FROM posts WHERE author_id = ? AND status = ? ORDER BY updated_at DESC, id DESC'
    );
    $stmt->execute([$user['id'], $statusFilter]);
}
$posts = $stmt->fetchAll();
$tagsMap = fetch_tags_map($pdo, array_column($posts, 'id'));

$pageTitle = 'Yazılarım';
require __DIR__ . '/includes/header.php';
?>
<div class="page-header">
    <div>
        <h1>Yazılarım</h1>
        <p class="subtitle">Taslaklarını yönet, etiket ekle ve yazıları editör onayına gönder.</p>
    </div>
    <a href="<?= e(app_url('/panel/yazi/yeni')) ?>" class="btn btn-primary">+ Yeni Yazı Ekle</a>
</div>

<div class="tabs">
    <a href="<?= e(app_url('/panel/yazilarim?status=all')) ?>" class="tab <?= $statusFilter === 'all' ? 'active' : '' ?>">Tümü</a>
    <a href="<?= e(app_url('/panel/yazilarim?status=draft')) ?>" class="tab <?= $statusFilter === 'draft' ? 'active' : '' ?>">Taslak</a>
    <a href="<?= e(app_url('/panel/yazilarim?status=pending')) ?>" class="tab <?= $statusFilter === 'pending' ? 'active' : '' ?>">Onay Bekliyor</a>
    <a href="<?= e(app_url('/panel/yazilarim?status=published')) ?>" class="tab <?= $statusFilter === 'published' ? 'active' : '' ?>">Yayında</a>
    <a href="<?= e(app_url('/panel/yazilarim?status=rejected')) ?>" class="tab <?= $statusFilter === 'rejected' ? 'active' : '' ?>">Reddedildi</a>
</div>

<?php if (!empty($posts)): ?>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Başlık</th>
                    <th>Etiketler</th>
                    <th>Durum</th>
                    <th>Güncelleme</th>
                    <th>İşlemler</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($posts as $post): ?>
                    <?php
                    $ptags = $tagsMap[(int)$post['id']] ?? [];
                    $updatedShort = substr((string)($post['updated_at'] ?: $post['created_at']), 0, 16);
                    ?>
                    <tr>
                        <td>
                            <strong><a href="<?= e(app_url('/yazi/' . rawurlencode($post['slug']))) ?>"><?= e($post['title']) ?></a></strong>
                            
                            <?php if ($post['status'] === 'rejected' && !empty($post['rejection_note'])): ?>
                                <div class="note-box">
                                    <strong>Red gerekçesi:</strong> <?= e($post['rejection_note']) ?>
                                </div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div class="tag-list">
                                <?php if (!empty($ptags)): ?>
                                    <?php foreach ($ptags as $t): ?>
                                        <span class="tag-chip">#<?= e($t['name']) ?></span>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <span class="subtitle">—</span>
                                <?php endif; ?>
                            </div>
                        </td>
                        <td>
                            <span class="badge status-<?= e($post['status']) ?>"><?= e(STATUS_LABELS[$post['status']] ?? $post['status']) ?></span>
                        </td>
                        <td><?= e($updatedShort) ?></td>
                        <td>
                            <div class="actions-cell">
                                <a href="<?= e(app_url('/panel/yazi/' . (int)$post['id'] . '/duzenle')) ?>" class="btn btn-sm btn-outline">Düzenle</a>
                                <?php if (in_array($post['status'], ['draft', 'rejected'], true)): ?>
                                    <form method="post" action="<?= e(app_url('/panel/yazi/' . (int)$post['id'] . '/onaya-gonder')) ?>" class="inline-form">
                                        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                        <button type="submit" class="btn btn-sm btn-warning">Onaya Gönder</button>
                                    </form>
                                <?php endif; ?>
                                <form method="post" action="<?= e(app_url('/panel/yazi/' . (int)$post['id'] . '/sil')) ?>"
                                      class="inline-form" onsubmit="return confirm('Bu yazıyı silmek istediğine emin misin?');">
                                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                    <button type="submit" class="btn btn-sm btn-danger">Sil</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php else: ?>
    <div class="empty-state">
        <p>Bu filtrede henüz yazın yok.</p>
        <a href="<?= e(app_url('/panel/yazi/yeni')) ?>" class="btn btn-primary">İlk yazını oluştur</a>
    </div>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>