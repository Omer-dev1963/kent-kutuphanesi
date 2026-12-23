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

if (!gorevli_mi()) {
    http_response_code(403);
    mesaj_ekle('hata', 'Bu sayfaya yalnızca kütüphane görevlileri erişebilir.');
    yonlendir('giris.php');
}

$uye = aktif_uye();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_dogrula($_POST['csrf_token'] ?? null)) {
        mesaj_ekle('hata', 'Güvenlik doğrulaması (CSRF) başarısız oldu.');
        yonlendir('yonetim.php');
    }

    $islem = (string) ($_POST['islem'] ?? '');
    if ($islem === 'kitap_kaydet') {
        $duzenleId = (int) ($_POST['duzenle_id'] ?? 0);
        $sonuc = kitap_kaydet($pdo, $_POST, $duzenleId > 0 ? $duzenleId : null);
        mesaj_ekle($sonuc['basarili'] ? 'basari' : 'hata', $sonuc['mesaj']);
        yonlendir('yonetim.php');
    }

    if ($islem === 'kitap_sil') {
        $sonuc = kitap_sil($pdo, (int) ($_POST['kitap_id'] ?? 0));
        mesaj_ekle($sonuc['basarili'] ? 'basari' : 'hata', $sonuc['mesaj']);
        yonlendir('yonetim.php');
    }

    if ($islem === 'ayirtma_teslim') {
        $sonuc = ayirtma_teslim_et($pdo, (int) ($_POST['ayirtma_id'] ?? 0));
        mesaj_ekle($sonuc['basarili'] ? 'basari' : 'hata', $sonuc['mesaj']);
        yonlendir('yonetim.php');
    }

    if ($islem === 'ayirtma_iptal') {
        $sonuc = ayirtma_iptal_et($pdo, (int) ($_POST['ayirtma_id'] ?? 0), (int) $uye['id'], true);
        mesaj_ekle($sonuc['basarili'] ? 'basari' : 'hata', $sonuc['mesaj']);
        yonlendir('yonetim.php');
    }
}

$duzenlenecekId = (int) ($_GET['duzenle'] ?? 0);
$duzenlenenKitap = $duzenlenecekId > 0 ? kitap_detay_getir($pdo, $duzenlenecekId) : null;

$yazarlar = yazarlari_getir($pdo);
$kategoriler = kategorileri_getir($pdo);
$tumKitaplar = kitaplari_ara($pdo, [], 1, 50)['kitaplar'];
$ayirtmalar = tum_ayirtmalari_getir($pdo);

$sayfaBasligi = 'Görevli Paneli';
$aktifSayfa = 'yonetim';
require __DIR__ . '/includes/ust.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
  <div>
    <h1 class="h3 fw-bold mb-1">Kütüphane Görevli Paneli</h1>
    <p class="text-muted small mb-0">
      Kitap ekleme/düzenleme/silme (CRUD) ve 3 günlük ayırtma takibi.
    </p>
  </div>
  <a href="index.php" class="btn btn-outline-secondary btn-sm">Kataloğu Gör</a>
</div>

<div class="row g-4 mb-4">
  <div class="col-lg-5">
    <div class="card border-0 shadow-sm p-4">
      <h2 class="h5 fw-bold mb-3">
        <?= $duzenlenenKitap ? 'Kitabı Düzenle (#' . (int) $duzenlenenKitap['id'] . ')' : 'Yeni Kitap Ekle' ?>
      </h2>
      <form method="post" action="yonetim.php">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token_al()) ?>">
        <input type="hidden" name="islem" value="kitap_kaydet">
        <input type="hidden" name="duzenle_id" value="<?= $duzenlenenKitap ? (int) $duzenlenenKitap['id'] : 0 ?>">

        <div class="mb-2">
          <label for="baslik" class="form-label small fw-semibold">Kitap Adı</label>
          <input type="text" id="baslik" name="baslik" class="form-control form-control-sm" required value="<?= e((string) ($duzenlenenKitap['baslik'] ?? '')) ?>">
        </div>

        <div class="row g-2 mb-2">
          <div class="col-6">
            <label for="yazar_id" class="form-label small fw-semibold">Yazar</label>
            <select id="yazar_id" name="yazar_id" class="form-select form-select-sm" required>
              <?php foreach ($yazarlar as $y): ?>
                <option value="<?= (int) $y['id'] ?>" <?= (int) ($duzenlenenKitap['yazar_id'] ?? 0) === (int) $y['id'] ? 'selected' : '' ?>>
                  <?= e($y['ad_soyad']) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-6">
            <label for="kategori_id" class="form-label small fw-semibold">Konu</label>
            <select id="kategori_id" name="kategori_id" class="form-select form-select-sm" required>
              <?php foreach ($kategoriler as $k): ?>
                <option value="<?= (int) $k['id'] ?>" <?= (int) ($duzenlenenKitap['kategori_id'] ?? 0) === (int) $k['id'] ? 'selected' : '' ?>>
                  <?= e($k['ad']) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>

        <div class="row g-2 mb-2">
          <div class="col-7">
            <label for="isbn" class="form-label small fw-semibold">ISBN</label>
            <input type="text" id="isbn" name="isbn" class="form-control form-control-sm" required value="<?= e((string) ($duzenlenenKitap['isbn'] ?? '')) ?>" placeholder="978-975-...">
          </div>
          <div class="col-5">
            <label for="raf_kodu" class="form-label small fw-semibold">Raf Kodu</label>
            <input type="text" id="raf_kodu" name="raf_kodu" class="form-control form-control-sm" required value="<?= e((string) ($duzenlenenKitap['raf_kodu'] ?? 'ED-105')) ?>">
          </div>
        </div>

        <div class="row g-2 mb-2">
          <div class="col-6">
            <label for="yayin_yili" class="form-label small fw-semibold">Yayın Yılı</label>
            <input type="number" id="yayin_yili" name="yayin_yili" class="form-control form-control-sm" required min="1450" max="<?= (int) date('Y') + 1 ?>" value="<?= (int) ($duzenlenenKitap['yayin_yili'] ?? 2024) ?>">
          </div>
          <div class="col-6">
            <label for="toplam_kopya" class="form-label small fw-semibold">Toplam Kopya</label>
            <input type="number" id="toplam_kopya" name="toplam_kopya" class="form-control form-control-sm" required min="1" max="50" value="<?= (int) ($duzenlenenKitap['toplam_kopya'] ?? 1) ?>">
          </div>
        </div>

        <div class="mb-3">
          <label for="ozet" class="form-label small fw-semibold">Özet</label>
          <textarea id="ozet" name="ozet" rows="2" class="form-control form-control-sm"><?= e((string) ($duzenlenenKitap['ozet'] ?? '')) ?></textarea>
        </div>

        <div class="d-flex gap-2">
          <button type="submit" class="btn btn-kent btn-sm flex-grow-1">
            <?= $duzenlenenKitap ? 'Değişiklikleri Kaydet' : 'Kataloğa Ekle' ?>
          </button>
          <?php if ($duzenlenenKitap): ?>
            <a href="yonetim.php" class="btn btn-outline-secondary btn-sm">İptal</a>
          <?php endif; ?>
        </div>
      </form>
    </div>
  </div>

  <div class="col-lg-7">
    <div class="card border-0 shadow-sm p-4 h-100">
      <h2 class="h5 fw-bold mb-3">Tüm Ayırtmalar (<?= count($ayirtmalar) ?>)</h2>
      <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0">
          <thead class="table-light">
            <tr>
              <th>Üye</th>
              <th>Kitap</th>
              <th>Son Teslim</th>
              <th>Durum</th>
              <th class="text-end">İşlem</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($ayirtmalar as $a): ?>
              <tr>
                <td class="small">
                  <strong><?= e($a['uye_adi']) ?></strong>
                </td>
                <td class="small"><?= e($a['baslik']) ?></td>
                <td class="small"><?= e(substr((string) $a['son_teslim_tarihi'], 0, 16)) ?></td>
                <td>
                  <?php
                    $durumRozeti = match ($a['durum']) {
                        'aktif' => ['text-bg-success', 'Aktif'],
                        'teslim_alindi' => ['text-bg-primary', 'Teslim Alındı'],
                        'suresi_doldu' => ['text-bg-secondary', '3 Gün Doldu (Serbest)'],
                        'iptal' => ['text-bg-light border text-dark', 'İptal Edildi'],
                        default => ['text-bg-light text-dark', (string) $a['durum']],
                    };
                  ?>
                  <span class="badge <?= $durumRozeti[0] ?>">
                    <?= e($durumRozeti[1]) ?>
                  </span>
                </td>
                <td class="text-end text-nowrap">
                  <?php if ($a['durum'] === 'aktif'): ?>
                    <form method="post" action="yonetim.php" class="d-inline">
                      <input type="hidden" name="csrf_token" value="<?= e(csrf_token_al()) ?>">
                      <input type="hidden" name="islem" value="ayirtma_teslim">
                      <input type="hidden" name="ayirtma_id" value="<?= (int) $a['id'] ?>">
                      <button type="submit" class="btn btn-success btn-sm">Teslim</button>
                    </form>
                    <form method="post" action="yonetim.php" class="d-inline">
                      <input type="hidden" name="csrf_token" value="<?= e(csrf_token_al()) ?>">
                      <input type="hidden" name="islem" value="ayirtma_iptal">
                      <input type="hidden" name="ayirtma_id" value="<?= (int) $a['id'] ?>">
                      <button type="submit" class="btn btn-outline-danger btn-sm">İptal</button>
                    </form>
                  <?php else: ?>
                    <span class="text-muted small">—</span>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<div class="card border-0 shadow-sm p-4">
  <h2 class="h5 fw-bold mb-3">Katalog Yönetimi (<?= count($tumKitaplar) ?> kitap)</h2>
  <div class="table-responsive">
    <table class="table table-sm table-hover align-middle mb-0">
      <thead class="table-light">
        <tr>
          <th>Kitap</th>
          <th>Yazar</th>
          <th>Konu</th>
          <th>Kopya / Rafta</th>
          <th>Raf</th>
          <th class="text-end">İşlem</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($tumKitaplar as $k): ?>
          <tr>
            <td class="fw-semibold"><?= e($k['baslik']) ?></td>
            <td class="small"><?= e($k['yazar_adi']) ?></td>
            <td class="small"><?= e($k['kategori_adi']) ?></td>
            <td class="small"><?= (int) $k['toplam_kopya'] ?> / <strong><?= (int) $k['rafta_kopya'] ?></strong></td>
            <td><span class="raf-badge"><?= e($k['raf_kodu']) ?></span></td>
            <td class="text-end text-nowrap">
              <a href="yonetim.php?duzenle=<?= (int) $k['id'] ?>" class="btn btn-outline-primary btn-sm">Düzenle</a>
              <form method="post" action="yonetim.php" class="d-inline">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token_al()) ?>">
                <input type="hidden" name="islem" value="kitap_sil">
                <input type="hidden" name="kitap_id" value="<?= (int) $k['id'] ?>">
                <button type="submit" class="btn btn-outline-danger btn-sm">Sil</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<?php require __DIR__ . '/includes/alt.php'; ?>
