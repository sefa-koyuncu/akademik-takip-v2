<?php
// Bu dosyayı db_ayar.php adıyla kopyalayın ve kendi MySQL bilgilerinizi yazın.
// db_ayar.php, .gitignore sayesinde GitHub'a gönderilmez.

define('DB_HOST', 'localhost');
define('DB_NAME', 'akademik_takip');
define('DB_USER', 'root');
define('DB_PASS', '');

// İsteğe bağlı e-posta ayarları (tanımlanmazsa aşağıdaki varsayılanlar kullanılır).
// 'dosya' modunda e-postalar gönderilmez; proje klasörünün bir üstündeki
// eposta_kutusu klasörüne .txt dosyası olarak kaydedilir (yerel geliştirme için).
// define('EPOSTA_MODU', 'dosya');
// Sıfırlama bağlantılarında kullanılacak site adresi. Site yayına alınınca mutlaka tanımlayın.
// define('SITE_ADRESI', 'http://localhost:8000');
