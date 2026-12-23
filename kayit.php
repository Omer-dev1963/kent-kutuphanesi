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
$adSoyad = '';
$eposta = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $adSoyad = trim((string) ($_POST['ad_soyad'] ?? ''));
    $eposta = trim((string) ($_POST['eposta'] ?? ''));
    $sifre = (string) ($_POST['sifre'] ?? '');
    $sifreTekrar = (string) ($_POST['sifre_tekrar'] ?? '');

    if (!csrf_dogrula($_POST['csrf_token'] ?? null)) {
        $hata = 'Güvenlik doğrulaması (CSRF) başarısız oldu.';
    } elseif ($sifre !== $sifreTekrar) {
        $hata = 'Parola alanları birbiriyle eşleşmiyor.';
    } else {
        $sonuc = uye_kayit($pdo, $adSoyad, $eposta, $sifre);
        if ($sonuc['basarili']) {
            mesaj_ekle('basari', $sonuc['mesaj']);
            yonlendir('giris.php');
        } else {
            $hata = $sonuc['mesaj'];
        }
    }
}

$sayfaBasligi = 'Üye Ol';
$aktifSayfa = 'kayit';
require __DIR__ . '/includes/ust.php';
?>

<div class="row justify-content-center">
  <div class="col-md-6 col-lg-5">
    <div class="card border-0 shadow-sm p-4">
      <h1 class="h4 fw-bold mb-1">Yeni Kütüphane Üyeliği</h1>
      <p class="text-muted small mb-3">Ücretsiz üye olarak evden kitap ayırtabilirsiniz.</p>

      <?php if ($hata !== null): ?>
        <div class="alert alert-danger" role="alert"><?= e($hata) ?></div>
      <?php endif; ?>

      <form method="post" action="kayit.php" novalidate>
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token_al()) ?>">
        <div class="mb-3">
          <label for="ad_soyad" class="form-label fw-semibold">Ad Soyad</label>
          <input type="text" id="ad_soyad" name="ad_soyad" class="form-control" required minlength="3" maxlength="100" value="<?= e($adSoyad) ?>">
        </div>
        <div class="mb-3">
          <label for="eposta" class="form-label fw-semibold">E-posta</label>
          <input type="email" id="eposta" name="eposta" class="form-control" required value="<?= e($eposta) ?>">
        </div>
        <div class="mb-3">
          <label for="sifre" class="form-label fw-semibold">Parola (en az 6 karakter)</label>
          <input type="password" id="sifre" name="sifre" class="form-control" required minlength="6">
        </div>
        <div class="mb-3">
          <label for="sifre_tekrar" class="form-label fw-semibold">Parola (Tekrar)</label>
          <input type="password" id="sifre_tekrar" name="sifre_tekrar" class="form-control" required minlength="6">
        </div>
        <button type="submit" class="btn btn-kent w-100 fw-semibold">Üye Ol</button>
      </form>

      <hr>
      <p class="small text-muted mb-0">
        Zaten üye misiniz? <a href="giris.php" class="fw-semibold">Giriş yapın</a>.
      </p>
    </div>
  </div>
</div>

<?php require __DIR__ . '/includes/alt.php'; ?>
