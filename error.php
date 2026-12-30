<?php
declare(strict_types=1);

if (!isset($GLOBALS['pdo'])) {
    require_once __DIR__ . '/includes/bootstrap.php';
}

global $pdo, $currentUser, $csrfToken, $pendingCount;

if (!isset($currentUser) && isset($pdo) && $pdo instanceof PDO) {
    $currentUser = get_auth_user($pdo);
}
if (!isset($csrfToken)) {
    $csrfToken = get_csrf_token();
}
if (!isset($pendingCount) && isset($pdo) && $pdo instanceof PDO) {
    $pendingCount = get_pending_count($pdo, $currentUser ?? null);
}

$errorCode = isset($errorCode) ? (int)$errorCode : 404;
$errorTitle = isset($errorTitle) ? (string)$errorTitle : 'Sayfa Bulunamadı';
$errorMessage = isset($errorMessage) ? (string)$errorMessage : 'Aradığınız sayfa veya yazı bulunamadı (ya da henüz yayında değil).';

http_response_code($errorCode);
$pageTitle = 'Hata ' . $errorCode;
require __DIR__ . '/includes/header.php';
?>
<div class="card error-box">
    <p class="error-code"><?= e((string)$errorCode) ?></p>
    <h1 style="margin: 12px 0 8px;"><?= e($errorTitle) ?></h1>
    <p class="subtitle" style="margin-bottom: 22px;"><?= e($errorMessage) ?></p>
    <a href="<?= e(app_url('/')) ?>" class="btn btn-primary">Ana Sayfaya Dön</a>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>