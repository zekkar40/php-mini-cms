<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    header('Allow: POST');
    render_error(405, 'İzin Verilmeyen Yöntem', 'Bu işlem yalnızca POST isteğiyle yapılabilir.');
}

$action = is_string($_GET['action'] ?? null) ? $_GET['action'] : '';
$idRaw = is_string($_GET['id'] ?? null) ? $_GET['id'] : '';

if (!ctype_digit($idRaw) || (int)$idRaw <= 0) {
    render_error(404, 'Sayfa Bulunamadı', 'Aradığınız yazı bulunamadı.');
}
$postId = (int)$idRaw;

switch ($action) {
        case 'submit':
        $user = login_required($pdo);
        require_csrf();

        $stmt = $pdo->prepare('SELECT id, author_id, status FROM posts WHERE id = ? LIMIT 1');
        $stmt->execute([$postId]);
        $post = $stmt->fetch();

        if ($post === false) {
            render_error(404, 'Sayfa Bulunamadı', 'Aradığınız yazı bulunamadı.');
        }
        if ((int)$post['author_id'] !== $user['id'] && !in_array($user['role'], ['editor', 'admin'], true)) {
            render_error(403, 'Yetkisiz Erişim', 'Bu işlemi yapma yetkiniz bulunmuyor.');
        }
        if (!in_array($post['status'], ['draft', 'rejected'], true)) {
            flash('Sadece taslak veya reddedilen yazılar onaya gönderilebilir.', 'warning');
            redirect(app_url('/panel/yazilarim'));
        }

        $upd = $pdo->prepare(
            "UPDATE posts
             SET status = 'pending', rejection_note = NULL, updated_at = ?
             WHERE id = ? AND status IN ('draft', 'rejected')"
        );
        $upd->execute([utc_now_str(), $postId]);

        if ($upd->rowCount() === 0) {
            flash('Yazının durumu değiştiği için onaya gönderilmedi.', 'warning');
            redirect(app_url('/panel/yazilarim'));
        }

        flash('Yazı editör onayına gönderildi.', 'success');
        redirect(app_url('/panel/yazilarim'));

    case 'delete':
        $user = login_required($pdo);
        require_csrf();

        $nextUrl = is_string($_POST['next'] ?? null) ? $_POST['next'] : null;

        $stmt = $pdo->prepare('SELECT id, author_id FROM posts WHERE id = ? LIMIT 1');
        $stmt->execute([$postId]);
        $post = $stmt->fetch();

        if ($post === false) {
            render_error(404, 'Sayfa Bulunamadı', 'Aradığınız yazı bulunamadı.');
        }
        if ((int)$post['author_id'] !== $user['id'] && $user['role'] !== 'admin') {
            render_error(403, 'Yetkisiz Erişim', 'Bu işlemi yapma yetkiniz bulunmuyor.');
        }

        $del = $pdo->prepare('DELETE FROM posts WHERE id = ?');
        $del->execute([$postId]);

        flash('Yazı silindi.', 'info');
        if (is_safe_next_url($nextUrl)) {
            redirect($nextUrl);
        }
        redirect(app_url('/panel/yazilarim'));

    case 'approve':
        role_required($pdo, ['editor', 'admin']);
        require_csrf();

        $expectedHash = is_string($_POST['review_hash'] ?? null) ? trim($_POST['review_hash']) : '';
        if ($expectedHash === '' || preg_match('/^[a-f0-9]{64}$/', $expectedHash) !== 1) {
            flash('Onay doğrulama bilgisi eksik veya geçersiz. Sayfayı yenileyip yazıyı tekrar kontrol et.', 'warning');
            redirect(app_url('/admin/onay') . '?status=pending');
        }

        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('SELECT id, title, slug, content, status FROM posts WHERE id = ? LIMIT 1');
            $stmt->execute([$postId]);
            $post = $stmt->fetch();

            if ($post === false) {
                $pdo->rollBack();
                render_error(404, 'Sayfa Bulunamadı', 'Aradığınız yazı bulunamadı.');
            }
            if ($post['status'] !== 'pending') {
                $pdo->rollBack();
                flash('Bu işlem yalnızca onay bekleyen yazılara uygulanabilir.', 'warning');
                redirect(app_url('/admin/onay'));
            }

            $tagStmt = $pdo->prepare('SELECT tag_id FROM post_tags WHERE post_id = ? ORDER BY tag_id');
            $tagStmt->execute([$postId]);
            $currentTagIds = $tagStmt->fetchAll(PDO::FETCH_COLUMN);

            $currentHash = build_review_hash($post, $currentTagIds);
            if (!hash_equals($currentHash, $expectedHash)) {
                $pdo->rollBack();
                flash('Sen incelerken yazı (başlık, içerik veya etiketler) değişmiş. Lütfen güncel hâlini kontrol edip yeniden onayla.', 'warning');
                redirect(app_url('/admin/onay') . '?status=pending');
            }

            $now = utc_now_str();
            $upd = $pdo->prepare(
                "UPDATE posts
                 SET status = 'published',
                     rejection_note = NULL,
                     published_at = COALESCE(published_at, ?),
                     updated_at = ?
                 WHERE id = ? AND status = 'pending'"
            );
            $upd->execute([$now, $now, $postId]);
            $pdo->commit();
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $ex;
        }

        flash('Yazı onaylandı ve yayına alındı.', 'success');
        redirect(app_url('/admin/onay') . '?status=pending');

       case 'reject':
        role_required($pdo, ['editor', 'admin']);
        require_csrf();

        $note = is_string($_POST['rejection_note'] ?? null) ? trim($_POST['rejection_note']) : '';
        if (mb_strlen($note, 'UTF-8') < 3) {
            flash('Reddetme işlemi için en az 3 karakterlik bir gerekçe yazmalısınız.', 'warning');
            redirect(app_url('/admin/onay') . '?status=pending');
        }
        $note = mb_substr($note, 0, 500, 'UTF-8');

        $stmt = $pdo->prepare('SELECT id, status FROM posts WHERE id = ? LIMIT 1');
        $stmt->execute([$postId]);
        $post = $stmt->fetch();

        if ($post === false) {
            render_error(404, 'Sayfa Bulunamadı', 'Aradığınız yazı bulunamadı.');
        }
        if ($post['status'] !== 'pending') {
            flash('Bu işlem yalnızca onay bekleyen yazılara uygulanabilir.', 'warning');
            redirect(app_url('/admin/onay'));
        }

        $upd = $pdo->prepare(
            "UPDATE posts
             SET status = 'rejected',
                 rejection_note = ?,
                 published_at = NULL,
                 updated_at = ?
             WHERE id = ? AND status = 'pending'"
        );
        $upd->execute([$note, utc_now_str(), $postId]);

        if ($upd->rowCount() === 0) {
            flash('Yazının durumu değiştiği için reddetme işlemi yapılmadı.', 'warning');
            redirect(app_url('/admin/onay') . '?status=pending');
        }

        flash('Yazı gerekçeyle reddedildi ve yazara geri gönderildi.', 'info');
        redirect(app_url('/admin/onay') . '?status=pending');

   case 'unpublish':
        role_required($pdo, ['editor', 'admin']);
        require_csrf();

        $stmt = $pdo->prepare('SELECT id, status FROM posts WHERE id = ? LIMIT 1');
        $stmt->execute([$postId]);
        $post = $stmt->fetch();

        if ($post === false) {
            render_error(404, 'Sayfa Bulunamadı', 'Aradığınız yazı bulunamadı.');
        }
        if ($post['status'] !== 'published') {
            flash('Bu işlem yalnızca yayındaki yazılara uygulanabilir.', 'warning');
            redirect(app_url('/admin/onay') . '?status=published');
        }

        $upd = $pdo->prepare(
            "UPDATE posts
             SET status = 'draft', published_at = NULL, updated_at = ?
             WHERE id = ? AND status = 'published'"
        );
        $upd->execute([utc_now_str(), $postId]);

        if ($upd->rowCount() === 0) {
            flash('Yazı artık yayında olmadığı için işlem yapılmadı.', 'warning');
            redirect(app_url('/admin/onay') . '?status=published');
        }

        flash('Yazı yayından kaldırıldı ve taslağa çekildi.', 'info');
        redirect(app_url('/admin/onay') . '?status=published');

    default:
        render_error(404, 'Sayfa Bulunamadı', 'İstenen işlem bulunamadı.');
}