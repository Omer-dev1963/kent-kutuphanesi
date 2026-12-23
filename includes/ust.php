<?php
declare(strict_types=1);

/**
 * Ortak üst şablon: oturum, Bootstrap 5 menü ve flash mesajlar.
 * Beklenen değişkenler: $sayfaBasligi, $aktifSayfa, $serbestBirakilanSayi
 */
$aktifUye = aktif_uye();
$mesajlar = mesajlari_al();
$sayfaBasligi = $sayfaBasligi ?? 'Kent Kütüphanesi';
$aktifSayfa = $aktifSayfa ?? 'katalog';
$serbestBirakilanSayi = $serbestBirakilanSayi ?? 0;
?>
<!doctype html>
<html lang="tr">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($sayfaBasligi) ?> · Kent Kütüphanesi</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link href="assets/stil.css" rel="stylesheet">
</head>
<body>
<nav class="navbar navbar-expand-lg navbar-dark navbar-kent sticky-top shadow-sm">
  <div class="container">
    <a class="navbar-brand fw-bold d-flex align-items-center gap-2" href="index.php">
      <span aria-hidden="true">📚</span>
      <span>Kent Kütüphanesi</span>
    </a>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#anaMenu" aria-controls="anaMenu" aria-expanded="false" aria-label="Menüyü aç">
      <span class="navbar-toggler-icon"></span>
    </button>
    <div class="collapse navbar-collapse" id="anaMenu">
      <ul class="navbar-nav me-auto mb-2 mb-lg-0">
        <li class="nav-item">
          <a class="nav-link <?= $aktifSayfa === 'katalog' ? 'active fw-semibold' : '' ?>" href="index.php">Kitap Kataloğu</a>
        </li>
        <?php if ($aktifUye !== null): ?>
          <li class="nav-item">
            <a class="nav-link <?= $aktifSayfa === 'ayirtmalarim' ? 'active fw-semibold' : '' ?>" href="ayirtmalarim.php">Ayırtmalarım</a>
          </li>
        <?php endif; ?>
        <?php if (gorevli_mi()): ?>
          <li class="nav-item">
            <a class="nav-link <?= $aktifSayfa === 'yonetim' ? 'active fw-semibold' : '' ?>" href="yonetim.php">Görevli Paneli</a>
          </li>
        <?php endif; ?>
      </ul>
      <div class="d-flex align-items-center gap-2 flex-wrap">
        <?php if ($aktifUye !== null): ?>
          <span class="badge text-bg-light text-dark py-2 px-3">
            <?= e($aktifUye['ad_soyad']) ?>
            <?= $aktifUye['rol'] === 'gorevli' ? ' · Görevli' : ' · Üye' ?>
          </span>
          <form method="post" action="cikis.php" class="d-inline">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token_al()) ?>">
            <button type="submit" class="btn btn-outline-light btn-sm">Çıkış Yap</button>
          </form>
        <?php else: ?>
          <a href="giris.php" class="btn btn-outline-light btn-sm">Üye Girişi</a>
          <a href="kayit.php" class="btn btn-warning btn-sm fw-semibold text-dark">Üye Ol</a>
        <?php endif; ?>
      </div>
    </div>
  </div>
</nav>

<main class="container py-4">
  <?php if ($serbestBirakilanSayi > 0): ?>
    <div class="alert alert-info d-flex align-items-center gap-2" role="status">
      <strong>Otomatik 3 Gün Kuralı:</strong>
      <span>3 gün içinde teslim alınmayan <strong><?= (int) $serbestBirakilanSayi ?></strong> ayırtma otomatik olarak kapatıldı ve kitaplar tekrar rafa serbest bırakıldı.</span>
    </div>
  <?php endif; ?>

  <?php foreach ($mesajlar as $m): ?>
    <?php
      $sinif = match ($m['tip'] ?? 'info') {
          'basari' => 'alert-success',
          'hata' => 'alert-danger',
          'uyari' => 'alert-warning',
          default => 'alert-info',
      };
    ?>
    <div class="alert <?= $sinif ?> alert-dismissible fade show" role="alert">
      <?= e((string) ($m['metin'] ?? '')) ?>
      <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Kapat"></button>
    </div>
  <?php endforeach; ?>
