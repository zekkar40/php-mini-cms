<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

if ($currentUser !== null) {
    redirect(app_url('/'));
}

$formData = ['username' => '', 'email' => ''];

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_csrf();

    $username = is_string($_POST['username'] ?? null) ? trim($_POST['username']) : '';
    $email = is_string($_POST['email'] ?? null) ? mb_strtolower(trim($_POST['email']), 'UTF-8') : '';
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $passwordConfirm = is_string($_POST['password_confirm'] ?? null) ? $_POST['password_confirm'] : '';
    $formData = ['username' => $username, 'email' => $email];

   $commonWeakPasswords = [
        '12345678', '123456789', '1234567890', '87654321',
        '00000000', '11111111', '12341234', '123123123',
        'password', 'password1', 'password123',
        'qwertyui', 'qwertyuiop', 'qwerty123', 'asdfghjk',
        '1q2w3e4r', 'abc12345', 'abcd1234',
        'admin123', 'admin1234', 'sifre123', 'sifre1234',
        'parola123', 'parola1234', 'letmein1', 'welcome1', 'iloveyou',
    ];
    $passwordLower = mb_strtolower($password, 'UTF-8');
    $usernameLower = mb_strtolower($username, 'UTF-8');
    $emailLocal = strstr($email, '@', true);
    $isWeakPassword = in_array($passwordLower, $commonWeakPasswords, true)
        || preg_match('/^(.)\1+$/u', $password) === 1
        || preg_match('/\p{L}/u', $password) !== 1
        || preg_match('/\d/', $password) !== 1
        || $passwordLower === $usernameLower
        || $passwordLower === $email
        || ($emailLocal !== false && $emailLocal !== '' && $passwordLower === $emailLocal);

    if (!preg_match(USERNAME_RE, $username)) {
        flash('Kullanıcı adı 3-30 karakter olmalı ve sadece harf, rakam, _ veya - içermelidir.', 'danger');
    } elseif (mb_strlen($email, 'UTF-8') > 191) {
        flash('E-posta adresi en fazla 191 karakter olabilir.', 'danger');
    } elseif (!preg_match(EMAIL_RE, $email)) {
        flash('Geçerli bir e-posta adresi girin.', 'danger');
    } elseif (mb_strlen($password, 'UTF-8') < 8) {
        flash('Şifre en az 8 karakter olmalıdır.', 'danger');
    } elseif ($isWeakPassword) {
        flash('Şifre çok zayıf. En az bir harf ve bir rakam içermeli; 12345678, sifre123 veya kullanıcı adınız gibi tahmin edilmesi kolay şifreler kullanmayın.', 'danger');
    } elseif ($password !== $passwordConfirm) {
        flash('Girilen şifreler birbiriyle eşleşmiyor.', 'danger');
    } else {
        $checkStmt = $pdo->prepare(
            'SELECT 1 FROM users WHERE LOWER(username) = LOWER(?) OR LOWER(email) = LOWER(?) LIMIT 1'
        );
        $checkStmt->execute([$username, $email]);

        if ($checkStmt->fetchColumn() !== false) {
            flash('Bu kullanıcı adı veya e-posta adresi zaten kayıtlı.', 'danger');
        } else {
            try {
                // Kayıt olan herkese sunucu tarafında sabit olarak 'author' rolü atanır.
                $insertStmt = $pdo->prepare(
                    "INSERT INTO users (username, email, password_hash, role)
                     VALUES (?, ?, ?, 'author')"
                );
                $insertStmt->execute([
                    $username,
                    $email,
                    password_hash($password, PASSWORD_DEFAULT),
                ]);

                flash('Hesabınız oluşturuldu. Şimdi giriş yapabilirsiniz.', 'success');
                redirect(app_url('/login'));
            } catch (PDOException $ex) {
                if (($ex->errorInfo[0] ?? '') === '23000' || (int)($ex->errorInfo[1] ?? 0) === 1062) {
                    flash('Bu kullanıcı adı veya e-posta adresi zaten kayıtlı.', 'danger');
                } else {
                    throw $ex;
                }
            }
        }
    }
}

$pageTitle = 'Yazar Kaydı';
require __DIR__ . '/includes/header.php';
?>
<div class="card auth-card">
    <h1 style="margin-top:0;">Yazar Hesabı Oluştur</h1>
    <p class="subtitle" style="margin-bottom:18px;">Yeni kayıtlar otomatik olarak <strong>Yazar</strong> rolüyle açılır.</p>

    <form method="post" action="<?= e(app_url('/register')) ?>">
        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">

        <div class="form-group">
            <label for="username">Kullanıcı Adı</label>
            <input type="text" id="username" name="username" value="<?= e($formData['username']) ?>"
                   minlength="3" maxlength="30" required autocomplete="username">
            
        </div>

        <div class="form-group">
            <label for="email">E-posta</label>
            <input type="email" id="email" name="email" value="<?= e($formData['email']) ?>" maxlength="191" required autocomplete="email">
           
        </div>

        <div class="form-group">
            <label for="password">Şifre</label>
            <input type="password" id="password" name="password" minlength="8" required autocomplete="new-password">
            
        </div>

        <div class="form-group">
            <label for="password_confirm">Şifre (Tekrar)</label>
            <input type="password" id="password_confirm" name="password_confirm" minlength="8" required autocomplete="new-password">
        </div>

        <button type="submit" class="btn btn-primary" style="width:100%;">Kayıt Ol</button>
    </form>

    <p class="form-hint" style="text-align:center; margin-top:14px;">
        Zaten hesabın var mı? <a href="<?= e(app_url('/login')) ?>">Giriş yap</a>
    </p>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>