<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/baglanti.php';
require_once __DIR__ . '/includes/guvenlik.php';
require_once __DIR__ . '/includes/kutuphane_islemleri.php';

oturum_ve_basliklari_baslat();
$ayarlar = ayarları_yukle();
$pdo = pdo_baglan($ayarlar);
if (($ayarlar['driver'] ?? 'mysql') === 'sqlite') {
    sqlite_sema_hazirla($pdo);
}
$serbestBirakilanSayi = suresi_dolan_ayirtmalari_temizle($pdo);

if (aktif_uye() !== null) {
    yonlendir('index.php');
}

$hata = null;
$eposta = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $eposta = trim((string) ($_POST['eposta'] ?? ''));
    $sifre = (string) ($_POST['sifre'] ?? '');

    if (!csrf_dogrula($_POST['csrf_token'] ?? null)) {
        $hata = 'Güvenlik doğrulaması (CSRF) başarısız oldu. Sayfayı yenileyip tekrar deneyin.';
    } else {
        $sonuc = uye_giris($pdo, $eposta, $sifre);
        if ($sonuc['basarili']) {
            session_regenerate_id(true);
            $_SESSION['uye'] = $sonuc['uye'];
            mesaj_ekle('basari', 'Hoş geldiniz, ' . $sonuc['uye']['ad_soyad'] . '!');
            yonlendir($sonuc['uye']['rol'] === 'gorevli' ? 'yonetim.php' : 'index.php');
        } else {
            $hata = $sonuc['mesaj'];
        }
    }
}

$sayfaBasligi = 'Üye Girişi';
$aktifSayfa = 'giris';
require __DIR__ . '/includes/ust.php';
?>

<div class="row justify-content-center">
  <div class="col-md-6 col-lg-5">
    <div class="card border-0 shadow-sm p-4">
      <h1 class="h4 fw-bold mb-1">Kent Kütüphanesi Giriş</h1>
      <p class="text-muted small mb-3">Kitap ayırtmak ve ayırtmalarınızı takip etmek için giriş yapın.</p>

      <?php if ($hata !== null): ?>
        <div class="alert alert-danger" role="alert"><?= e($hata) ?></div>
      <?php endif; ?>

      <form method="post" action="giris.php" novalidate>
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token_al()) ?>">
        <div class="mb-3">
          <label for="eposta" class="form-label fw-semibold">E-posta</label>
          <input type="email" id="eposta" name="eposta" class="form-control" required value="<?= e($eposta) ?>">
        </div>
        <div class="mb-3">
          <label for="sifre" class="form-label fw-semibold">Parola</label>
          <input type="password" id="sifre" name="sifre" class="form-control" required>
        </div>
        <button type="submit" class="btn btn-kent w-100 fw-semibold">Giriş Yap</button>
      </form>

      <hr>
      <p class="small text-muted mb-2">
        Hesabınız yok mu? <a href="kayit.php" class="fw-semibold">Hemen üye olun</a>.
      </p>
      <div class="bg-light rounded p-2 small text-secondary">
        <strong>Demo Hesaplar:</strong><br>
        Üye: <code>ayse@ornek.com</code> / <code>Uye2026!</code><br>
        Görevli: <code>nevin@kentkutuphanesi.org</code> / <code>Kent2026!</code>
      </div>
    </div>
  </div>
</div>

<?php require __DIR__ . '/includes/alt.php'; ?>
