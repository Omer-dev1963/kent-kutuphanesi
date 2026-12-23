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

$uye = aktif_uye();
if ($uye === null) {
    mesaj_ekle('uyari', 'Ayırtmalarınızı görmek için giriş yapmalısınız.');
    yonlendir('giris.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['islem'] ?? '') === 'iptal') {
    if (!csrf_dogrula($_POST['csrf_token'] ?? null)) {
        mesaj_ekle('hata', 'Güvenlik doğrulaması (CSRF) başarısız oldu.');
        yonlendir('ayirtmalarim.php');
    }
    $ayirtmaId = (int) ($_POST['ayirtma_id'] ?? 0);
    $sonuc = ayirtma_iptal_et($pdo, $ayirtmaId, (int) $uye['id'], gorevli_mi());
    mesaj_ekle($sonuc['basarili'] ? 'basari' : 'hata', $sonuc['mesaj']);
    yonlendir('ayirtmalarim.php');
}

$ayirtmalar = uye_ayirtmalarini_getir($pdo, (int) $uye['id']);

$sayfaBasligi = 'Ayırtmalarım';
$aktifSayfa = 'ayirtmalarim';
require __DIR__ . '/includes/ust.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
  <div>
    <h1 class="h3 fw-bold mb-1">Ayırtmalarım</h1>
    <p class="text-muted small mb-0">
      Ayırttığınız kitapları 3 gün içinde danışma masasından teslim alabilirsiniz; alınmayanlar otomatik serbest kalır.
    </p>
  </div>
  <a href="index.php" class="btn btn-kent btn-sm">Yeni Kitap Ara</a>
</div>

<?php if ($ayirtmalar === []): ?>
  <div class="alert alert-light border">
    Henüz ayırtılmış kitabınız bulunmuyor. <a href="index.php" class="alert-link">Katalogdan kitap arayın</a>.
  </div>
<?php else: ?>
  <div class="table-responsive bg-white rounded shadow-sm border">
    <table class="table table-hover align-middle mb-0">
      <thead class="table-light">
        <tr>
          <th>Kitap</th>
          <th>Raf</th>
          <th>Ayırtma Tarihi</th>
          <th>Son Teslim (3 Gün)</th>
          <th>Durum</th>
          <th class="text-end">İşlem</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($ayirtmalar as $a): ?>
          <?php
            $rozet = match ($a['durum']) {
                'aktif' => ['text-bg-success', 'Aktif'],
                'teslim_alindi' => ['text-bg-primary', 'Teslim Alındı'],
                'suresi_doldu' => ['text-bg-secondary', '3 Gün Doldu (Serbest)'],
                'iptal' => ['text-bg-light border text-dark', 'İptal Edildi'],
                default => ['text-bg-light', $a['durum']],
            };
          ?>
          <tr>
            <td>
              <a href="kitap.php?id=<?= (int) $a['kitap_id'] ?>" class="fw-semibold text-decoration-none text-dark">
                <?= e($a['baslik']) ?>
              </a>
              <div class="small text-muted"><?= e($a['yazar_adi']) ?></div>
            </td>
            <td><span class="raf-badge"><?= e($a['raf_kodu']) ?></span></td>
            <td class="small"><?= e(substr((string) $a['ayirtma_tarihi'], 0, 16)) ?></td>
            <td class="small">
              <?= e(substr((string) $a['son_teslim_tarihi'], 0, 16)) ?>
              <?php if ($a['durum'] === 'aktif'): ?>
                <div class="text-success fw-semibold"><?= e(kalan_sure_metni((string) $a['son_teslim_tarihi'])) ?></div>
              <?php endif; ?>
            </td>
            <td><span class="badge <?= $rozet[0] ?>"><?= e($rozet[1]) ?></span></td>
            <td class="text-end">
              <?php if ($a['durum'] === 'aktif'): ?>
                <form method="post" action="ayirtmalarim.php" class="d-inline">
                  <input type="hidden" name="csrf_token" value="<?= e(csrf_token_al()) ?>">
                  <input type="hidden" name="islem" value="iptal">
                  <input type="hidden" name="ayirtma_id" value="<?= (int) $a['id'] ?>">
                  <button type="submit" class="btn btn-outline-danger btn-sm">İptal Et</button>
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
<?php endif; ?>

<?php require __DIR__ . '/includes/alt.php'; ?>
