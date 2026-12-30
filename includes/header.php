<?php
declare(strict_types=1);
$pageTitle = isset($pageTitle) && $pageTitle !== '' ? (string)$pageTitle : 'Mini CMS';
$flashes = get_flashes();
?>
<!doctype html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?> | Çok Yazarlı Blog</title>
    <link rel="stylesheet" href="<?= e(app_url('/static/style.css')) ?>">
</head>
<body>
    <header class="navbar">
        <div class="container nav-inner">
            <a href="<?= e(app_url('/')) ?>" class="brand">Mini CMS Blog</a>
            <nav class="nav-links">
                <a href="<?= e(app_url('/')) ?>" class="nav-link">Ana Sayfa</a>
                <?php if ($currentUser !== null): ?>
                    <a href="<?= e(app_url('/panel/yazilarim')) ?>" class="nav-link">Yazılarım</a>
                    <a href="<?= e(app_url('/panel/yazi/yeni')) ?>" class="nav-link">Yeni Yazı</a>
                    <?php if (in_array($currentUser['role'], ['editor', 'admin'], true)): ?>
                        <a href="<?= e(app_url('/admin/onay')) ?>" class="nav-link">
                            Onay Paneli<?php if ($pendingCount > 0): ?><span class="nav-badge"><?= (int)$pendingCount ?></span><?php endif; ?>
                        </a>
                        <a href="<?= e(app_url('/admin/etiketler')) ?>" class="nav-link">Etiketler</a>
                    <?php endif; ?>
                    <?php if ($currentUser['role'] === 'admin'): ?>
                        <a href="<?= e(app_url('/admin/kullanicilar')) ?>" class="nav-link">Kullanıcılar</a>
                    <?php endif; ?>
                    <span class="nav-user"><?= e($currentUser['username']) ?> · <?= e(ROLE_LABELS[$currentUser['role']] ?? $currentUser['role']) ?></span>
                    <form method="post" action="<?= e(app_url('/logout')) ?>" class="inline-form">
                        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                        <button type="submit" class="btn btn-sm btn-outline">Çıkış</button>
                    </form>
                <?php else: ?>
                    <a href="<?= e(app_url('/login')) ?>" class="nav-link">Giriş Yap</a>
                    <a href="<?= e(app_url('/register')) ?>" class="btn btn-sm btn-primary">Yazar Ol</a>
                <?php endif; ?>
            </nav>
        </div>
    </header>

    <main class="container">
        <?php if (!empty($flashes)): ?>
            <div class="alerts">
                <?php foreach ($flashes as $item): ?>
                    <div class="alert alert-<?= e($item['category']) ?>"><?= e($item['message']) ?></div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>