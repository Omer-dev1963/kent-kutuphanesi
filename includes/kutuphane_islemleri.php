<?php
declare(strict_types=1);

/**
 * Kent Kütüphanesi — Veritabanı İş Mantığı (Tamamı Prepared Statement / PDO).
 */

/**
 * 3 gün içinde teslim alınmayan aktif ayırtmaları otomatik olarak serbest bırakır.
 * Her sayfa yüklenişinde çağrılır (müşteri dosyası temel zorluğu).
 */
function suresi_dolan_ayirtmalari_temizle(PDO $pdo, ?string $simdi = null): int
{
    $zaman = $simdi ?? date('Y-m-d H:i:s');
    $stmt = $pdo->prepare(
        "UPDATE ayirtmalar
         SET durum = 'suresi_doldu'
         WHERE durum = 'aktif' AND son_teslim_tarihi < :simdi"
    );
    $stmt->execute([':simdi' => $zaman]);
    return $stmt->rowCount();
}

function kategorileri_getir(PDO $pdo): array
{
    return $pdo->query('SELECT id, ad FROM kategoriler ORDER BY ad ASC')->fetchAll();
}

function yazarlari_getir(PDO $pdo): array
{
    return $pdo->query('SELECT id, ad_soyad, ulke FROM yazarlar ORDER BY ad_soyad ASC')->fetchAll();
}

function istatistikleri_getir(PDO $pdo): array
{
    $toplamKitap = (int) $pdo->query('SELECT COUNT(*) FROM kitaplar')->fetchColumn();
    $toplamKopya = (int) $pdo->query('SELECT COALESCE(SUM(toplam_kopya), 0) FROM kitaplar')->fetchColumn();
    $aktifAyirtma = (int) $pdo->query("SELECT COUNT(*) FROM ayirtmalar WHERE durum = 'aktif'")->fetchColumn();
    $serbestKalan = (int) $pdo->query("SELECT COUNT(*) FROM ayirtmalar WHERE durum = 'suresi_doldu'")->fetchColumn();
    $toplamUye = (int) $pdo->query('SELECT COUNT(*) FROM uyeler')->fetchColumn();

    return [
        'toplam_kitap' => $toplamKitap,
        'toplam_kopya' => $toplamKopya,
        'rafta_kopya' => max(0, $toplamKopya - $aktifAyirtma),
        'aktif_ayirtma' => $aktifAyirtma,
        'serbest_kalan' => $serbestKalan,
        'toplam_uye' => $toplamUye,
    ];
}

/**
 * Kitap adı, yazar, konu (kategori) ve ISBN'e göre arama, filtreleme, sıralama ve sayfalama.
 */
function kitaplari_ara(
    PDO $pdo,
    array $filtreler = [],
    int $sayfa = 1,
    int $sayfaBasi = 6
): array {
    $q = trim((string) ($filtreler['q'] ?? ''));
    $kategoriId = (int) ($filtreler['kategori_id'] ?? 0);
    $sadeceRafta = !empty($filtreler['sadece_rafta']);
    $sirala = (string) ($filtreler['sirala'] ?? 'baslik_asc');

    $kosullar = [];
    $parametreler = [];

    if ($q !== '') {
        $kosullar[] = '(k.baslik LIKE :q1 OR y.ad_soyad LIKE :q2 OR c.ad LIKE :q3 OR k.isbn LIKE :q4)';
        $aranan = '%' . $q . '%';
        $parametreler[':q1'] = $aranan;
        $parametreler[':q2'] = $aranan;
        $parametreler[':q3'] = $aranan;
        $parametreler[':q4'] = $aranan;
    }

    if ($kategoriId > 0) {
        $kosullar[] = 'k.kategori_id = :kat_id';
        $parametreler[':kat_id'] = $kategoriId;
    }

    $whereSql = $kosullar !== [] ? 'WHERE ' . implode(' AND ', $kosullar) : '';
    $havingSql = $sadeceRafta ? 'HAVING (k.toplam_kopya - COUNT(a.id)) > 0' : '';

    $siralamaHaritasi = [
        'baslik_asc' => 'k.baslik ASC',
        'yazar_asc' => 'y.ad_soyad ASC, k.baslik ASC',
        'yil_desc' => 'k.yayin_yili DESC, k.baslik ASC',
        'musait_desc' => 'rafta_kopya DESC, k.baslik ASC',
    ];
    $orderSql = $siralamaHaritasi[$sirala] ?? $siralamaHaritasi['baslik_asc'];

    $temelSorgu = "
        SELECT
            k.id,
            k.baslik,
            k.isbn,
            k.yayin_yili,
            k.toplam_kopya,
            k.raf_kodu,
            k.ozet,
            k.yazar_id,
            k.kategori_id,
            y.ad_soyad AS yazar_adi,
            c.ad AS kategori_adi,
            COUNT(a.id) AS aktif_ayirtma,
            CASE
                WHEN k.toplam_kopya - COUNT(a.id) > 0 THEN k.toplam_kopya - COUNT(a.id)
                ELSE 0
            END AS rafta_kopya,
            MIN(a.son_teslim_tarihi) AS en_yakin_serbest_tarih
        FROM kitaplar k
        INNER JOIN yazarlar y ON y.id = k.yazar_id
        INNER JOIN kategoriler c ON c.id = k.kategori_id
        LEFT JOIN ayirtmalar a ON a.kitap_id = k.id AND a.durum = 'aktif'
        {$whereSql}
        GROUP BY k.id, k.baslik, k.isbn, k.yayin_yili, k.toplam_kopya, k.raf_kodu, k.ozet, k.yazar_id, k.kategori_id, y.ad_soyad, c.ad
        {$havingSql}
    ";

    $sayimStmt = $pdo->prepare("SELECT COUNT(*) FROM ({$temelSorgu}) AS t");
    $sayimStmt->execute($parametreler);
    $toplamKayit = (int) $sayimStmt->fetchColumn();

    $sayfaBasi = max(1, min(30, $sayfaBasi));
    $toplamSayfa = max(1, (int) ceil($toplamKayit / $sayfaBasi));
    $sayfa = max(1, min($sayfa, $toplamSayfa));
    $offset = ($sayfa - 1) * $sayfaBasi;

    $listeStmt = $pdo->prepare("{$temelSorgu} ORDER BY {$orderSql} LIMIT :limit OFFSET :offset");
    foreach ($parametreler as $anahtar => $deger) {
        $listeStmt->bindValue($anahtar, $deger);
    }
    $listeStmt->bindValue(':limit', $sayfaBasi, PDO::PARAM_INT);
    $listeStmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $listeStmt->execute();

    return [
        'kitaplar' => $listeStmt->fetchAll(),
        'toplam_kayit' => $toplamKayit,
        'sayfa' => $sayfa,
        'toplam_sayfa' => $toplamSayfa,
        'sayfa_basi' => $sayfaBasi,
    ];
}

function kitap_detay_getir(PDO $pdo, int $kitapId): ?array
{
    $stmt = $pdo->prepare("
        SELECT
            k.*,
            y.ad_soyad AS yazar_adi,
            y.biyografi AS yazar_biyografi,
            c.ad AS kategori_adi,
            COUNT(a.id) AS aktif_ayirtma,
            CASE
                WHEN k.toplam_kopya - COUNT(a.id) > 0 THEN k.toplam_kopya - COUNT(a.id)
                ELSE 0
            END AS rafta_kopya,
            MIN(a.son_teslim_tarihi) AS en_yakin_serbest_tarih
        FROM kitaplar k
        INNER JOIN yazarlar y ON y.id = k.yazar_id
        INNER JOIN kategoriler c ON c.id = k.kategori_id
        LEFT JOIN ayirtmalar a ON a.kitap_id = k.id AND a.durum = 'aktif'
        WHERE k.id = :id
        GROUP BY k.id, y.ad_soyad, y.biyografi, c.ad
    ");
    $stmt->execute([':id' => $kitapId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/**
 * Üye için kitap ayırtma (işlem/transaction güvenli, 3 gün son teslim süresi).
 */
function kitap_ayirt(
    PDO $pdo,
    int $kitapId,
    int $uyeId,
    int $gunSuresi = 3,
    string $notlar = '',
    ?DateTimeImmutable $simdi = null
): array {
    $ref = $simdi ?? new DateTimeImmutable('now');
    $simdiStr = $ref->format('Y-m-d H:i:s');
    $bitisStr = $ref->modify('+' . max(1, $gunSuresi) . ' days')->format('Y-m-d H:i:s');
    $temizNot = mb_substr(trim($notlar), 0, 240);

    $pdo->beginTransaction();
    try {
        suresi_dolan_ayirtmalari_temizle($pdo, $simdiStr);

        $kitapStmt = $pdo->prepare('SELECT id, baslik, toplam_kopya FROM kitaplar WHERE id = :id');
        $kitapStmt->execute([':id' => $kitapId]);
        $kitap = $kitapStmt->fetch();
        if (!$kitap) {
            $pdo->rollBack();
            return ['basarili' => false, 'mesaj' => 'Seçilen kitap bulunamadı.'];
        }

        $ayniUyeStmt = $pdo->prepare(
            "SELECT COUNT(*) FROM ayirtmalar
             WHERE kitap_id = :kitap_id AND uye_id = :uye_id AND durum = 'aktif'"
        );
        $ayniUyeStmt->execute([':kitap_id' => $kitapId, ':uye_id' => $uyeId]);
        if ((int) $ayniUyeStmt->fetchColumn() > 0) {
            $pdo->rollBack();
            return ['basarili' => false, 'mesaj' => 'Bu kitap için zaten aktif bir ayırtmanız var.'];
        }

        $aktifUyeToplam = $pdo->prepare(
            "SELECT COUNT(*) FROM ayirtmalar WHERE uye_id = :uye_id AND durum = 'aktif'"
        );
        $aktifUyeToplam->execute([':uye_id' => $uyeId]);
        if ((int) $aktifUyeToplam->fetchColumn() >= 3) {
            $pdo->rollBack();
            return ['basarili' => false, 'mesaj' => 'Aynı anda en fazla 3 kitap ayırtabilirsiniz.'];
        }

        $aktifSayisiStmt = $pdo->prepare(
            "SELECT COUNT(*) FROM ayirtmalar WHERE kitap_id = :kitap_id AND durum = 'aktif'"
        );
        $aktifSayisiStmt->execute([':kitap_id' => $kitapId]);
        $aktifSayisi = (int) $aktifSayisiStmt->fetchColumn();

        if ($aktifSayisi >= (int) $kitap['toplam_kopya']) {
            $pdo->rollBack();
            return [
                'basarili' => false,
                'mesaj' => 'Bu kitabın tüm kopyaları şu an ayırtılmış durumda. Süresi dolan ayırtmalar otomatik serbest kalacaktır.',
            ];
        }

        $ekleStmt = $pdo->prepare(
            "INSERT INTO ayirtmalar (kitap_id, uye_id, ayirtma_tarihi, son_teslim_tarihi, durum, notlar)
             VALUES (:kitap_id, :uye_id, :bas, :bit, 'aktif', :notlar)"
        );
        $ekleStmt->execute([
            ':kitap_id' => $kitapId,
            ':uye_id' => $uyeId,
            ':bas' => $simdiStr,
            ':bit' => $bitisStr,
            ':notlar' => $temizNot !== '' ? $temizNot : null,
        ]);

        $pdo->commit();
        return [
            'basarili' => true,
            'mesaj' => '"' . $kitap['baslik'] . '" kitabını başarıyla ayırttınız. ' . $gunSuresi . ' gün içinde teslim alınmazsa otomatik serbest kalacaktır.',
            'son_teslim_tarihi' => $bitisStr,
        ];
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['basarili' => false, 'mesaj' => 'Ayırtma işlemi sırasında bir hata oluştu.'];
    }
}

function uye_ayirtmalarini_getir(PDO $pdo, int $uyeId): array
{
    $stmt = $pdo->prepare("
        SELECT a.*, k.baslik, k.raf_kodu, y.ad_soyad AS yazar_adi
        FROM ayirtmalar a
        INNER JOIN kitaplar k ON k.id = a.kitap_id
        INNER JOIN yazarlar y ON y.id = k.yazar_id
        WHERE a.uye_id = :uye_id
        ORDER BY CASE WHEN a.durum = 'aktif' THEN 0 ELSE 1 END, a.ayirtma_tarihi DESC
    ");
    $stmt->execute([':uye_id' => $uyeId]);
    return $stmt->fetchAll();
}

function tum_ayirtmalari_getir(PDO $pdo): array
{
    return $pdo->query("
        SELECT a.*, k.baslik, k.raf_kodu, u.ad_soyad AS uye_adi, u.eposta AS uye_eposta
        FROM ayirtmalar a
        INNER JOIN kitaplar k ON k.id = a.kitap_id
        INNER JOIN uyeler u ON u.id = a.uye_id
        ORDER BY CASE WHEN a.durum = 'aktif' THEN 0 ELSE 1 END, a.son_teslim_tarihi ASC
    ")->fetchAll();
}

function ayirtma_iptal_et(PDO $pdo, int $ayirtmaId, int $uyeId, bool $gorevliMi): array
{
    $stmt = $pdo->prepare('SELECT id, uye_id, durum FROM ayirtmalar WHERE id = :id');
    $stmt->execute([':id' => $ayirtmaId]);
    $kayit = $stmt->fetch();

    if (!$kayit) {
        return ['basarili' => false, 'mesaj' => 'Ayırtma kaydı bulunamadı.'];
    }
    if (!$gorevliMi && (int) $kayit['uye_id'] !== $uyeId) {
        return ['basarili' => false, 'mesaj' => 'Bu ayırtmayı iptal etme yetkiniz yok.'];
    }
    if ($kayit['durum'] !== 'aktif') {
        return ['basarili' => false, 'mesaj' => 'Yalnızca aktif ayırtmalar iptal edilebilir.'];
    }

    $guncelle = $pdo->prepare("UPDATE ayirtmalar SET durum = 'iptal' WHERE id = :id");
    $guncelle->execute([':id' => $ayirtmaId]);
    return ['basarili' => true, 'mesaj' => 'Ayırtma iptal edildi; kitap tekrar rafa serbest bırakıldı.'];
}

function ayirtma_teslim_et(PDO $pdo, int $ayirtmaId): array
{
    $stmt = $pdo->prepare(
        "UPDATE ayirtmalar SET durum = 'teslim_alindi' WHERE id = :id AND durum = 'aktif'"
    );
    $stmt->execute([':id' => $ayirtmaId]);
    if ($stmt->rowCount() === 0) {
        return ['basarili' => false, 'mesaj' => 'Aktif ayırtma kaydı bulunamadı.'];
    }
    return ['basarili' => true, 'mesaj' => 'Kitap üyeye teslim edildi olarak işaretlendi.'];
}

function uye_kayit(PDO $pdo, string $adSoyad, string $eposta, string $sifre): array
{
    $adSoyad = trim($adSoyad);
    $eposta = mb_strtolower(trim($eposta));

    if (mb_strlen($adSoyad) < 3 || mb_strlen($adSoyad) > 100) {
        return ['basarili' => false, 'mesaj' => 'Ad soyad 3 ile 100 karakter arasında olmalıdır.'];
    }
    if (!filter_var($eposta, FILTER_VALIDATE_EMAIL)) {
        return ['basarili' => false, 'mesaj' => 'Geçerli bir e-posta adresi girin.'];
    }
    if (strlen($sifre) < 6) {
        return ['basarili' => false, 'mesaj' => 'Parola en az 6 karakter olmalıdır.'];
    }

    $kontrol = $pdo->prepare('SELECT COUNT(*) FROM uyeler WHERE eposta = :eposta');
    $kontrol->execute([':eposta' => $eposta]);
    if ((int) $kontrol->fetchColumn() > 0) {
        return ['basarili' => false, 'mesaj' => 'Bu e-posta adresi zaten kayıtlı.'];
    }

    $hash = password_hash($sifre, PASSWORD_BCRYPT);
    $ekle = $pdo->prepare(
        "INSERT INTO uyeler (ad_soyad, eposta, sifre_hash, rol) VALUES (:ad, :eposta, :hash, 'uye')"
    );
    $ekle->execute([':ad' => $adSoyad, ':eposta' => $eposta, ':hash' => $hash]);

    return [
        'basarili' => true,
        'mesaj' => 'Üyeliğiniz oluşturuldu; şimdi giriş yapabilirsiniz.',
        'id' => (int) $pdo->lastInsertId(),
    ];
}

function uye_giris(PDO $pdo, string $eposta, string $sifre): array
{
    $eposta = mb_strtolower(trim($eposta));
    $stmt = $pdo->prepare('SELECT id, ad_soyad, eposta, sifre_hash, rol FROM uyeler WHERE eposta = :eposta');
    $stmt->execute([':eposta' => $eposta]);
    $uye = $stmt->fetch();

    if (!$uye || !password_verify($sifre, (string) $uye['sifre_hash'])) {
        return ['basarili' => false, 'mesaj' => 'E-posta veya parola hatalı.'];
    }

    return [
        'basarili' => true,
        'uye' => [
            'id' => (int) $uye['id'],
            'ad_soyad' => (string) $uye['ad_soyad'],
            'eposta' => (string) $uye['eposta'],
            'rol' => (string) $uye['rol'],
        ],
    ];
}

/**
 * Görevli CRUD: Kitap ekle, güncelle, sil.
 */
function kitap_kaydet(PDO $pdo, array $veri, ?int $duzenleId = null): array
{
    $baslik = trim((string) ($veri['baslik'] ?? ''));
    $yazarId = (int) ($veri['yazar_id'] ?? 0);
    $kategoriId = (int) ($veri['kategori_id'] ?? 0);
    $isbn = trim((string) ($veri['isbn'] ?? ''));
    $yayinYili = (int) ($veri['yayin_yili'] ?? 0);
    $toplamKopya = (int) ($veri['toplam_kopya'] ?? 1);
    $rafKodu = trim((string) ($veri['raf_kodu'] ?? 'A-01'));
    $ozet = trim((string) ($veri['ozet'] ?? ''));

    if ($baslik === '' || $yazarId <= 0 || $kategoriId <= 0 || $isbn === '') {
        return ['basarili' => false, 'mesaj' => 'Kitap adı, yazar, konu ve ISBN alanları zorunludur.'];
    }
    if ($yayinYili < 1450 || $yayinYili > (int) date('Y') + 1) {
        return ['basarili' => false, 'mesaj' => 'Geçerli bir yayın yılı girin.'];
    }
    if ($toplamKopya < 1 || $toplamKopya > 50) {
        return ['basarili' => false, 'mesaj' => 'Toplam kopya sayısı 1 ile 50 arasında olmalıdır.'];
    }

    try {
        if ($duzenleId !== null && $duzenleId > 0) {
            $stmt = $pdo->prepare(
                'UPDATE kitaplar
                 SET baslik = :baslik, yazar_id = :yazar_id, kategori_id = :kategori_id,
                     isbn = :isbn, yayin_yili = :yil, toplam_kopya = :kopya,
                     raf_kodu = :raf, ozet = :ozet
                 WHERE id = :id'
            );
            $stmt->execute([
                ':baslik' => $baslik,
                ':yazar_id' => $yazarId,
                ':kategori_id' => $kategoriId,
                ':isbn' => $isbn,
                ':yil' => $yayinYili,
                ':kopya' => $toplamKopya,
                ':raf' => $rafKodu !== '' ? $rafKodu : 'A-01',
                ':ozet' => $ozet,
                ':id' => $duzenleId,
            ]);
            return ['basarili' => true, 'mesaj' => 'Kitap bilgileri güncellendi.'];
        }

        $stmt = $pdo->prepare(
            'INSERT INTO kitaplar (baslik, yazar_id, kategori_id, isbn, yayin_yili, toplam_kopya, raf_kodu, ozet)
             VALUES (:baslik, :yazar_id, :kategori_id, :isbn, :yil, :kopya, :raf, :ozet)'
        );
        $stmt->execute([
            ':baslik' => $baslik,
            ':yazar_id' => $yazarId,
            ':kategori_id' => $kategoriId,
            ':isbn' => $isbn,
            ':yil' => $yayinYili,
            ':kopya' => $toplamKopya,
            ':raf' => $rafKodu !== '' ? $rafKodu : 'A-01',
            ':ozet' => $ozet,
        ]);
        return ['basarili' => true, 'mesaj' => 'Yeni kitap kataloğa eklendi.', 'id' => (int) $pdo->lastInsertId()];
    } catch (PDOException $ex) {
        return ['basarili' => false, 'mesaj' => 'Kayıt başarısız (ISBN başka bir kitapta kullanılıyor olabilir).'];
    }
}

function kitap_sil(PDO $pdo, int $kitapId): array
{
    $aktifStmt = $pdo->prepare("SELECT COUNT(*) FROM ayirtmalar WHERE kitap_id = :id AND durum = 'aktif'");
    $aktifStmt->execute([':id' => $kitapId]);
    if ((int) $aktifStmt->fetchColumn() > 0) {
        return ['basarili' => false, 'mesaj' => 'Aktif ayırtması bulunan kitap silinemez; önce ayırtmayı kapatın.'];
    }

    $stmt = $pdo->prepare('DELETE FROM kitaplar WHERE id = :id');
    $stmt->execute([':id' => $kitapId]);
    if ($stmt->rowCount() === 0) {
        return ['basarili' => false, 'mesaj' => 'Silinecek kitap bulunamadı.'];
    }
    return ['basarili' => true, 'mesaj' => 'Kitap katalogdan silindi.'];
}
