<?php
declare(strict_types=1);

date_default_timezone_set('Europe/Istanbul');

/**
 * Uygulama yapılandırmasını yükler.
 * ayarlar.php .gitignore içindedir; yoksa kurulum uyarısı verir.
 */
function ayarları_yukle(): array
{
    $ayarYolu = dirname(__DIR__) . '/ayarlar.php';
    if (!is_file($ayarYolu)) {
        http_response_code(503);
        echo '<!doctype html><html lang="tr"><head><meta charset="utf-8"><title>Kurulum Gerekli</title></head>'
            . '<body style="font-family:sans-serif;max-width:620px;margin:3rem auto;line-height:1.6;">'
            . '<h1>Kent Kütüphanesi — Kurulum Gerekli</h1>'
            . '<p><code>ayarlar.php</code> dosyası güvenlik gereği GitHub deposunda bulunmaz.</p>'
            . '<p>Lütfen <code>ayarlar.ornek.php</code> dosyasını <code>ayarlar.php</code> olarak kopyalayıp '
            . 'MySQL bilgilerinizi girin ve <code>veritabani.sql</code> dosyasını içe aktarın.</p>'
            . '</body></html>';
        exit;
    }

    /** @var array $ayarlar */
    $ayarlar = require $ayarYolu;
    return $ayarlar;
}

/**
 * PDO veritabanı bağlantısını döndürür (MySQL veya yerel test için SQLite).
 */
function pdo_baglan(array $ayarlar): PDO
{
    $driver = $ayarlar['driver'] ?? 'mysql';
    $opsiyonlar = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ];

    if ($driver === 'sqlite') {
        $yol = $ayarlar['sqlite_path'] ?? (dirname(__DIR__) . '/yerel_test.sqlite');
        $pdo = new PDO('sqlite:' . $yol, null, null, $opsiyonlar);
        $pdo->exec('PRAGMA foreign_keys = ON;');
        return $pdo;
    }

    $host = $ayarlar['host'] ?? 'localhost';
    $port = $ayarlar['port'] ?? '3306';
    $dbname = $ayarlar['dbname'] ?? 'kent_kutuphanesi';
    $charset = $ayarlar['charset'] ?? 'utf8mb4';
    $dsn = "mysql:host={$host};port={$port};dbname={$dbname};charset={$charset}";

    return new PDO(
        $dsn,
        (string) ($ayarlar['username'] ?? ''),
        (string) ($ayarlar['password'] ?? ''),
        $opsiyonlar
    );
}

/**
 * SQLite yerel önizleme / otomatik test ortamında tabloları ve örnek kataloğu kurar.
 */
function sqlite_sema_hazirla(PDO $pdo): void
{
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS uyeler (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            ad_soyad TEXT NOT NULL,
            eposta TEXT NOT NULL UNIQUE,
            sifre_hash TEXT NOT NULL,
            rol TEXT NOT NULL DEFAULT 'uye' CHECK (rol IN ('uye', 'gorevli')),
            olusturma_tarihi TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        );
        CREATE TABLE IF NOT EXISTS yazarlar (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            ad_soyad TEXT NOT NULL,
            ulke TEXT NOT NULL DEFAULT 'Türkiye',
            biyografi TEXT NULL
        );
        CREATE TABLE IF NOT EXISTS kategoriler (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            ad TEXT NOT NULL UNIQUE
        );
        CREATE TABLE IF NOT EXISTS kitaplar (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            baslik TEXT NOT NULL,
            yazar_id INTEGER NOT NULL,
            kategori_id INTEGER NOT NULL,
            isbn TEXT NOT NULL UNIQUE,
            yayin_yili INTEGER NOT NULL,
            toplam_kopya INTEGER NOT NULL DEFAULT 1,
            raf_kodu TEXT NOT NULL DEFAULT 'A-01',
            ozet TEXT NULL,
            eklenme_tarihi TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (yazar_id) REFERENCES yazarlar(id) ON DELETE RESTRICT,
            FOREIGN KEY (kategori_id) REFERENCES kategoriler(id) ON DELETE RESTRICT
        );
        CREATE TABLE IF NOT EXISTS ayirtmalar (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            kitap_id INTEGER NOT NULL,
            uye_id INTEGER NOT NULL,
            ayirtma_tarihi TEXT NOT NULL,
            son_teslim_tarihi TEXT NOT NULL,
            durum TEXT NOT NULL DEFAULT 'aktif' CHECK (durum IN ('aktif', 'teslim_alindi', 'iptal', 'suresi_doldu')),
            notlar TEXT NULL,
            FOREIGN KEY (kitap_id) REFERENCES kitaplar(id) ON DELETE CASCADE,
            FOREIGN KEY (uye_id) REFERENCES uyeler(id) ON DELETE CASCADE
        );
    ");

    $mevcut = (int) $pdo->query('SELECT COUNT(*) FROM kitaplar')->fetchColumn();
    if ($mevcut > 0) {
        return;
    }

    $pdo->exec("
        INSERT INTO uyeler (id, ad_soyad, eposta, sifre_hash, rol) VALUES
        (1, 'Nevin Yılmaz (Kütüphane Müdürü)', 'nevin@kentkutuphanesi.org', '\$2y\$10\$tVr2oPzRhGjle/1GWQ.YjONT.y4PNuEU5KelrrL1xIPAhRwom0dpC', 'gorevli'),
        (2, 'Ayşe Demir', 'ayse@ornek.com', '\$2y\$10\$by9BWIASCLq7NJu432nRUuVmnaLHzO7q9e4zAHz4jM3Cl/a2Lnyvu', 'uye'),
        (3, 'Mehmet Kaya', 'mehmet@ornek.com', '\$2y\$10\$by9BWIASCLq7NJu432nRUuVmnaLHzO7q9e4zAHz4jM3Cl/a2Lnyvu', 'uye');

        INSERT INTO kategoriler (id, ad) VALUES
        (1, 'Türk Edebiyatı'),
        (2, 'Biyografi & Bilim'),
        (3, 'Dünya Klasikleri'),
        (4, 'Tarih & Şehir'),
        (5, 'Teknoloji & Düşünce');

        INSERT INTO yazarlar (id, ad_soyad, ulke, biyografi) VALUES
        (1, 'Ahmet Hamdi Tanpınar', 'Türkiye', 'Modern Türk edebiyatının öncü romancı, şair ve deneme yazarı.'),
        (2, 'Oğuz Atay', 'Türkiye', 'Modernist Türk romanının kurucu isimlerinden yazar ve akademisyen.'),
        (3, 'Sabahattin Ali', 'Türkiye', 'Toplumsal gerçekçi öykü ve romanlarıyla tanınan Türk yazar.'),
        (4, 'Halil İnalcık', 'Türkiye', 'Osmanlı tarihi araştırmalarıyla dünyaca tanınan tarihçi.'),
        (5, 'Fyodor Dostoyevski', 'Rusya', 'Psikolojik romanın ustası 19. yüzyıl Rus yazarı.'),
        (6, 'Carl Sagan', 'ABD', 'Gökbilimci ve popüler bilim yazarı.'),
        (7, 'Yaşar Kemal', 'Türkiye', 'Çukurova destanlarıyla dünya edebiyatına damga vuran yazar.'),
        (8, 'Stefan Zweig', 'Avusturya', 'Biyografi ve uzun öyküleriyle tanınan Avusturyalı yazar.');

        INSERT INTO kitaplar (id, baslik, yazar_id, kategori_id, isbn, yayin_yili, toplam_kopya, raf_kodu, ozet) VALUES
        (1, 'Saatleri Ayarlama Enstitüsü', 1, 1, '978-975-995-576-2', 1961, 2, 'ED-101', 'Doğu ile Batı arasında kalmış bir toplumun ironik ve derinlikli panoraması. (Müşteri dosyası örneği: 2 kopya, 1 rafta)'),
        (2, 'Bir Bilim Adamının Romanı', 2, 2, '978-975-470-011-4', 1975, 1, 'BL-204', 'Prof. Dr. Mustafa İnan''ın yaşam öyküsünü anlatan unutulmaz biyografik roman. (Müşteri dosyası örneği: 1 kopya, ayırtıldı)'),
        (3, 'Huzur', 1, 1, '978-975-995-577-9', 1949, 2, 'ED-102', 'İstanbul, musiki ve aşk ekseninde Cumhuriyet dönemi aydınlarının iç dünyası.'),
        (4, 'Tutunamayanlar', 2, 1, '978-975-470-011-0', 1972, 2, 'ED-108', 'Türk edebiyatının en özgün modernist başyapıtlarından biri.'),
        (5, 'Kürk Mantolu Madonna', 3, 1, '978-975-363-802-9', 1943, 3, 'ED-115', 'Raif Efendi ile Maria Puder''in Berlin''de kesişen unutulmaz hikâyesi.'),
        (6, 'İçimizdeki Şeytan', 3, 1, '978-975-363-803-6', 1940, 2, 'ED-116', 'İradenin, aşkın ve toplumsal baskıların sorgulandığı klasik roman.'),
        (7, 'Devlet-i Aliyye: Osmanlı İmparatorluğu Üzerine Araştırmalar I', 4, 4, '978-994-488-645-1', 2009, 2, 'TR-301', 'Kuruluş döneminden klasik çağa Osmanlı Devleti''nin siyasi ve sosyal yapısı.'),
        (8, 'Suç ve Ceza', 5, 3, '978-975-458-902-3', 1866, 3, 'DK-401', 'Raskolnikov''un vicdan, adalet ve suç kavramlarıyla yüzleşmesi.'),
        (9, 'Kozmos', 6, 5, '978-975-210-783-0', 1980, 2, 'TK-501', 'Evrenin 15 milyar yıllık tarihini herkesin anlayacağı dille anlatan bilim klasiği.'),
        (10, 'İnce Memed 1', 7, 1, '978-975-080-714-5', 1955, 2, 'ED-120', 'Toroslar''da zulme karşı direnişin evrensel destanı.'),
        (11, 'Satranç', 8, 3, '978-605-360-611-6', 1942, 3, 'DK-409', 'Bir gemi yolculuğunda zihin, tutku ve direnç üzerine yoğun bir novella.'),
        (12, 'Beş Şehir', 1, 4, '978-975-995-578-6', 1946, 2, 'TR-308', 'Ankara, Erzurum, Konya, Bursa ve İstanbul''un kültür ve mimari hafızası.');
    ");

    $simdi = new DateTimeImmutable('now');
    $stmt = $pdo->prepare(
        'INSERT INTO ayirtmalar (id, kitap_id, uye_id, ayirtma_tarihi, son_teslim_tarihi, durum, notlar)
         VALUES (:id, :kitap_id, :uye_id, :bas, :bit, :durum, :notlar)'
    );

    $kayitlar = [
        [
            ':id' => 1,
            ':kitap_id' => 1,
            ':uye_id' => 2,
            ':bas' => $simdi->format('Y-m-d H:i:s'),
            ':bit' => $simdi->modify('+3 days')->format('Y-m-d H:i:s'),
            ':durum' => 'aktif',
            ':notlar' => 'Danışma masasından teslim alınacak',
        ],
        [
            ':id' => 2,
            ':kitap_id' => 2,
            ':uye_id' => 3,
            ':bas' => $simdi->modify('-1 day')->format('Y-m-d H:i:s'),
            ':bit' => $simdi->modify('+2 days')->format('Y-m-d H:i:s'),
            ':durum' => 'aktif',
            ':notlar' => 'Örnek ayırtma kaydı',
        ],
        [
            ':id' => 3,
            ':kitap_id' => 3,
            ':uye_id' => 2,
            ':bas' => $simdi->modify('-5 days')->format('Y-m-d H:i:s'),
            ':bit' => $simdi->modify('-2 days')->format('Y-m-d H:i:s'),
            ':durum' => 'aktif',
            ':notlar' => '3 günlük süresi dolmuş test kaydı (otomatik serbest kalır)',
        ],
    ];

    foreach ($kayitlar as $row) {
        $stmt->execute($row);
    }
}
