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

// Hocanın notu: Süresi dolan ayırtmalar her sayfa açılışında otomatik temizlenir.
$serbestBirakilanSayi = suresi_dolan_ayirtmalari_temizle($pdo);

// Hızlı ayırtma POST işlemi
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['islem'] ?? '') === 'ayirt') {
    if (!csrf_dogrula($_POST['csrf_token'] ?? null)) {
        mesaj_ekle('hata', 'Güvenlik doğrulaması (CSRF) başarısız oldu. Lütfen tekrar deneyin.');
        yonlendir('index.php');
    }
    $uye = aktif_uye();
    if ($uye === null) {
        mesaj_ekle('uyari', 'Kitap ayırtmak için önce üye girişi yapmalısınız.');
        yonlendir('giris.php');
    }
    $kitapId = (int) ($_POST['kitap_id'] ?? 0);
    $notlar = (string) ($_POST['notlar'] ?? '');
    $sonuc = kitap_ayirt($pdo, $kitapId, (int) $uye['id'], (int) ($ayarlar['ayirtma_gun_suresi'] ?? 3), $notlar);
    mesaj_ekle($sonuc['basarili'] ? 'basari' : 'hata', $sonuc['mesaj']);
    yonlendir('index.php');
}

$filtreler = [
    'q' => trim((string) ($_GET['q'] ?? '')),
    'kategori_id' => (int) ($_GET['kategori_id'] ?? 0),
    'sadece_rafta' => !empty($_GET['sadece_rafta']),
    'sirala' => (string) ($_GET['sirala'] ?? 'baslik_asc'),
];
$sayfa = max(1, (int) ($_GET['sayfa'] ?? 1));
$sayfaBasi = (int) ($ayarlar['sayfa_basi_kitap'] ?? 6);

$kategoriler = kategorileri_getir($pdo);
$istatistik = istatistikleri_getir($pdo);
$sonuclar = kitaplari_ara($pdo, $filtreler, $sayfa, $sayfaBasi);

$sayfaBasligi = 'Kitap Kataloğu';
$aktifSayfa = 'katalog';
require __DIR__ . '/includes/ust.php';

function sayfa_linki(int $hedefSayfa, array $filtreler): string
{
    $params = [
        'q' => $filtreler['q'],
        'kategori_id' => $filtreler['kategori_id'] ?: null,
        'sadece_rafta' => $filtreler['sadece_rafta'] ? '1' : null,
        'sirala' => $filtreler['sirala'] !== 'baslik_asc' ? $filtreler['sirala'] : null,
        'sayfa' => $hedefSayfa,
    ];
    return 'index.php?' . http_build_query(array_filter($params, static fn ($v) => $v !== null && $v !== ''));
}
?>

<section class="hero-banner p-4 p-md-5 mb-4 shadow-sm">
  <div class="row align-items-center g-3">
    <div class="col-lg-8">
      <span class="badge bg-warning text-dark mb-2">Şehir Kütüphanesi Çevrimiçi Kataloğu</span>
      <h1 class="h2 fw-bold mb-2">Evden Kitap Arayın, Tek Tıkla Ayırtın</h1>
      <p class="mb-0 opacity-75">
        Kitap adı, yazar veya konuya göre arama yapın; raftaki kitapları 3 gün süreyle adınıza ayırtın.
        3 gün içinde teslim alınmayan kitaplar otomatik olarak yeniden rafa döner.
      </p>
    </div>
    <div class="col-lg-4 text-lg-end">
      <?php if (aktif_uye() === null): ?>
        <a href="giris.php" class="btn btn-warning fw-semibold text-dark px-4">Giriş Yap ve Ayırt</a>
      <?php else: ?>
        <a href="ayirtmalarim.php" class="btn btn-light fw-semibold px-4">Ayırtmalarıma Git</a>
      <?php endif; ?>
    </div>
  </div>
</section>

<section class="row g-3 mb-4" aria-label="Kütüphane özet bilgileri">
  <div class="col-6 col-md-3">
    <div class="stat-card p-3 h-100">
      <div class="small text-muted">Katalogdaki Kitap</div>
      <div class="fs-4 fw-bold"><?= (int) $istatistik['toplam_kitap'] ?></div>
      <div class="small text-muted"><?= (int) $istatistik['toplam_kopya'] ?> toplam kopya</div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="stat-card p-3 h-100">
      <div class="small text-muted">Şu An Rafta</div>
      <div class="fs-4 fw-bold text-success"><?= (int) $istatistik['rafta_kopya'] ?></div>
      <div class="small text-muted">Ayırtılmaya hazır</div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="stat-card p-3 h-100">
      <div class="small text-muted">Aktif Ayırtma</div>
      <div class="fs-4 fw-bold text-warning-emphasis"><?= (int) $istatistik['aktif_ayirtma'] ?></div>
      <div class="small text-muted">3 gün bekleme süresi</div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="stat-card p-3 h-100">
      <div class="small text-muted">Süresi Dolup Serbest Kalan</div>
      <div class="fs-4 fw-bold text-primary"><?= (int) $istatistik['serbest_kalan'] ?></div>
      <div class="small text-muted">Otomatik iade edildi</div>
    </div>
  </div>
</section>

<section class="card border-0 shadow-sm mb-4">
  <div class="card-body">
    <form method="get" action="index.php" class="row g-3 align-items-end">
      <div class="col-12 col-md-4">
        <label for="q" class="form-label fw-semibold">Kitap Adı, Yazar veya Konu Ara</label>
        <input
          type="search"
          id="q"
          name="q"
          class="form-control"
          placeholder="Örn: Tanpınar, Oğuz Atay, Tarih..."
          value="<?= e($filtreler['q']) ?>"
        >
      </div>
      <div class="col-6 col-md-3">
        <label for="kategori_id" class="form-label fw-semibold">Konu / Kategori</label>
        <select id="kategori_id" name="kategori_id" class="form-select">
          <option value="0">Tüm Konular</option>
          <?php foreach ($kategoriler as $kat): ?>
            <option value="<?= (int) $kat['id'] ?>" <?= $filtreler['kategori_id'] === (int) $kat['id'] ? 'selected' : '' ?>>
              <?= e($kat['ad']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-6 col-md-2">
        <label for="sirala" class="form-label fw-semibold">Sıralama</label>
        <select id="sirala" name="sirala" class="form-select">
          <option value="baslik_asc" <?= $filtreler['sirala'] === 'baslik_asc' ? 'selected' : '' ?>>Kitap Adı (A-Z)</option>
          <option value="yazar_asc" <?= $filtreler['sirala'] === 'yazar_asc' ? 'selected' : '' ?>>Yazar (A-Z)</option>
          <option value="yil_desc" <?= $filtreler['sirala'] === 'yil_desc' ? 'selected' : '' ?>>Yayın Yılı (Yeni)</option>
          <option value="musait_desc" <?= $filtreler['sirala'] === 'musait_desc' ? 'selected' : '' ?>>Önce Raftakiler</option>
        </select>
      </div>
      <div class="col-12 col-md-3 d-flex flex-column gap-2">
        <div class="form-check">
          <input class="form-check-input" type="checkbox" value="1" id="sadece_rafta" name="sadece_rafta" <?= $filtreler['sadece_rafta'] ? 'checked' : '' ?>>
          <label class="form-check-label small" for="sadece_rafta">Yalnızca rafta olanlar</label>
        </div>
        <div class="d-flex gap-2">
          <button type="submit" class="btn btn-kent flex-grow-1">Ara / Filtrele</button>
          <a href="index.php" class="btn btn-outline-secondary">Temizle</a>
        </div>
      </div>
    </form>
  </div>
</section>

<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
  <h2 class="h5 fw-bold mb-0">
    Katalog Sonuçları (<?= (int) $sonuclar['toplam_kayit'] ?> kitap)
  </h2>
  <span class="small text-muted">Sayfa <?= (int) $sonuclar['sayfa'] ?> / <?= (int) $sonuclar['toplam_sayfa'] ?></span>
</div>

<?php if ($sonuclar['kitaplar'] === []): ?>
  <div class="alert alert-warning">
    Arama ölçütlerinize uygun kitap bulunamadı. <a href="index.php" class="alert-link">Tüm kataloğu göster</a>.
  </div>
<?php else: ?>
  <div class="row g-3 mb-4">
    <?php foreach ($sonuclar['kitaplar'] as $kitap): ?>
      <?php $rafta = (int) $kitap['rafta_kopya']; ?>
      <div class="col-12 col-md-6 col-lg-4">
        <article class="book-card p-3 h-100 d-flex flex-column justify-content-between">
          <div>
            <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
              <span class="badge text-bg-light border text-dark"><?= e($kitap['kategori_adi']) ?></span>
              <span class="raf-badge">Raf: <?= e($kitap['raf_kodu']) ?></span>
            </div>

            <h3 class="h5 fw-bold mb-1">
              <a href="kitap.php?id=<?= (int) $kitap['id'] ?>" class="text-decoration-none text-dark">
                <?= e($kitap['baslik']) ?>
              </a>
            </h3>
            <p class="text-muted small mb-2">
              <strong><?= e($kitap['yazar_adi']) ?></strong> · <?= (int) $kitap['yayin_yili'] ?>
            </p>
            <p class="small text-secondary mb-3">
              <?= e(mb_strimwidth((string) ($kitap['ozet'] ?? ''), 0, 125, '...')) ?>
            </p>
          </div>

          <div class="border-top pt-3">
            <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-1">
              <span class="small text-muted">
                <?= (int) $kitap['toplam_kopya'] ?> kopya ·
                <?php if ($rafta > 0): ?>
                  <strong class="text-success"><?= $rafta ?> rafta</strong>
                <?php else: ?>
                  <strong class="text-danger">0 rafta</strong>
                <?php endif; ?>
              </span>

              <?php if ($rafta > 0): ?>
                <span class="badge text-bg-success">Ayırtılabilir</span>
              <?php else: ?>
                <span class="badge text-bg-warning text-dark">Ayırtıldı</span>
              <?php endif; ?>
            </div>

            <?php if ($rafta === 0 && !empty($kitap['en_yakin_serbest_tarih'])): ?>
              <div class="small text-muted mb-2">
                Tahmini serbest kalma: <strong><?= e(kalan_sure_metni((string) $kitap['en_yakin_serbest_tarih'])) ?></strong>
              </div>
            <?php endif; ?>

            <div class="d-flex gap-2">
              <a href="kitap.php?id=<?= (int) $kitap['id'] ?>" class="btn btn-outline-secondary btn-sm flex-grow-1">Detay</a>
              <?php if ($rafta > 0): ?>
                <?php if (aktif_uye() !== null): ?>
                  <form method="post" action="index.php" class="flex-grow-1">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token_al()) ?>">
                    <input type="hidden" name="islem" value="ayirt">
                    <input type="hidden" name="kitap_id" value="<?= (int) $kitap['id'] ?>">
                    <button type="submit" class="btn btn-kent btn-sm w-100">Ayırt (3 Gün)</button>
                  </form>
                <?php else: ?>
                  <a href="giris.php" class="btn btn-kent btn-sm flex-grow-1">Giriş Yap &amp; Ayırt</a>
                <?php endif; ?>
              <?php else: ?>
                <button type="button" class="btn btn-secondary btn-sm flex-grow-1" disabled>Tüm Kopyalar Ayırtıldı</button>
              <?php endif; ?>
            </div>
          </div>
        </article>
      </div>
    <?php endforeach; ?>
  </div>

  <?php if ($sonuclar['toplam_sayfa'] > 1): ?>
    <nav aria-label="Katalog sayfalama">
      <ul class="pagination justify-content-center">
        <li class="page-item <?= $sonuclar['sayfa'] <= 1 ? 'disabled' : '' ?>">
          <a class="page-link" href="<?= e(sayfa_linki(max(1, $sonuclar['sayfa'] - 1), $filtreler)) ?>">Önceki</a>
        </li>
        <?php for ($p = 1; $p <= $sonuclar['toplam_sayfa']; $p++): ?>
          <li class="page-item <?= $p === $sonuclar['sayfa'] ? 'active' : '' ?>">
            <a class="page-link" href="<?= e(sayfa_linki($p, $filtreler)) ?>"><?= $p ?></a>
          </li>
        <?php endfor; ?>
        <li class="page-item <?= $sonuclar['sayfa'] >= $sonuclar['toplam_sayfa'] ? 'disabled' : '' ?>">
          <a class="page-link" href="<?= e(sayfa_linki(min($sonuclar['toplam_sayfa'], $sonuclar['sayfa'] + 1), $filtreler)) ?>">Sonraki</a>
        </li>
      </ul>
    </nav>
  <?php endif; ?>
<?php endif; ?>

<?php require __DIR__ . '/includes/alt.php'; ?>
