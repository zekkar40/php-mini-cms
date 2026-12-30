<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

$user = login_required($pdo);
$mode = is_string($_GET['mode'] ?? null) ? $_GET['mode'] : 'create';
if (!in_array($mode, ['create', 'edit'], true)) {
    render_error(404, 'Sayfa Bulunamadı', 'Aradığınız sayfa bulunamadı.');
}

$post = null;
$postId = null;
$selectedTagIds = [];

if ($mode === 'edit') {
    $idRaw = is_string($_GET['id'] ?? null) ? $_GET['id'] : '';
    if (!ctype_digit($idRaw) || (int)$idRaw <= 0) {
        render_error(404, 'Sayfa Bulunamadı', 'Aradığınız yazı bulunamadı.');
    }
    $postId = (int)$idRaw;

    $stmt = $pdo->prepare('SELECT * FROM posts WHERE id = ? LIMIT 1');
    $stmt->execute([$postId]);
    $found = $stmt->fetch();
    if ($found === false) {
        render_error(404, 'Sayfa Bulunamadı', 'Aradığınız yazı bulunamadı.');
    }
    $post = $found;

    // IDOR önlemi: sadece yazının sahibi veya editör/yönetici düzenleyebilir.
    if ((int)$post['author_id'] !== $user['id'] && !in_array($user['role'], ['editor', 'admin'], true)) {
        render_error(403, 'Yetkisiz Erişim', 'Bu sayfayı görüntüleme veya bu işlemi yapma yetkiniz bulunmuyor.');
    }

    $selectedTagIds = array_map('intval', array_column(fetch_post_tags($pdo, $postId), 'id'));
}

$allTags = $pdo->query('SELECT id, name, slug FROM tags ORDER BY name')->fetchAll();
$newTagsRaw = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_csrf();

    $title = is_string($_POST['title'] ?? null) ? trim($_POST['title']) : '';
    $content = is_string($_POST['content'] ?? null) ? trim($_POST['content']) : '';
    $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : 'draft';
    $updateSlug = ($_POST['update_slug'] ?? '') === '1';
    $selectedTagIdsRaw = is_array($_POST['tag_ids'] ?? null) ? $_POST['tag_ids'] : [];
    $newTagsRaw = is_string($_POST['new_tags'] ?? null) ? $_POST['new_tags'] : '';

    $titleLen = mb_strlen($title, 'UTF-8');
    $contentLen = mb_strlen($content, 'UTF-8');

    if ($titleLen < 3 || $titleLen > 160) {
        flash('Başlık 3 ile 160 karakter arasında olmalıdır.', 'danger');
    } elseif ($contentLen < 10) {
        flash('Yazı içeriği en az 10 karakter olmalıdır.', 'danger');
    } else {
        $now = utc_now_str();
        $pdo->beginTransaction();

        try {
            if ($mode === 'create') {
                // Durum değeri sunucuda rol kontrolüyle belirlenir; formdan status alınmaz.
                if ($action === 'publish' && in_array($user['role'], ['editor', 'admin'], true)) {
                    $status = 'published';
                    $publishedAt = $now;
                } elseif ($action === 'submit') {
                    $status = 'pending';
                    $publishedAt = null;
                } else {
                    $status = 'draft';
                    $publishedAt = null;
                }

                $slug = generate_unique_slug($pdo, 'posts', $title, null, 'yazi');
                $insertStmt = $pdo->prepare(
                    'INSERT INTO posts (author_id, title, slug, content, status, created_at, updated_at, published_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
                );
                $insertStmt->execute([$user['id'], $title, $slug, $content, $status, $now, $now, $publishedAt]);
                $newPostId = (int)$pdo->lastInsertId();

                $isPrivileged = in_array($user['role'], ['editor', 'admin'], true);
                $tagWarnings = sync_post_tags($pdo, $newPostId, $selectedTagIdsRaw, $newTagsRaw, $isPrivileged);
                $pdo->commit();

                foreach ($tagWarnings as $warning) {
                    flash($warning, 'warning');
                }
                

                if ($status === 'published') {
                    flash('Yazı oluşturuldu ve yayınlandı.', 'success');
                } elseif ($status === 'pending') {
                    flash('Yazı oluşturuldu ve editör onayına gönderildi.', 'success');
                } else {
                    flash('Yazı taslak olarak kaydedildi.', 'info');
                }
                redirect(app_url('/panel/yazilarim'));
            } else {
                $newStatus = (string)$post['status'];
                $newRejectionNote = $post['rejection_note'];
                $newPublishedAt = $post['published_at'];

                if (in_array($user['role'], ['editor', 'admin'], true)) {
                    if ($action === 'publish') {
                        $newStatus = 'published';
                        $newRejectionNote = null;
                        $newPublishedAt = $post['published_at'] ?: $now;
                    } elseif ($action === 'submit') {
                        $newStatus = 'pending';
                        $newRejectionNote = null;
                        $newPublishedAt = null;
                    } elseif ($action === 'draft') {
                        $newStatus = 'draft';
                        $newPublishedAt = null;
                    }
                    // action === 'save' mevcut durumu korur.
                } else {
                    // Yazar yayındaki bir yazıyı düzenlerse onay atlatmasını önlemek için taslağa/onaya alınır.
                    if ($action === 'submit') {
                        $newStatus = 'pending';
                        $newRejectionNote = null;
                        $newPublishedAt = null;
                    } else {
                        $newStatus = 'draft';
                        $newPublishedAt = null;
                    }
                }

                $newSlug = (string)$post['slug'];
                if ($updateSlug) {
                    $newSlug = generate_unique_slug($pdo, 'posts', $title, $postId, 'yazi');
                }

                $updStmt = $pdo->prepare(
                    'UPDATE posts
                     SET title = ?, slug = ?, content = ?, status = ?,
                         rejection_note = ?, updated_at = ?, published_at = ?
                     WHERE id = ?'
                );
                $updStmt->execute([
                    $title,
                    $newSlug,
                    $content,
                    $newStatus,
                    $newRejectionNote,
                    $now,
                    $newPublishedAt,
                    $postId,
                ]);

                $isPrivileged = in_array($user['role'], ['editor', 'admin'], true);
                $tagWarnings = sync_post_tags($pdo, $postId, $selectedTagIdsRaw, $newTagsRaw, $isPrivileged);
                $pdo->commit();

                foreach ($tagWarnings as $warning) {
                    flash($warning, 'warning');
                }
                

                flash('Yazı güncellendi.', 'success');
                if ($user['id'] !== (int)$post['author_id'] && in_array($user['role'], ['editor', 'admin'], true)) {
                    redirect(app_url('/admin/onay'));
                }
                redirect(app_url('/panel/yazilarim'));
            }
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $ex;
        }
    }

    // Doğrulama hatasında kullanıcının girdiği değerleri formda koru.
    $selectedTagIds = [];
    foreach ($selectedTagIdsRaw as $rawId) {
        if (is_string($rawId) && ctype_digit($rawId)) {
            $selectedTagIds[] = (int)$rawId;
        }
    }

    if ($mode === 'edit') {
        $post['title'] = $title;
        $post['content'] = $content;
    } else {
        $post = [
            'title' => $title,
            'content' => $content,
            'status' => 'draft',
            'slug' => '',
            'rejection_note' => null,
        ];
    }
}

$formAction = $mode === 'edit'
    ? app_url('/panel/yazi/' . (int)$post['id'] . '/duzenle')
    : app_url('/panel/yazi/yeni');

$pageTitle = $mode === 'edit' ? 'Yazıyı Düzenle' : 'Yeni Yazı';
require __DIR__ . '/includes/header.php';
?>
<div class="card form-card">
    <h1 style="margin-top:0;"><?= $mode === 'edit' ? 'Yazıyı Düzenle' : 'Yeni Yazı Oluştur' ?></h1>

    <?php if ($mode === 'edit'): ?>
        <p class="subtitle" style="margin-bottom:16px;">
            Durum: <span class="badge status-<?= e($post['status']) ?>"><?= e(STATUS_LABELS[$post['status']] ?? $post['status']) ?></span>
            · URL: <span class="slug-preview">/yazi/<?= e($post['slug']) ?></span>
        </p>
        <?php if (!empty($post['rejection_note'])): ?>
            <div class="note-box" style="margin-bottom:16px;">
                <strong>Önceki red gerekçesi:</strong> <?= e($post['rejection_note']) ?>
            </div>
        <?php endif; ?>
        <?php if ($post['status'] === 'published' && $currentUser['role'] === 'author'): ?>
            <div class="alert alert-warning" style="margin-bottom:16px;">
                Yayındaki bir yazıyı yazar rolüyle düzenlediğinde, onay sürecini atlatmamak için yazı yeniden taslağa veya onaya alınır.
            </div>
        <?php endif; ?>
    <?php endif; ?>

        <form method="post" action="<?= e($formAction) ?>"
          onkeydown="if (event.key === 'Enter' && event.target.tagName === 'INPUT') event.preventDefault();">
        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">

        <div class="form-group">
            <label for="title">Başlık</label>
            <input type="text" id="title" name="title" value="<?= e($post['title'] ?? '') ?>"
                   minlength="3" maxlength="160" required placeholder="Örn: MySQL ile Güvenli İlişkisel Tasarım">
            <div class="form-hint">Türkçe karakterler otomatik olarak SEO dostu slug adresine çevrilir.</div>
        </div>

        <?php if ($mode === 'edit'): ?>
            <div class="form-group">
                <label class="checkbox-row">
                    <input type="checkbox" name="update_slug" value="1">
                    Başlık değiştiyse URL'yi (slug) de yeniden oluştur
                </label>
            </div>
        <?php endif; ?>

        <div class="form-group">
            <label for="content">İçerik</label>
            <textarea id="content" name="content" minlength="10" required placeholder="Yazı içeriğini buraya yaz..."><?= e($post['content'] ?? '') ?></textarea>
            <div class="form-hint">Güvenlik (XSS koruması) için düz metin kabul edilir; satır sonları korunur.</div>
        </div>

        <div class="form-group">
            <label>Mevcut Etiketlerden Seç (Many-to-Many)</label>
            <?php if (!empty($allTags)): ?>
                <div class="tag-checkbox-grid">
                    <?php foreach ($allTags as $tag): ?>
                        <label class="tag-checkbox">
                            <input type="checkbox" name="tag_ids[]" value="<?= (int)$tag['id'] ?>"
                                   <?= in_array((int)$tag['id'], $selectedTagIds, true) ? 'checked' : '' ?>>
                            #<?= e($tag['name']) ?>
                        </label>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <p class="subtitle">Henüz tanımlı etiket yok; aşağıdan yeni etiket ekleyebilirsin.</p>
            <?php endif; ?>
        </div>

        <div class="form-group">
            <label for="new_tags">Yeni Etiket Ekle (isteğe bağlı)</label>
            <input type="text" id="new_tags" name="new_tags" value="<?= e($newTagsRaw) ?>"
                   placeholder="Örn: Docker, Veritabanı, REST API">
            <div class="form-hint">Birden fazla etiketi virgülle ayırabilirsin; otomatik slug oluşturulur.</div>
        </div>

        <div class="form-actions">
            <?php if ($mode === 'edit' && in_array($currentUser['role'], ['editor', 'admin'], true)): ?>
                <button type="submit" name="action" value="save" class="btn btn-primary">Değişiklikleri Kaydet</button>
            <?php endif; ?>
            <button type="submit" name="action" value="draft" class="btn btn-outline">Taslak Olarak Kaydet</button>
            <button type="submit" name="action" value="submit" class="btn btn-warning">Onaya Gönder</button>
            <?php if (in_array($currentUser['role'], ['editor', 'admin'], true)): ?>
                <button type="submit" name="action" value="publish" class="btn btn-success">Doğrudan Yayınla</button>
            <?php endif; ?>
            <a href="<?= e(app_url('/panel/yazilarim')) ?>" class="btn btn-outline">Vazgeç</a>
        </div>
    </form>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>