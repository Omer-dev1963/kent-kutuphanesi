<?php
/**
 * Kent Kütüphanesi — Örnek Veritabanı Ayar Dosyası
 *
 * Kurulum:
 * 1. Bu dosyayı "ayarlar.php" adıyla kopyalayın.
 * 2. Kendi MySQL sunucu bilgilerinizi aşağıya girin.
 * 3. "ayarlar.php" dosyası .gitignore içinde olduğu için GitHub'a yüklenmez.
 */

declare(strict_types=1);

return [
    // Canlı hosting veya XAMPP için 'mysql', yerel hızlı önizleme/test için 'sqlite'
    'driver' => 'mysql',

    // MySQL ayarları (TürkTicaret.net, InfinityFree veya XAMPP)
    'host' => 'localhost',
    'port' => '3306',
    'dbname' => 'kent_kutuphanesi',
    'username' => 'root',
    'password' => '',
    'charset' => 'utf8mb4',

    // Yalnızca driver = 'sqlite' ise kullanılır
    'sqlite_path' => __DIR__ . '/yerel_test.sqlite',

    // Uygulama ayarları
    'ayirtma_gun_suresi' => 3,
    'sayfa_basi_kitap' => 6,
];
