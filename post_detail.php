<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

$slug = is_string($_GET['slug'] ?? null) ? trim($_GET['slug']) : '';
if ($slug === '') {
    render_error(404, 'Sayfa Bulunamadı', 'Aradığınız sayfa veya yazı bulunamadı (ya da henüz yayında değil).');
}

$stmt = $pdo->prepare(
    'SELECT p.*, u.username AS author_name
     FROM posts p
     JOIN users u ON u.id = p.author_id
     WHERE p.slug = ?
     LIMIT 1'
);
$stmt->execute([$slug]);
$post = $stmt->fetch();

if ($post === false) {
    render_error(404, 'Sayfa Bulunamadı', 'Aradığınız sayfa veya yazı bulunamadı (ya da henüz yayında değil).');
}

$isPreview = $post['status'] !== 'published';
if ($isPreview) {
    $canPreview = $currentUser !== null && (
        $currentUser['id'] === (int)$post['author_id']
        || in_array($currentUser['role'], ['editor', 'admin'], true)
    );
    if (!$canPreview) {
        render_error(404, 'Sayfa Bulunamadı', 'Aradığınız sayfa veya yazı bulunamadı (ya da henüz yayında değil).');
    }
}

$postTags = fetch_post_tags($pdo, (int)$post['id']);
$postDate = substr((string)($post['published_at'] ?: $post['created_at']), 0, 10);

$pageTitle = (string)$post['title'];
require __DIR__ . '/includes/header.php';
?>
<article class="card" style="max-width: 820px; margin: 0 auto;">
    <?php if ($isPreview): ?>
        <div class="alert alert-warning" style="margin-bottom: 16px;">
            <strong>Önizleme Modu:</strong> Bu yazı henüz yayında değil. Mevcut durum:
            <strong><?= e(STATUS_LABELS[$post['status']] ?? $post['status']) ?></strong>.
        </div>
    <?php endif; ?>

    <?php if (!empty($post['rejection_note']) && $isPreview): ?>
        <div class="note-box" style="margin-bottom: 16px;">
            <strong>Editör Red Gerekçesi:</strong> <?= e($post['rejection_note']) ?>
        </div>
    <?php endif; ?>

    <h1 style="margin: 0 0 10px; line-height: 1.3;"><?= e($post['title']) ?></h1>
    <div class="post-meta">
        <span>Yazar: <a href="<?= e(app_url('/yazar/' . rawurlencode($post['author_name']))) ?>"><?= e($post['author_name']) ?></a></span>
        <span>·</span>
        <span><?= e($postDate) ?></span>
        <?php if ($isPreview): ?>
            <span class="badge status-<?= e($post['status']) ?>"><?= e(STATUS_LABELS[$post['status']] ?? $post['status']) ?></span>
        <?php endif; ?>
    </div>

    <?php if (!empty($postTags)): ?>
        <div class="tag-list" style="margin-bottom: 14px;">
            <?php foreach ($postTags as $t): ?>
                <a href="<?= e(app_url('/etiket/' . rawurlencode($t['slug']))) ?>" class="tag-chip">#<?= e($t['name']) ?></a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <div class="post-content"><?= e($post['content']) ?></div>

    <div class="form-actions" style="border-top: 1px solid var(--border); padding-top: 18px; margin-top: 28px;">
        <a href="<?= e(app_url('/')) ?>" class="btn btn-outline">← Ana Sayfaya Dön</a>
        <?php if ($currentUser !== null && ($currentUser['id'] === (int)$post['author_id'] || in_array($currentUser['role'], ['editor', 'admin'], true))): ?>
            <a href="<?= e(app_url('/panel/yazi/' . (int)$post['id'] . '/duzenle')) ?>" class="btn btn-primary">Yazıyı Düzenle</a>
        <?php endif; ?>
    </div>
</article>
<?php require __DIR__ . '/includes/footer.php'; ?>