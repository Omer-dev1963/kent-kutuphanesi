-- Kent Kütüphanesi — MySQL / MariaDB Veritabanı Şeması ve Örnek Veriler
-- phpMyAdmin -> İçe Aktar (Import) üzerinden doğrudan çalıştırılabilir.

SET NAMES utf8mb4;
SET time_zone = '+03:00';

CREATE TABLE IF NOT EXISTS uyeler (
    id INT AUTO_INCREMENT PRIMARY KEY,
    ad_soyad VARCHAR(120) NOT NULL,
    eposta VARCHAR(160) NOT NULL UNIQUE,
    sifre_hash VARCHAR(255) NOT NULL,
    rol ENUM('uye', 'gorevli') NOT NULL DEFAULT 'uye',
    olusturma_tarihi DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS yazarlar (
    id INT AUTO_INCREMENT PRIMARY KEY,
    ad_soyad VARCHAR(120) NOT NULL,
    ulke VARCHAR(80) NOT NULL DEFAULT 'Türkiye',
    biyografi TEXT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS kategoriler (
    id INT AUTO_INCREMENT PRIMARY KEY,
    ad VARCHAR(80) NOT NULL UNIQUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS kitaplar (
    id INT AUTO_INCREMENT PRIMARY KEY,
    baslik VARCHAR(180) NOT NULL,
    yazar_id INT NOT NULL,
    kategori_id INT NOT NULL,
    isbn VARCHAR(32) NOT NULL UNIQUE,
    yayin_yili SMALLINT NOT NULL,
    toplam_kopya TINYINT UNSIGNED NOT NULL DEFAULT 1,
    raf_kodu VARCHAR(24) NOT NULL DEFAULT 'A-01',
    ozet TEXT NULL,
    eklenme_tarihi DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_kitap_baslik (baslik),
    INDEX idx_kitap_yazar (yazar_id),
    INDEX idx_kitap_kategori (kategori_id),
    CONSTRAINT fk_kitap_yazar FOREIGN KEY (yazar_id) REFERENCES yazarlar(id) ON DELETE RESTRICT,
    CONSTRAINT fk_kitap_kategori FOREIGN KEY (kategori_id) REFERENCES kategoriler(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ayirtmalar (
    id INT AUTO_INCREMENT PRIMARY KEY,
    kitap_id INT NOT NULL,
    uye_id INT NOT NULL,
    ayirtma_tarihi DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    son_teslim_tarihi DATETIME NOT NULL,
    durum ENUM('aktif', 'teslim_alindi', 'iptal', 'suresi_doldu') NOT NULL DEFAULT 'aktif',
    notlar VARCHAR(255) NULL,
    INDEX idx_ayirtma_durum_tarih (durum, son_teslim_tarihi),
    INDEX idx_ayirtma_kitap (kitap_id),
    INDEX idx_ayirtma_uye (uye_id),
    CONSTRAINT fk_ayirtma_kitap FOREIGN KEY (kitap_id) REFERENCES kitaplar(id) ON DELETE CASCADE,
    CONSTRAINT fk_ayirtma_uye FOREIGN KEY (uye_id) REFERENCES uyeler(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Örnek Kullanıcılar (şifreler bcrypt hash'lidir — demo parolalar README.md içindedir)
-- nevin@kentkutuphanesi.org -> Kent2026! (Görevli / Admin)
-- ayse@ornek.com            -> Uye2026!  (Üye)
-- mehmet@ornek.com          -> Uye2026!  (Üye)
INSERT IGNORE INTO uyeler (id, ad_soyad, eposta, sifre_hash, rol) VALUES
(1, 'Nevin Yılmaz (Kütüphane Müdürü)', 'nevin@kentkutuphanesi.org', '$2y$10$tVr2oPzRhGjle/1GWQ.YjONT.y4PNuEU5KelrrL1xIPAhRwom0dpC', 'gorevli'),
(2, 'Ayşe Demir', 'ayse@ornek.com', '$2y$10$by9BWIASCLq7NJu432nRUuVmnaLHzO7q9e4zAHz4jM3Cl/a2Lnyvu', 'uye'),
(3, 'Mehmet Kaya', 'mehmet@ornek.com', '$2y$10$by9BWIASCLq7NJu432nRUuVmnaLHzO7q9e4zAHz4jM3Cl/a2Lnyvu', 'uye');

INSERT IGNORE INTO kategoriler (id, ad) VALUES
(1, 'Türk Edebiyatı'),
(2, 'Biyografi & Bilim'),
(3, 'Dünya Klasikleri'),
(4, 'Tarih & Şehir'),
(5, 'Teknoloji & Düşünce');

INSERT IGNORE INTO yazarlar (id, ad_soyad, ulke, biyografi) VALUES
(1, 'Ahmet Hamdi Tanpınar', 'Türkiye', 'Modern Türk edebiyatının öncü romancı, şair ve deneme yazarı.'),
(2, 'Oğuz Atay', 'Türkiye', 'Modernist Türk romanının kurucu isimlerinden yazar ve akademisyen.'),
(3, 'Sabahattin Ali', 'Türkiye', 'Toplumsal gerçekçi öykü ve romanlarıyla tanınan Türk yazar.'),
(4, 'Halil İnalcık', 'Türkiye', 'Osmanlı tarihi araştırmalarıyla dünyaca tanınan tarihçi.'),
(5, 'Fyodor Dostoyevski', 'Rusya', 'Psikolojik romanın ustası 19. yüzyıl Rus yazarı.'),
(6, 'Carl Sagan', 'ABD', 'Gökbilimci ve popüler bilim yazarı.'),
(7, 'Yaşar Kemal', 'Türkiye', 'Çukurova destanlarıyla dünya edebiyatına damga vuran yazar.'),
(8, 'Stefan Zweig', 'Avusturya', 'Biyografi ve uzun öyküleriyle tanınan Avusturyalı yazar.');

-- Müşteri dosyasındaki birebir örnekler (1 ve 2) + zenginleştirilmiş şehir kütüphanesi kataloğu
INSERT IGNORE INTO kitaplar (id, baslik, yazar_id, kategori_id, isbn, yayin_yili, toplam_kopya, raf_kodu, ozet) VALUES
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

-- Örnek Ayırtmalar:
-- 1) Saatleri Ayarlama Enstitüsü: 2 kopyadan 1'i aktif ayırtılmış -> 1 rafta!
-- 2) Bir Bilim Adamının Romanı: 1 kopyadan 1'i aktif ayırtılmış -> 0 rafta (ayırtıldı)!
-- 3) Huzur: 4 gün önce ayırtılmış (süresi dolmuş örnek) -> Sayfa ilk açıldığında otomatik 'suresi_doldu' olur!
INSERT IGNORE INTO ayirtmalar (id, kitap_id, uye_id, ayirtma_tarihi, son_teslim_tarihi, durum, notlar) VALUES
(1, 1, 2, NOW(), DATE_ADD(NOW(), INTERVAL 3 DAY), 'aktif', 'Danışma masasından teslim alınacak'),
(2, 2, 3, DATE_SUB(NOW(), INTERVAL 1 DAY), DATE_ADD(NOW(), INTERVAL 2 DAY), 'aktif', 'Örnek ayırtma kaydı'),
(3, 3, 2, DATE_SUB(NOW(), INTERVAL 5 DAY), DATE_SUB(NOW(), INTERVAL 2 DAY), 'aktif', '3 günlük süresi dolmuş test kaydı (otomatik serbest kalır)');
