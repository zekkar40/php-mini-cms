<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    header('Allow: POST');
    render_error(405, 'İzin Verilmeyen Yöntem', 'Çıkış işlemi yalnızca POST isteğiyle yapılabilir.');
}

require_csrf();
$_SESSION = [];
session_regenerate_id(true);
flash('Çıkış yapıldı.', 'info');
redirect(app_url('/'));