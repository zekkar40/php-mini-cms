<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

$actor = role_required($pdo, ['admin']);
$action = is_string($_GET['action'] ?? null) ? $_GET['action'] : '';

if ($action === 'role') {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        header('Allow: POST');
        render_error(405, 'İzin Verilmeyen Yöntem', 'Bu işlem yalnızca POST isteğiyle yapılabilir.');
    }
    require_csrf();

    $idRaw = is_string($_GET['id'] ?? null) ? $_GET['id'] : '';
    if (!ctype_digit($idRaw) || (int)$idRaw <= 0) {
        render_error(404, 'Sayfa Bulunamadı', 'Kullanıcı bulunamadı.');
    }
    $userId = (int)$idRaw;
    $newRole = is_string($_POST['role'] ?? null) ? $_POST['role'] : '';

    if (!in_array($newRole, ALLOWED_ROLES, true)) {
        flash('Geçersiz rol seçimi.', 'danger');
        redirect(app_url('/admin/kullanicilar'));
    }

    if ($userId === $actor['id'] && $newRole !== 'admin') {
        flash('Sistemin yöneticisiz kalmaması için kendi yönetici rolünüzü düşüremezsiniz.', 'warning');
        redirect(app_url('/admin/kullanicilar'));
    }

    $findStmt = $pdo->prepare('SELECT id, username FROM users WHERE id = ? LIMIT 1');
    $findStmt->execute([$userId]);
    $target = $findStmt->fetch();
    if ($target === false) {
        render_error(404, 'Sayfa Bulunamadı', 'Kullanıcı bulunamadı.');
    }

    $updStmt = $pdo->prepare('UPDATE users SET role = ? WHERE id = ?');
    $updStmt->execute([$newRole, $userId]);
    $roleLabel = ROLE_LABELS[$newRole] ?? $newRole;
    flash("{$target['username']} kullanıcısının rolü '{$roleLabel}' olarak güncellendi.", 'success');
    redirect(app_url('/admin/kullanicilar'));
}

if ($action !== '') {
    render_error(404, 'Sayfa Bulunamadı', 'İstenen işlem bulunamadı.');
}

$users = $pdo->query(
    'SELECT u.id, u.username, u.email, u.role, u.created_at,
            COUNT(p.id) AS post_count
     FROM users u
     LEFT JOIN posts p ON p.author_id = u.id
     GROUP BY u.id, u.username, u.email, u.role, u.created_at
     ORDER BY u.id ASC'
)->fetchAll();

$pageTitle = 'Kullanıcı Yönetimi';
require __DIR__ . '/includes/header.php';
?>
<div class="page-header">
    <div>
        <h1>Kullanıcı Yönetimi</h1>
        <p class="subtitle">Sadece yöneticilerin erişebildiği rol yönetim ekranı. Rol değişiklikleri oturumu kapatmadan anında geçerli olur.</p>
    </div>
</div>

<div class="table-wrap">
    <table>
        <thead>
            <tr>
                <th>Kullanıcı</th>
                <th>E-posta</th>
                <th>Yazı Sayısı</th>
                <th>Mevcut Rol</th>
                <th>Rolü Güncelle</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($users as $u): ?>
                <tr>
                    <td>
                        <strong><a href="<?= e(app_url('/yazar/' . rawurlencode($u['username']))) ?>"><?= e($u['username']) ?></a></strong><br>
                        <span class="form-hint">Kayıt: <?= e(!empty($u['created_at']) ? substr((string)$u['created_at'], 0, 10) : '-') ?></span>
                    </td>
                    <td><?= e($u['email']) ?></td>
                    <td><?= (int)$u['post_count'] ?></td>
                    <td><span class="badge role-<?= e($u['role']) ?>"><?= e(ROLE_LABELS[$u['role']] ?? $u['role']) ?></span></td>
                    <td>
                        <form method="post" action="<?= e(app_url('/admin/kullanicilar/' . (int)$u['id'] . '/rol')) ?>" class="actions-cell">
                            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                            <select name="role" style="width:auto;">
                                <option value="author" <?= $u['role'] === 'author' ? 'selected' : '' ?>>Yazar</option>
                                <option value="editor" <?= $u['role'] === 'editor' ? 'selected' : '' ?>>Editör</option>
                                <option value="admin" <?= $u['role'] === 'admin' ? 'selected' : '' ?>>Yönetici</option>
                            </select>
                            <button type="submit" class="btn btn-sm btn-primary">Kaydet</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>