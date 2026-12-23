<?php
declare(strict_types=1);

/**
 * Güvenli HTTP başlıklarını ve oturum ayarlarını başlatır.
 */
function oturum_ve_basliklari_baslat(): void
{
    if (!headers_sent()) {
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net https://fonts.googleapis.com; script-src 'self' https://cdn.jsdelivr.net; font-src 'self' https://fonts.gstatic.com https://cdn.jsdelivr.net; img-src 'self' data:; object-src 'none'; base-uri 'self'; frame-ancestors 'none'; form-action 'self'");
    }

    if (session_status() === PHP_SESSION_NONE) {
        $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => $https,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        ini_set('session.use_strict_mode', '1');
        session_start();
    }
}

/**
 * XSS korumalı HTML çıktı kaçışı.
 */
function e(?string $metin): string
{
    return htmlspecialchars((string) $metin, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function csrf_token_al(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return (string) $_SESSION['csrf_token'];
}

function csrf_dogrula(?string $gelenToken): bool
{
    $beklenen = (string) ($_SESSION['csrf_token'] ?? '');
    if ($beklenen === '' || $gelenToken === null || $gelenToken === '') {
        return false;
    }
    return hash_equals($beklenen, $gelenToken);
}

function aktif_uye(): ?array
{
    return isset($_SESSION['uye']) && is_array($_SESSION['uye']) ? $_SESSION['uye'] : null;
}

function gorevli_mi(): bool
{
    $uye = aktif_uye();
    return $uye !== null && ($uye['rol'] ?? '') === 'gorevli';
}

function mesaj_ekle(string $tip, string $metin): void
{
    $_SESSION['flash'][] = ['tip' => $tip, 'metin' => $metin];
}

function mesajlari_al(): array
{
    $liste = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return is_array($liste) ? $liste : [];
}

function yonlendir(string $hedef): never
{
    // Açık yönlendirme (open redirect) koruması: yalnızca yerel yol kabul edilir
    if (preg_match('#^(?:https?:)?//#i', $hedef)) {
        $hedef = 'index.php';
    }
    header('Location: ' . $hedef);
    exit;
}

function kalan_sure_metni(string $sonTeslimTarihi, ?DateTimeImmutable $simdi = null): string
{
    $ref = $simdi ?? new DateTimeImmutable('now');
    $bitis = new DateTimeImmutable($sonTeslimTarihi);
    if ($bitis <= $ref) {
        return 'Süresi doldu';
    }
    $fark = $ref->diff($bitis);
    if ($fark->days >= 1) {
        return $fark->days . ' gün ' . $fark->h . ' saat kaldı';
    }
    if ($fark->h >= 1) {
        return $fark->h . ' saat ' . $fark->i . ' dk kaldı';
    }
    return max(1, $fark->i) . ' dakika kaldı';
}
