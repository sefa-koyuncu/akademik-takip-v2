<?php
/*
 * Öğrenci Akademik Planlama ve Takip Sistemi
 * Web Programlama Dersi Dönem Projesi (2026-2027 Güz) · Proje No: 51
 * Geliştirici: Sefa Koyuncu · 24100011023
 */

// Veritabanı ve oturum ayarları
// Bağlantı bilgileri db_ayar.php dosyasında tutulur (GitHub'a gönderilmez).

if (!file_exists(__DIR__ . '/db_ayar.php')) {
    die('db_ayar.php bulunamadı. db_ayar.ornek.php dosyasını db_ayar.php adıyla kopyalayıp MySQL bilgilerinizi yazın.');
}
require __DIR__ . '/db_ayar.php';

// E-posta ayarları db_ayar.php'de tanımlanmamışsa varsayılanlar
if (!defined('EPOSTA_MODU')) {
    define('EPOSTA_MODU', 'dosya');
}
if (!defined('SITE_ADRESI')) {
    define('SITE_ADRESI', '');
}

// PHP varsayılan olarak UTC kullanabilir; tarihler Türkiye saatine göre hesaplanmalı
date_default_timezone_set('Europe/Istanbul');

session_start();

try {
    $db = new PDO(
        'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]
    );
} catch (PDOException $e) {
    die('Veritabanı bağlantı hatası: ' . htmlspecialchars($e->getMessage()));
}

require_once __DIR__ . '/hesaplama.php';

// HTML çıktısını güvenli hale getirir
function e($deger)
{
    return htmlspecialchars((string)$deger, ENT_QUOTES, 'UTF-8');
}

// Oturumdaki kullanıcının veritabanındaki rolü; hesap yoksa false.
// Her istekte bir kez okunur: yetkisi alınan ya da silinen biri oturumu açık olsa bile hemen etkilenir.
function oturumRolu()
{
    global $db;
    static $rol = null;
    if ($rol === null) {
        $rol = false;
        if (!empty($_SESSION['kullanici_id'])) {
            $s = $db->prepare('SELECT rol FROM kullanicilar WHERE id = ?');
            $s->execute([(int)$_SESSION['kullanici_id']]);
            $rol = $s->fetchColumn();
        }
    }
    return $rol;
}

// Giriş yapılmamışsa ya da hesap silinmişse giriş sayfasına yönlendirir
function girisGerekli()
{
    if (empty($_SESSION['kullanici_id'])) {
        header('Location: giris.php');
        exit;
    }
    if (oturumRolu() === false) {
        $_SESSION = [];
        session_regenerate_id(true);
        mesaj('Hesabın bulunamadı, oturum kapatıldı.', 'hata');
        header('Location: giris.php');
        exit;
    }
}

function kullaniciId()
{
    return (int)$_SESSION['kullanici_id'];
}

function yoneticiMi()
{
    return oturumRolu() === 'yonetici';
}

// Yönetici değilse panele yönlendirir
function yoneticiGerekli()
{
    girisGerekli();
    if (!yoneticiMi()) {
        mesaj('Bu sayfa yalnızca yöneticiler içindir.', 'hata');
        header('Location: panel.php');
        exit;
    }
}

// Formlar için CSRF koruması
function csrfToken()
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrfAlan()
{
    return '<input type="hidden" name="csrf" value="' . csrfToken() . '">';
}

function csrfKontrol()
{
    if (empty($_POST['csrf']) || !hash_equals(csrfToken(), $_POST['csrf'])) {
        http_response_code(400);
        die('Geçersiz istek. Sayfayı yenileyip tekrar deneyin.');
    }
}

// Bir sonraki sayfada gösterilecek bilgi mesajı
function mesaj($metin, $tur = 'basari')
{
    $_SESSION['mesaj'] = ['metin' => $metin, 'tur' => $tur];
}

function yonlendir($sayfa)
{
    header('Location: ' . $sayfa);
    exit;
}

// Kullanıcının kayıtlı olduğu dersler (form seçim kutuları için)
function kullaniciDersleri(PDO $db, $kullaniciId)
{
    $s = $db->prepare(
        'SELECT DISTINCT d.id, d.ders_kodu, d.ders_adi FROM dersler d
         JOIN ogrenci_dersler od ON od.ders_id = d.id
         WHERE od.kullanici_id = ? ORDER BY d.ders_kodu'
    );
    $s->execute([$kullaniciId]);
    return $s->fetchAll();
}

// Kullanıcının en son dönemdeki dersleri (yoksa tüm dersleri)
function guncelDonemDersleri(PDO $db, $kullaniciId)
{
    $s = $db->prepare('SELECT DISTINCT donem FROM ogrenci_dersler WHERE kullanici_id = ?');
    $s->execute([$kullaniciId]);
    $donemler = $s->fetchAll(PDO::FETCH_COLUMN);
    if (!$donemler) {
        return [];
    }
    usort($donemler, function ($a, $b) { return donemAnahtari($b) - donemAnahtari($a); });
    $s = $db->prepare(
        'SELECT d.id, d.ders_kodu, d.ders_adi FROM dersler d
         JOIN ogrenci_dersler od ON od.ders_id = d.id
         WHERE od.kullanici_id = ? AND od.donem = ? ORDER BY d.ders_kodu'
    );
    $s->execute([$kullaniciId, $donemler[0]]);
    return $s->fetchAll();
}

// Ödev / görev türleri (quiz'ler sınav takviminde tutulur)
const ODEV_TURLERI = ['Ödev', 'Proje', 'Rapor', 'Sunum', 'Diğer'];

// Başlık boş bırakılmışsa ödevin adı ders ve türden üretilir
function odevAdi(array $o)
{
    if (!empty($o['baslik'])) {
        return $o['baslik'];
    }
    if (!empty($o['ders_kodu'])) {
        return $o['ders_kodu'] . ' ' . ($o['ders_adi'] ?? '') . ' ' . $o['tur'];
    }
    return $o['tur'];
}

// Seçilen dersin kullanıcıya ait olup olmadığını kontrol eder
function dersGecerli(PDO $db, $kullaniciId, $dersId)
{
    $s = $db->prepare('SELECT COUNT(*) FROM ogrenci_dersler WHERE kullanici_id = ? AND ders_id = ?');
    $s->execute([$kullaniciId, $dersId]);
    return $s->fetchColumn() > 0;
}

// Ödev öncelikleri (veritabanında 1, 2, 3 olarak saklanır)
const ONCELIKLER = [1 => 'Yüksek', 2 => 'Normal', 3 => 'Düşük'];

// Yüksek ve düşük öncelik için etiket; normal öncelik kalabalık olmasın diye gösterilmez
function oncelikRozeti($oncelik)
{
    $oncelik = (int)$oncelik;
    if ($oncelik === 1) {
        return '<span class="oncelik oncelik-yuksek" title="Yüksek öncelik">! Yüksek</span>';
    }
    if ($oncelik === 3) {
        return '<span class="oncelik oncelik-dusuk" title="Düşük öncelik">Düşük</span>';
    }
    return '';
}

// Y-m-d biçiminde geçerli bir tarih mi?
function tarihGecerli($t)
{
    $d = DateTime::createFromFormat('Y-m-d', $t);
    return $d && $d->format('Y-m-d') === $t;
}

// HH:MM biçiminde geçerli bir saat mi?
function saatGecerli($s)
{
    return (bool)preg_match('/^([01][0-9]|2[0-3]):[0-5][0-9]$/', $s);
}

// Formdan gelen not değerini 0-100 arası sayıya ya da null'a çevirir
function notDegeri($deger)
{
    $deger = trim(str_replace(',', '.', (string)$deger));
    if ($deger === '') {
        return null;
    }
    if (!is_numeric($deger) || $deger < 0 || $deger > 100) {
        return false;
    }
    return round((float)$deger, 2);
}

// Şifre kuralı: en az 8 karakter, en az bir harf ve bir rakam.
// Kayıt ve şifre değiştirme aynı kuralı kullanır; eski şifrelerle giriş etkilenmez.
const SIFRE_KURALI = 'En az 8 karakter, en az bir harf ve bir rakam.';
const SIFRE_DESENI = '(?=.*\p{L})(?=.*\d).{8,}'; // HTML pattern özelliği için

// Şifre kurala uymuyorsa hata metnini, uyuyorsa null döner
function sifreHatasi($sifre)
{
    if (mb_strlen($sifre) < 8 || !preg_match('/\p{L}/u', $sifre) || !preg_match('/\d/', $sifre)) {
        return 'Şifre kurala uymuyor: ' . SIFRE_KURALI;
    }
    return null;
}

// Kayıt ve profil formlarındaki şifre alanı için ortak HTML özellikleri
function sifreAlanOzellikleri()
{
    return 'minlength="8" pattern="' . e(SIFRE_DESENI) . '" title="' . e(SIFRE_KURALI) . '" autocomplete="new-password"';
}

// E-postalardaki bağlantılar için sitenin adresi.
// SITE_ADRESI tanımlı değilse isteğin adresinden üretilir; bu yalnızca yerel geliştirme içindir,
// çünkü Host başlığını istemci belirler. Site yayına alınınca SITE_ADRESI tanımlanmalıdır.
function siteAdresi()
{
    if (SITE_ADRESI !== '') {
        return rtrim(SITE_ADRESI, '/');
    }
    $protokol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $klasor = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/');
    return $protokol . '://' . $_SERVER['HTTP_HOST'] . $klasor;
}

// 'dosya' modunda e-postaların kaydedildiği klasör (web klasörünün dışında, tarayıcıdan açılamaz)
function epostaKlasoru()
{
    return dirname(__DIR__) . DIRECTORY_SEPARATOR . 'eposta_kutusu';
}

// E-posta gönderir. Şimdilik yalnızca 'dosya' modu var: e-posta, gerçek gönderim yerine
// epostaKlasoru() içine .txt olarak yazılır. Başarılıysa true döner.
function epostaGonder($alici, $konu, $metin)
{
    if (EPOSTA_MODU !== 'dosya') {
        error_log('Desteklenmeyen EPOSTA_MODU: ' . EPOSTA_MODU);
        return false;
    }
    $klasor = epostaKlasoru();
    if (!is_dir($klasor) && !mkdir($klasor, 0700, true)) {
        error_log('E-posta klasörü oluşturulamadı: ' . $klasor);
        return false;
    }
    $dosya = $klasor . DIRECTORY_SEPARATOR . date('Y-m-d_H-i-s') . '_' . bin2hex(random_bytes(3)) . '.txt';
    $icerik = "Kime: $alici\nKonu: $konu\nTarih: " . date('d.m.Y H:i') . "\n\n" . $metin . "\n";
    return file_put_contents($dosya, $icerik) !== false;
}
