<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

role_required($pdo, ['editor', 'admin']);
$action = is_string($_GET['action'] ?? null) ? $_GET['action'] : '';

if ($action === 'add') {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        header('Allow: POST');
        render_error(405, 'İzin Verilmeyen Yöntem', 'Bu işlem yalnızca POST isteğiyle yapılabilir.');
    }
    require_csrf();

    $rawName = is_string($_POST['name'] ?? null) ? $_POST['name'] : '';
    $name = preg_replace('/\s+/u', ' ', trim($rawName)) ?? '';
    $len = mb_strlen($name, 'UTF-8');

    if ($len < 1 || $len > 40) {
        flash('Etiket adı 1 ile 40 karakter arasında olmalıdır.', 'danger');
        redirect(app_url('/admin/etiketler'));
    }

    if (preg_match('/[\p{L}\p{N}]/u', $name) !== 1) {
        flash('Etiket adı en az bir harf veya rakam içermelidir.', 'danger');
        redirect(app_url('/admin/etiketler'));
    }

    $baseSlug = slugify($name, '');
    if ($baseSlug === '') {
        flash('Etiket adı en az bir harf veya rakam içermelidir.', 'danger');
        redirect(app_url('/admin/etiketler'));
    }

    $checkStmt = $pdo->prepare('SELECT id FROM tags WHERE LOWER(name) = LOWER(?) OR slug = ? LIMIT 1');
    $checkStmt->execute([$name, $baseSlug]);
    if ($checkStmt->fetchColumn() !== false) {
        flash("Bu etiket (veya aynı URL'ye sahip bir etiket) zaten mevcut.", 'warning');
    } else {
        $tagSlug = generate_unique_slug($pdo, 'tags', $name, null, 'etiket');
        $insertStmt = $pdo->prepare('INSERT INTO tags (name, slug) VALUES (?, ?)');
        $insertStmt->execute([$name, $tagSlug]);
        flash("'{$name}' etiketi eklendi.", 'success');
    }
    redirect(app_url('/admin/etiketler'));
}

if ($action === 'delete') {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        header('Allow: POST');
        render_error(405, 'İzin Verilmeyen Yöntem', 'Bu işlem yalnızca POST isteğiyle yapılabilir.');
    }
    require_csrf();

    $idRaw = is_string($_GET['id'] ?? null) ? $_GET['id'] : '';
    if (!ctype_digit($idRaw) || (int)$idRaw <= 0) {
        render_error(404, 'Sayfa Bulunamadı', 'Etiket bulunamadı.');
    }
    $tagId = (int)$idRaw;

    $findStmt = $pdo->prepare('SELECT id, name FROM tags WHERE id = ? LIMIT 1');
    $findStmt->execute([$tagId]);
    $tag = $findStmt->fetch();
    if ($tag === false) {
        render_error(404, 'Sayfa Bulunamadı', 'Etiket bulunamadı.');
    }

    $delStmt = $pdo->prepare('DELETE FROM tags WHERE id = ?');
    $delStmt->execute([$tagId]);
    flash("'{$tag['name']}' etiketi silindi.", 'info');
    redirect(app_url('/admin/etiketler'));
}

if ($action !== '') {
    render_error(404, 'Sayfa Bulunamadı', 'İstenen işlem bulunamadı.');
}

$tags = $pdo->query(
    "SELECT t.id, t.name, t.slug,
            COUNT(pt.post_id) AS total_count,
            COUNT(CASE WHEN p.status = 'published' THEN 1 END) AS published_count
     FROM tags t
     LEFT JOIN post_tags pt ON pt.tag_id = t.id
     LEFT JOIN posts p ON p.id = pt.post_id
     GROUP BY t.id, t.name, t.slug
     ORDER BY t.name"
)->fetchAll();

$pageTitle = 'Etiket Yönetimi';
require __DIR__ . '/includes/header.php';
?>
<div class="page-header">
    <div>
        <h1>Etiket Yönetimi</h1>
        <p class="subtitle">Etiketleri ekle veya sil. Bir etiket silindiğinde yazılar silinmez, yalnızca köprü tablodaki bağ kalkar.</p>
    </div>
</div>

<div class="card" style="margin-bottom: 20px;">
    <form method="post" action="<?= e(app_url('/admin/etiketler/ekle')) ?>" class="search-bar" style="margin-bottom:0;">
        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
        <input type="text" name="name" minlength="1" maxlength="40" required placeholder="Yeni etiket adı (ör. C#, Yapay Zeka)">
        <button type="submit" class="btn btn-primary">Etiket Ekle</button>
    </form>
</div>

<?php if (!empty($tags)): ?>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Etiket Adı</th>
                    <th>Slug URL</th>
                    <th>Yayındaki Yazı</th>
                    <th>Toplam Bağlı Yazı</th>
                    <th>İşlem</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($tags as $tag): ?>
                    <tr>
                        <td><strong><?= e($tag['name']) ?></strong></td>
                        <td><a href="<?= e(app_url('/etiket/' . rawurlencode($tag['slug']))) ?>" class="slug-preview">/etiket/<?= e($tag['slug']) ?></a></td>
                        <td><?= (int)$tag['published_count'] ?></td>
                        <td><?= (int)$tag['total_count'] ?></td>
                        <td>
                            <form method="post" action="<?= e(app_url('/admin/etiketler/' . (int)$tag['id'] . '/sil')) ?>"
                                  class="inline-form" onsubmit="return confirm('Etiket silinsin mi?');">
                                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                <button type="submit" class="btn btn-sm btn-danger">Sil</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php else: ?>
    <div class="empty-state">Henüz hiç etiket yok.</div>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>