<?php
require 'config.php';
girisGerekli();
$kid = kullaniciId();

function kullaniciGetir(PDO $db, $kid)
{
    $s = $db->prepare('SELECT ad_soyad, ogrenci_no, email, sifre_hash, olusturma FROM kullanicilar WHERE id = ?');
    $s->execute([$kid]);
    return $s->fetch();
}

$kullanici = kullaniciGetir($db, $kid);
if (!$kullanici) {
    // Hesap artık yoksa oturumu kapat
    yonlendir('cikis.php');
}

$bilgiHatalari = [];
$sifreHatalari = [];
$form = ['ad_soyad' => $kullanici['ad_soyad'], 'email' => $kullanici['email']];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfKontrol();
    $islem = $_POST['islem'] ?? '';

    if ($islem === 'bilgi') {
        $form['ad_soyad'] = trim($_POST['ad_soyad'] ?? '');
        $form['email']    = trim($_POST['email'] ?? '');

        if (mb_strlen($form['ad_soyad']) < 3) {
            $bilgiHatalari[] = 'Ad soyad en az 3 karakter olmalı.';
        }
        if (!filter_var($form['email'], FILTER_VALIDATE_EMAIL)) {
            $bilgiHatalari[] = 'Geçerli bir e-posta adresi girin.';
        }
        if (!$bilgiHatalari) {
            $s = $db->prepare('SELECT COUNT(*) FROM kullanicilar WHERE email = ? AND id <> ?');
            $s->execute([$form['email'], $kid]);
            if ($s->fetchColumn() > 0) {
                $bilgiHatalari[] = 'Bu e-posta başka bir hesapta kayıtlı.';
            }
        }
        if (!$bilgiHatalari) {
            $db->prepare('UPDATE kullanicilar SET ad_soyad = ?, email = ? WHERE id = ?')
               ->execute([$form['ad_soyad'], $form['email'], $kid]);
            $_SESSION['ad_soyad'] = $form['ad_soyad']; // Menüdeki isim de güncellensin
            mesaj('Bilgilerin güncellendi.');
            yonlendir('profil.php');
        }
    }

    if ($islem === 'sifre') {
        $mevcut = $_POST['mevcut_sifre'] ?? '';
        $yeni   = $_POST['yeni_sifre'] ?? '';
        $tekrar = $_POST['yeni_sifre_tekrar'] ?? '';

        if (!password_verify($mevcut, $kullanici['sifre_hash'])) {
            $sifreHatalari[] = 'Mevcut şifre hatalı.';
        } else {
            if ($h = sifreHatasi($yeni)) {
                $sifreHatalari[] = $h;
            }
            if ($yeni !== $tekrar) {
                $sifreHatalari[] = 'Yeni şifreler eşleşmiyor.';
            }
            if (password_verify($yeni, $kullanici['sifre_hash'])) {
                $sifreHatalari[] = 'Yeni şifre mevcut şifreyle aynı olamaz.';
            }
        }
        if (!$sifreHatalari) {
            $db->prepare('UPDATE kullanicilar SET sifre_hash = ? WHERE id = ?')
               ->execute([password_hash($yeni, PASSWORD_DEFAULT), $kid]);
            session_regenerate_id(true); // Şifre değişince oturum kimliği de yenilenir
            mesaj('Şifren değiştirildi.');
            yonlendir('profil.php');
        }
    }
}

$sayfaBasligi = 'Profil';
require 'header.php';
?>
<h1>Profil</h1>

<div class="izgara">
    <section class="kart">
        <h2>Bilgilerim</h2>
        <?php if ($bilgiHatalari): ?>
            <div class="uyari uyari-hata">
                <?php foreach ($bilgiHatalari as $h): ?><div><?= e($h) ?></div><?php endforeach; ?>
            </div>
        <?php endif; ?>
        <form method="post" class="form">
            <?= csrfAlan() ?>
            <input type="hidden" name="islem" value="bilgi">
            <label>Ad Soyad
                <input type="text" name="ad_soyad" value="<?= e($form['ad_soyad']) ?>" required minlength="3">
            </label>
            <label>Öğrenci Numarası
                <input type="text" value="<?= e($kullanici['ogrenci_no']) ?>" disabled>
                <small class="ipucu">Giriş için kullanıldığından değiştirilemez.</small>
            </label>
            <label>E-posta
                <input type="email" name="email" value="<?= e($form['email']) ?>" required>
            </label>
            <button type="submit" class="dugme">Bilgileri Kaydet</button>
        </form>
        <?php if (!empty($kullanici['olusturma'])): ?>
            <p class="ipucu">Üyelik tarihi: <?= date('d.m.Y', strtotime($kullanici['olusturma'])) ?></p>
        <?php endif; ?>
    </section>

    <section class="kart">
        <h2>Şifre Değiştir</h2>
        <?php if ($sifreHatalari): ?>
            <div class="uyari uyari-hata">
                <?php foreach ($sifreHatalari as $h): ?><div><?= e($h) ?></div><?php endforeach; ?>
            </div>
        <?php endif; ?>
        <form method="post" class="form">
            <?= csrfAlan() ?>
            <input type="hidden" name="islem" value="sifre">
            <label>Mevcut Şifre
                <input type="password" name="mevcut_sifre" required autocomplete="current-password">
            </label>
            <label>Yeni Şifre
                <input type="password" name="yeni_sifre" required <?= sifreAlanOzellikleri() ?>>
                <small class="ipucu"><?= e(SIFRE_KURALI) ?></small>
            </label>
            <label>Yeni Şifre (tekrar)
                <input type="password" name="yeni_sifre_tekrar" required autocomplete="new-password" data-esles="yeni_sifre">
            </label>
            <button type="submit" class="dugme">Şifreyi Değiştir</button>
        </form>
    </section>
</div>
<?php require 'footer.php'; ?>
