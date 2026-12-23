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

$kitapId = (int) ($_GET['id'] ?? $_POST['kitap_id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['islem'] ?? '') === 'ayirt') {
    if (!csrf_dogrula($_POST['csrf_token'] ?? null)) {
        mesaj_ekle('hata', 'Güvenlik doğrulaması (CSRF) başarısız oldu.');
        yonlendir('kitap.php?id=' . $kitapId);
    }
    $uye = aktif_uye();
    if ($uye === null) {
        mesaj_ekle('uyari', 'Kitap ayırtmak için giriş yapmalısınız.');
        yonlendir('giris.php');
    }
    $notlar = (string) ($_POST['notlar'] ?? '');
    $sonuc = kitap_ayirt($pdo, $kitapId, (int) $uye['id'], (int) ($ayarlar['ayirtma_gun_suresi'] ?? 3), $notlar);
    mesaj_ekle($sonuc['basarili'] ? 'basari' : 'hata', $sonuc['mesaj']);
    yonlendir('kitap.php?id=' . $kitapId);
}

$kitap = kitap_detay_getir($pdo, $kitapId);
if ($kitap === null) {
    http_response_code(404);
    mesaj_ekle('hata', 'Aradığınız kitap katalogda bulunamadı.');
    yonlendir('index.php');
}

$rafta = (int) $kitap['rafta_kopya'];
$sayfaBasligi = (string) $kitap['baslik'];
$aktifSayfa = 'katalog';
require __DIR__ . '/includes/ust.php';
?>

<nav aria-label="Gezinme yolu" class="mb-3">
  <ol class="breadcrumb">
    <li class="breadcrumb-item"><a href="index.php">Kitap Kataloğu</a></li>
    <li class="breadcrumb-item active" aria-current="page"><?= e($kitap['baslik']) ?></li>
  </ol>
</nav>

<div class="row g-4">
  <div class="col-lg-8">
    <div class="card border-0 shadow-sm p-4">
      <div class="d-flex flex-wrap gap-2 mb-2">
        <span class="badge text-bg-light border text-dark"><?= e($kitap['kategori_adi']) ?></span>
        <span class="raf-badge">Raf: <?= e($kitap['raf_kodu']) ?></span>
        <span class="raf-badge">ISBN: <?= e($kitap['isbn']) ?></span>
      </div>

      <h1 class="h3 fw-bold mb-1"><?= e($kitap['baslik']) ?></h1>
      <p class="text-muted mb-3">
        <strong><?= e($kitap['yazar_adi']) ?></strong> · Yayın Yılı: <?= (int) $kitap['yayin_yili'] ?>
      </p>

      <h2 class="h6 fw-bold text-uppercase text-muted">Kitap Özeti</h2>
      <p><?= e((string) ($kitap['ozet'] ?? 'Özet bilgisi henüz eklenmemiş.')) ?></p>

      <?php if (!empty($kitap['yazar_biyografi'])): ?>
        <div class="bg-light rounded p-3 mt-2">
          <h2 class="h6 fw-bold mb-1">Yazar Hakkında</h2>
          <p class="small text-secondary mb-0"><?= e((string) $kitap['yazar_biyografi']) ?></p>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <div class="col-lg-4">
    <div class="card border-0 shadow-sm p-4">
      <h2 class="h5 fw-bold mb-3">Raftaki Durum ve Ayırtma</h2>
      <ul class="list-group list-group-flush mb-3">
        <li class="list-group-item d-flex justify-content-between px-0">
          <span>Toplam Kopya</span>
          <strong><?= (int) $kitap['toplam_kopya'] ?></strong>
        </li>
        <li class="list-group-item d-flex justify-content-between px-0">
          <span>Aktif Ayırtma</span>
          <strong><?= (int) $kitap['aktif_ayirtma'] ?></strong>
        </li>
        <li class="list-group-item d-flex justify-content-between px-0">
          <span>Rafta Müsait</span>
          <strong class="<?= $rafta > 0 ? 'text-success' : 'text-danger' ?>"><?= $rafta ?> kopya</strong>
        </li>
      </ul>

      <?php if ($rafta > 0): ?>
        <?php if (aktif_uye() !== null): ?>
          <form method="post" action="kitap.php?id=<?= (int) $kitap['id'] ?>">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token_al()) ?>">
            <input type="hidden" name="islem" value="ayirt">
            <input type="hidden" name="kitap_id" value="<?= (int) $kitap['id'] ?>">
            <div class="mb-3">
              <label for="notlar" class="form-label small fw-semibold">Danışmaya Not (isteğe bağlı)</label>
              <input type="text" id="notlar" name="notlar" class="form-control form-control-sm" maxlength="200" placeholder="Örn: Yarın 14.00'te alacağım">
            </div>
            <button type="submit" class="btn btn-kent w-100 fw-semibold">Kitabı 3 Günlüğüne Ayırt</button>
          </form>
        <?php else: ?>
          <a href="giris.php" class="btn btn-kent w-100 fw-semibold">Ayırtmak İçin Giriş Yapın</a>
        <?php endif; ?>
      <?php else: ?>
        <div class="alert alert-warning small mb-0">
          Bu kitabın tüm kopyaları şu an ayırtılmış durumda.
          <?php if (!empty($kitap['en_yakin_serbest_tarih'])): ?>
            <br>En yakın olası serbest kalma: <strong><?= e(kalan_sure_metni((string) $kitap['en_yakin_serbest_tarih'])) ?></strong>.
          <?php endif; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>
</div>

<?php require __DIR__ . '/includes/alt.php'; ?>
