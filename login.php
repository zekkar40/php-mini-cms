<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

if ($currentUser !== null) {
    redirect(app_url('/panel/yazilarim'));
}

$nextUrl = is_string($_GET['next'] ?? null) ? $_GET['next'] : '';
$statusCode = 200;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_csrf();
    $identifier = is_string($_POST['identifier'] ?? null) ? trim($_POST['identifier']) : '';
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $nextUrl = is_string($_POST['next'] ?? null) ? $_POST['next'] : '';

    if ($identifier === '' || $password === '') {
        flash('Kullanıcı adı/e-posta ve şifre alanları zorunludur.', 'danger');
    } else {
        $stmt = $pdo->prepare(
            'SELECT id, username, email, password_hash, role
             FROM users
             WHERE username = ? OR LOWER(email) = LOWER(?)
             LIMIT 1'
        );
        $stmt->execute([$identifier, $identifier]);
        $user = $stmt->fetch();
        $userOrNull = $user === false ? null : $user;

        $attemptKey = login_attempt_key($identifier, $userOrNull);
        $ipKey = login_ip_key();

        $ipAllowed = consume_login_attempt($pdo, $ipKey, MAX_IP_LOGIN_ATTEMPTS);
        $accountAllowed = $ipAllowed ? consume_login_attempt($pdo, $attemptKey, MAX_LOGIN_ATTEMPTS) : false;

        if (!$ipAllowed || !$accountAllowed) {
            flash('Çok fazla hatalı deneme. 5 dakika sonra tekrar deneyin.', 'danger');
            $statusCode = 429;
        } elseif ($userOrNull !== null && password_verify($password, (string)$userOrNull['password_hash'])) {
            clear_failed_logins($pdo, $attemptKey);
            release_login_attempt($pdo, $ipKey);
            $_SESSION = [];
            session_regenerate_id(true);
            $_SESSION['user_id'] = (int)$userOrNull['id'];
            get_csrf_token();
            flash('Hoş geldin, ' . $userOrNull['username'] . '!', 'success');

            if (is_safe_next_url($nextUrl)) {
                redirect($nextUrl);
            }
            if (in_array($userOrNull['role'], ['editor', 'admin'], true)) {
                redirect(app_url('/admin/onay'));
            }
            redirect(app_url('/panel/yazilarim'));
        } else {
            flash('Kullanıcı adı/e-posta veya şifre hatalı.', 'danger');
        }
    }
}

http_response_code($statusCode);
$pageTitle = 'Giriş Yap';
require __DIR__ . '/includes/header.php';
?>
<div class="card auth-card">
    <h1 style="margin-top:0;">Giriş Yap</h1>
    <p class="subtitle" style="margin-bottom:18px;">Yazar veya yönetim paneline erişmek için giriş yapın.</p>

    <form method="post" action="<?= e(app_url('/login')) ?>">
        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
        <input type="hidden" name="next" value="<?= e($nextUrl) ?>">

        <div class="form-group">
            <label for="identifier">Kullanıcı Adı veya E-posta</label>
            <input type="text" id="identifier" name="identifier" required autocomplete="username">
        </div>

        <div class="form-group">
            <label for="password">Şifre</label>
            <input type="password" id="password" name="password" required autocomplete="current-password">
        </div>

        <button type="submit" class="btn btn-primary" style="width:100%;">Giriş Yap</button>
    </form>

    <p class="form-hint" style="text-align:center; margin-top:14px;">
        Hesabın yok mu? <a href="<?= e(app_url('/register')) ?>">Yazar hesabı oluştur</a>
    </p>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>