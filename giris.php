<?php
require 'config.php';

if (!empty($_SESSION['kullanici_id'])) {
    yonlendir('panel.php');
}

$hata = '';
$kullaniciAdi = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfKontrol();
    $kullaniciAdi = trim($_POST['kullanici'] ?? '');
    $sifre = $_POST['sifre'] ?? '';

    // Öğrenci numarası veya e-posta ile giriş yapılabilir
    $sorgu = $db->prepare('SELECT id, ad_soyad, sifre_hash FROM kullanicilar WHERE ogrenci_no = ? OR email = ?');
    $sorgu->execute([$kullaniciAdi, $kullaniciAdi]);
    $kullanici = $sorgu->fetch();

    if ($kullanici && password_verify($sifre, $kullanici['sifre_hash'])) {
        session_regenerate_id(true);
        $_SESSION['kullanici_id'] = (int)$kullanici['id'];
        $_SESSION['ad_soyad'] = $kullanici['ad_soyad'];
        yonlendir('panel.php');
    }
    $hata = 'Öğrenci numarası / e-posta veya şifre hatalı.';
}

$sayfaBasligi = 'Giriş Yap';
require 'header.php';
?>
<div class="kart kart-dar">
    <h1>Akademik Takip</h1>
    <p class="aciklama">Derslerini, notlarını, ödevlerini ve sınavlarını tek yerden takip et.</p>
    <?php if ($hata): ?>
        <div class="uyari uyari-hata"><?= e($hata) ?></div>
    <?php endif; ?>
    <form method="post" class="form">
        <?= csrfAlan() ?>
        <label>Öğrenci Numarası veya E-posta
            <input type="text" name="kullanici" value="<?= e($kullaniciAdi) ?>" required autofocus>
        </label>
        <label>Şifre
            <input type="password" name="sifre" required>
        </label>
        <button type="submit" class="dugme">Giriş Yap</button>
    </form>
    <p class="alt-baglanti"><a href="sifremi_unuttum.php">Şifremi unuttum</a></p>
    <p class="alt-baglanti">Hesabınız yok mu? <a href="kayit.php">Kayıt olun</a></p>
</div>
<?php require 'footer.php'; ?>
