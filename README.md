# Kent Kütüphanesi — Çevrimiçi Katalog ve 3 Günlük Kitap Ayırtma Sistemi

**Ders:** İnternet Programcılığı I (2026–2027 Güz) · Uludağ Üniversitesi Teknik Bilimler MYO  
**Takım:** Martı · **Müşteri:** Kent Kütüphanesi (Kütüphane Müdürü Nevin Hanım)  
**Kodcu:** Ömer Karatay (`222503025`)

> *Not: Firma ve kişiler hayalidir; dersin takım projesi için hazırlanmıştır.*

---

## 1. Özellikler (Müşteri Dosyası & 14. Hafta Kontrol Listesi)

- **Kitap Katalog Araması, Filtre, Sıralama ve Sayfalama (`index.php`):**
  - Kitap adı, yazar adı, konu (kategori) ve ISBN'e göre anlık arama (`PDO` prepared statements).
  - Konu filtresi, *"Yalnızca rafta olanlar"* filtresi, 4 sıralama seçeneği ve sayfa başı 6 kitap sayfalama.
  - Müşteri dosyasındaki örnek kayıtlar doğrudan katalogda yer alır (*Saatleri Ayarlama Enstitüsü · 2 kopya · 1 rafta* ve *Bir Bilim Adamının Romanı · 1 kopya · ayırtıldı*).
- **Üyelik ve Kitap Ayırtma (`giris.php`, `kayit.php`, `kitap.php`, `ayirtmalarim.php`):**
  - `password_hash` / `password_verify` (bcrypt) parola güvenliği, `session_regenerate_id(true)`.
  - Transaction (işlem) korumalı kitap ayırtma: stok `0` iken, aynı kitapta çift ayırtmada veya 3 aktif ayırtma sınırında engelleme.
- **3 Günlük Otomatik Serbest Bırakma Kuralı (`includes/kutuphane_islemleri.php`):**
  - Sayfa her açıldığında `suresi_dolan_ayirtmalari_temizle()` çalışır ve 3 gün içinde teslim alınmayan aktif ayırtmaları otomatik olarak `suresi_doldu` durumuna çekerek kopyaları tekrar rafa serbest bırakır.
- **Görevli (Admin) CRUD Paneli (`yonetim.php`):**
  - Yetkilendirme kontrollü kitap ekleme, düzenleme, silme ve tüm ayırtmalar için **Teslim Edildi / İptal** yönetimi.
- **İlişkili Veritabanı (`veritabani.sql`):**
  - 5 ilişkili InnoDB tablosu: `uyeler`, `yazarlar`, `kategoriler`, `kitaplar`, `ayirtmalar` (Foreign Key + indeksler + `utf8mb4_unicode_ci`).

---

## 2. Güvenlik ve Depoda Şifre Yok Kontrolü

- [x] **Şifreler koddan ayrıdır:** Gerçek veritabanı parolasını tutan `ayarlar.php` dosyası `.gitignore` içindedir ve GitHub deposunda **yer almaz**.
- [x] **SQL Injection koruması:** Tüm sorgular `PDO` prepared statements (`EMULATE_PREPARES = false`) ile çalışır.
- [x] **XSS koruması:** Tüm dinamik HTML çıktıları `e()` (`htmlspecialchars(..., ENT_QUOTES, 'UTF-8')`) fonksiyonundan geçer.
- [x] **CSRF ve Oturum güvenliği:** Tüm `POST` işlemleri `hash_equals` CSRF token kontrolüne tabidir; `HttpOnly` + `SameSite=Lax` çerezler, `session_regenerate_id(true)` ve `Content-Security-Policy` başlıkları aktiftir.
- [x] **Yetki ve IDOR koruması:** Üyeler yalnızca kendi ayırtmalarını iptal edebilir; `yonetim.php` yalnızca `gorevli` rolüne açıktır.

![Depoda Şifre Yok Kontrolü](./docs/depoda-sifre-yok.png)

---

## 3. Kurulum (XAMPP veya Canlı PHP/MySQL Hosting)

1. phpMyAdmin'de yeni bir veritabanı oluşturun (ör. `kent_kutuphanesi`) ve [veritabani.sql](./veritabani.sql) dosyasını **İçe Aktar (Import)** ile yükleyin.
2. [ayarlar.ornek.php](./ayarlar.ornek.php) dosyasını **`ayarlar.php`** adıyla kopyalayın ve kendi MySQL sunucu bilgilerinizi girin (`driver => 'mysql'`).
3. Dosyaları hosting'in `public_html` (veya XAMPP `htdocs/kent-kutuphanesi`) klasörüne yükleyin.

### Demo Hesaplar
- **Kütüphane Görevlisi (Admin):** `nevin@kentkutuphanesi.org` / `Kent2026!`
- **Örnek Üye:** `ayse@ornek.com` / `Uye2026!`

---

## 4. Otomatik QA ve Güvenlik Testleri

```bash
php tests/run_tests.php
```

Test paketi 8 entegrasyon ve güvenlik senaryosunu (3 gün otomatik serbest kalma, müşteri kataloğu doğruluğu, arama/sayfalama, SQL Injection koruması, stok/çift ayırtma engeli, IDOR koruması, bcrypt giriş + XSS kaçışı, görevli CRUD) gerçek PDO üzerinde doğrular.
