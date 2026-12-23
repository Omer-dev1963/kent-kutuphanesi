<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/guvenlik.php';

oturum_ve_basliklari_baslat();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_dogrula($_POST['csrf_token'] ?? null)) {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 3600, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
    session_start();
    mesaj_ekle('basari', 'Güvenli biçimde çıkış yapıldı.');
}

yonlendir('index.php');
