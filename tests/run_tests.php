<?php
declare(strict_types=1);

/**
 * Kent Kütüphanesi — Otomatik PHP + PDO Entegrasyon ve Güvenlik (QA) Test Paketi
 * Çalıştırma: php tests/run_tests.php
 */

require_once __DIR__ . '/../includes/baglanti.php';
require_once __DIR__ . '/../includes/guvenlik.php';
require_once __DIR__ . '/../includes/kutuphane_islemleri.php';

$passed = 0;
$failed = 0;

function test(string $ad, callable $fn): void
{
    global $passed, $failed;
    try {
        $fn();
        echo "  [OK]   {$ad}\n";
        $passed++;
    } catch (Throwable $ex) {
        echo "  [FAIL] {$ad} -> {$ex->getMessage()}\n";
        $failed++;
    }
}

function assertTrue(bool $cond, string $msg): void
{
    if (!$cond) {
        throw new RuntimeException($msg);
    }
}

function assertEquals(mixed $expected, mixed $actual, string $msg): void
{
    if ($expected !== $actual) {
        throw new RuntimeException($msg . ' (beklenen=' . var_export($expected, true) . ', gelen=' . var_export($actual, true) . ')');
    }
}

$pdo = pdo_baglan(['driver' => 'sqlite', 'sqlite_path' => ':memory:']);
sqlite_sema_hazirla($pdo);

echo "Kent Kutuphanesi QA & Guvenlik Test Paketi\n";
echo "==========================================\n";

test('1. 3 gun suresi dolan ayirtmalar sayfa acilisinda otomatik serbest kalir', function () use ($pdo): void {
    $temizlenen = suresi_dolan_ayirtmalari_temizle($pdo);
    assertEquals(1, $temizlenen, 'Suresi dolmus 1 ornek ayirtma temizlenmeliydi');

    $huzur = kitap_detay_getir($pdo, 3);
    assertEquals(2, (int) $huzur['rafta_kopya'], 'Huzur kitabi tekrar 2 kopya rafta olmali');
});

test('2. Musteri dosyasindaki 2 birebir ornek katalogda dogru stokla yer alir', function () use ($pdo): void {
    $saatleri = kitap_detay_getir($pdo, 1);
    assertEquals('Saatleri Ayarlama Enstitüsü', $saatleri['baslik'], 'Kitap 1 basligi');
    assertEquals(2, (int) $saatleri['toplam_kopya'], 'Saatleri toplam 2 kopya');
    assertEquals(1, (int) $saatleri['rafta_kopya'], 'Saatleri 1 kopya rafta');

    $bilim = kitap_detay_getir($pdo, 2);
    assertEquals('Bir Bilim Adamının Romanı', $bilim['baslik'], 'Kitap 2 basligi');
    assertEquals(1, (int) $bilim['toplam_kopya'], 'Bilim Adami 1 kopya');
    assertEquals(0, (int) $bilim['rafta_kopya'], 'Bilim Adami 0 rafta (ayirtildi)');
});

test('3. Kitap adi, yazar ve konuya gore arama + sayfalama calisir', function () use ($pdo): void {
    $yazarArama = kitaplari_ara($pdo, ['q' => 'Tanpınar'], 1, 6);
    assertEquals(3, $yazarArama['toplam_kayit'], 'Tanpinar 3 kitap donmeli');

    $konuArama = kitaplari_ara($pdo, ['q' => 'Tarih'], 1, 6);
    assertTrue($konuArama['toplam_kayit'] >= 2, 'Tarih konusunda en az 2 kitap');

    $sayfa2 = kitaplari_ara($pdo, [], 2, 6);
    assertEquals(2, $sayfa2['sayfa'], '2. sayfa aktif');
    assertEquals(6, count($sayfa2['kitaplar']), '2. sayfada 6 kitap');
});

test('4. SQL Injection saldirilarina karsi prepared statements korumali', function () use ($pdo): void {
    $sqli = kitaplari_ara($pdo, ['q' => "' OR '1'='1; DROP TABLE kitaplar; --"], 1, 6);
    assertEquals(0, $sqli['toplam_kayit'], 'SQLi 0 sonuc donmeli');
    $toplam = (int) $pdo->query('SELECT COUNT(*) FROM kitaplar')->fetchColumn();
    assertEquals(12, $toplam, 'kitaplar tablosu zarar gormemeli');
});

test('5. Stok 0 iken ayirtma engellenir, musait kitap ayirtilir ve 4 gun sonra otomatik serbest kalir', function () use ($pdo): void {
    $doluSonuc = kitap_ayirt($pdo, 2, 2);
    assertTrue(!$doluSonuc['basarili'], 'Rafta 0 olan kitap ayirtilamamali');

    $baslangic = new DateTimeImmutable('2026-12-23 12:00:00');
    $ayirtSonuc = kitap_ayirt($pdo, 4, 2, 3, 'Yarin alacagim', $baslangic);
    assertTrue($ayirtSonuc['basarili'], 'Tutunamayanlar ayirtilabilmeli');

    // Ayni uye ayni kitabi tekrar ayirtamamali
    $tekrar = kitap_ayirt($pdo, 4, 2, 3, '', $baslangic);
    assertTrue(!$tekrar['basarili'], 'Ayni uye ayni kitabi iki kez ayirtamamali');

    // 4 gun sonra otomatik serbest kalma
    $dortGunSonra = $baslangic->modify('+4 days')->format('Y-m-d H:i:s');
    $serbest = suresi_dolan_ayirtmalari_temizle($pdo, $dortGunSonra);
    assertTrue($serbest >= 1, '4 gun sonra aktif ayirtma suresi_doldu olmali');
});

test('6. IDOR korumasi: bir uye baska uyenin ayirtmasini iptal edemez', function () use ($pdo): void {
    // Yeni aktif ayirtma olustur (uye 3 -> kitap 5)
    $r = kitap_ayirt($pdo, 5, 3, 3);
    assertTrue($r['basarili'], 'Uye 3 kitap 5 ayirtmali');
    $id = (int) $pdo->lastInsertId();

    $yetkisiz = ayirtma_iptal_et($pdo, $id, 2, false);
    assertTrue(!$yetkisiz['basarili'], 'Uye 2, Uye 3 ayirtmasini iptal edememeli');

    $sahibi = ayirtma_iptal_et($pdo, $id, 3, false);
    assertTrue($sahibi['basarili'], 'Uye 3 kendi ayirtmasini iptal edebilmeli');
});

test('7. Uye kayit, bcrypt giris ve XSS/CSRF guvenligi', function () use ($pdo): void {
    $kayit = uye_kayit($pdo, 'Zeynep <script>alert(1)</script>', 'zeynep@ornek.com', 'Guclu123');
    assertTrue($kayit['basarili'], 'Yeni uye kaydi basarili');

    $cift = uye_kayit($pdo, 'Zeynep 2', 'zeynep@ornek.com', 'Guclu123');
    assertTrue(!$cift['basarili'], 'Ayni eposta engellenmeli');

    $giris = uye_giris($pdo, 'zeynep@ornek.com', 'Guclu123');
    assertTrue($giris['basarili'], 'Dogru parola ile giris basarili');

    $yanlis = uye_giris($pdo, 'zeynep@ornek.com', 'YanlisParola');
    assertTrue(!$yanlis['basarili'], 'Yanlis parola reddedilmeli');

    $escaped = e('<script>alert("xss")</script>');
    assertTrue(!str_contains($escaped, '<script>'), 'XSS etiketleri kacirilmali');
});

test('8. Gorevli CRUD: kitap ekle, guncelle ve sil', function () use ($pdo): void {
    $ekle = kitap_kaydet($pdo, [
        'baslik' => 'Bursa Zamanı',
        'yazar_id' => 1,
        'kategori_id' => 4,
        'isbn' => '978-605-000-001-1',
        'yayin_yili' => 2025,
        'toplam_kopya' => 2,
        'raf_kodu' => 'TR-399',
        'ozet' => 'Test kitabı',
    ]);
    assertTrue($ekle['basarili'], 'Kitap eklenmeli');
    $yeniId = (int) $ekle['id'];

    $guncelle = kitap_kaydet($pdo, [
        'baslik' => 'Bursa Zamanı (2. Baskı)',
        'yazar_id' => 1,
        'kategori_id' => 4,
        'isbn' => '978-605-000-001-1',
        'yayin_yili' => 2026,
        'toplam_kopya' => 3,
        'raf_kodu' => 'TR-399',
        'ozet' => 'Güncellendi',
    ], $yeniId);
    assertTrue($guncelle['basarili'], 'Kitap guncellenmeli');

    $sil = kitap_sil($pdo, $yeniId);
    assertTrue($sil['basarili'], 'Aktif ayirtmasi olmayan kitap silinebilmeli');
});

echo "==========================================\n";
echo "Sonuc: {$passed} gecti, {$failed} basarisiz.\n";
exit($failed > 0 ? 1 : 0);
