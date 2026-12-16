<?php
require 'config.php';

if (!empty($_SESSION['kullanici_id'])) {
    yonlendir('panel.php');
}

$hatalar = [];
$form = ['ad_soyad' => '', 'ogrenci_no' => '', 'email' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfKontrol();
    $form['ad_soyad']   = trim($_POST['ad_soyad'] ?? '');
    $form['ogrenci_no'] = trim($_POST['ogrenci_no'] ?? '');
    $form['email']      = trim($_POST['email'] ?? '');
    $sifre       = $_POST['sifre'] ?? '';
    $sifreTekrar = $_POST['sifre_tekrar'] ?? '';

    if (mb_strlen($form['ad_soyad']) < 3) {
        $hatalar[] = 'Ad soyad en az 3 karakter olmalı.';
    }
    if (!preg_match('/^[0-9]{5,20}$/', $form['ogrenci_no'])) {
        $hatalar[] = 'Öğrenci numarası yalnızca rakamlardan oluşmalı.';
    }
    if (!filter_var($form['email'], FILTER_VALIDATE_EMAIL)) {
        $hatalar[] = 'Geçerli bir e-posta adresi girin.';
    }
    if ($h = sifreHatasi($sifre)) {
        $hatalar[] = $h;
    }
    if ($sifre !== $sifreTekrar) {
        $hatalar[] = 'Şifreler eşleşmiyor.';
    }

    if (!$hatalar) {
        $kontrol = $db->prepare('SELECT COUNT(*) FROM kullanicilar WHERE ogrenci_no = ? OR email = ?');
        $kontrol->execute([$form['ogrenci_no'], $form['email']]);
        if ($kontrol->fetchColumn() > 0) {
            $hatalar[] = 'Bu öğrenci numarası veya e-posta ile kayıtlı bir hesap var.';
        }
    }

    if (!$hatalar) {
        $ekle = $db->prepare('INSERT INTO kullanicilar (ad_soyad, ogrenci_no, email, sifre_hash) VALUES (?, ?, ?, ?)');
        $ekle->execute([$form['ad_soyad'], $form['ogrenci_no'], $form['email'], password_hash($sifre, PASSWORD_DEFAULT)]);
        mesaj('Kayıt başarılı. Şimdi giriş yapabilirsiniz.');
        yonlendir('giris.php');
    }
}

$sayfaBasligi = 'Kayıt Ol';
require 'header.php';
?>
<div class="kart kart-dar">
    <h1>Kayıt Ol</h1>
    <?php if ($hatalar): ?>
        <div class="uyari uyari-hata">
            <?php foreach ($hatalar as $h): ?><div><?= e($h) ?></div><?php endforeach; ?>
        </div>
    <?php endif; ?>
    <form method="post" class="form" data-dogrula>
        <?= csrfAlan() ?>
        <label>Ad Soyad
            <input type="text" name="ad_soyad" value="<?= e($form['ad_soyad']) ?>" required minlength="3">
        </label>
        <label>Öğrenci Numarası
            <input type="text" name="ogrenci_no" value="<?= e($form['ogrenci_no']) ?>" required pattern="[0-9]{5,20}">
        </label>
        <label>E-posta
            <input type="email" name="email" value="<?= e($form['email']) ?>" required>
        </label>
        <label>Şifre
            <input type="password" name="sifre" required <?= sifreAlanOzellikleri() ?>>
            <small class="ipucu"><?= e(SIFRE_KURALI) ?></small>
        </label>
        <label>Şifre (tekrar)
            <input type="password" name="sifre_tekrar" required autocomplete="new-password" data-esles="sifre">
        </label>
        <button type="submit" class="dugme">Kayıt Ol</button>
    </form>
    <p class="alt-baglanti">Zaten hesabınız var mı? <a href="giris.php">Giriş yapın</a></p>
</div>
<?php require 'footer.php'; ?>
