<?php
require 'config.php';

// Bağlantıdaki anahtar geçerliyse (var, süresi dolmamış) kaydı döner, değilse false
function sifirlamaKaydi(PDO $db, $anahtar)
{
    if (!preg_match('/^[0-9a-f]{64}$/', $anahtar)) {
        return false;
    }
    $s = $db->prepare('SELECT ss.id, ss.kullanici_id, k.ad_soyad
                       FROM sifre_sifirlama ss JOIN kullanicilar k ON k.id = ss.kullanici_id
                       WHERE ss.anahtar_hash = ? AND ss.son_kullanma > NOW()');
    $s->execute([hash('sha256', $anahtar)]);
    return $s->fetch();
}

$anahtar = (string)($_POST['anahtar'] ?? $_GET['anahtar'] ?? '');
$kayit = sifirlamaKaydi($db, $anahtar);
$hatalar = [];

if ($kayit && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfKontrol();
    $sifre  = $_POST['sifre'] ?? '';
    $tekrar = $_POST['sifre_tekrar'] ?? '';

    if ($h = sifreHatasi($sifre)) {
        $hatalar[] = $h;
    }
    if ($sifre !== $tekrar) {
        $hatalar[] = 'Şifreler eşleşmiyor.';
    }

    if (!$hatalar) {
        $db->beginTransaction();
        $db->prepare('UPDATE kullanicilar SET sifre_hash = ? WHERE id = ?')
           ->execute([password_hash($sifre, PASSWORD_DEFAULT), $kayit['kullanici_id']]);
        // Bağlantı tek kullanımlık: bu kullanıcının tüm sıfırlama kayıtları silinir
        $db->prepare('DELETE FROM sifre_sifirlama WHERE kullanici_id = ?')->execute([$kayit['kullanici_id']]);
        $db->commit();

        // Tarayıcıda başka bir hesabın oturumu açık kalmışsa kapat
        $_SESSION = [];
        session_regenerate_id(true);
        mesaj('Şifren değiştirildi. Yeni şifrenle giriş yapabilirsin.');
        yonlendir('giris.php');
    }
}

$sayfaBasligi = 'Yeni Şifre';
require 'header.php';
?>
<div class="kart kart-dar">
    <h1>Yeni Şifre</h1>
    <?php if (!$kayit): ?>
        <div class="uyari uyari-hata">Bu bağlantı geçersiz ya da süresi dolmuş. Bağlantılar yalnızca bir kez kullanılabilir.</div>
        <p class="alt-baglanti"><a href="sifremi_unuttum.php">Yeni bağlantı iste</a> · <a href="giris.php">Giriş yap</a></p>
    <?php else: ?>
        <p class="aciklama">Merhaba <?= e($kayit['ad_soyad']) ?>, hesabın için yeni bir şifre belirle.</p>
        <?php if ($hatalar): ?>
            <div class="uyari uyari-hata">
                <?php foreach ($hatalar as $h): ?><div><?= e($h) ?></div><?php endforeach; ?>
            </div>
        <?php endif; ?>
        <form method="post" class="form" action="sifre_sifirla.php">
            <?= csrfAlan() ?>
            <input type="hidden" name="anahtar" value="<?= e($anahtar) ?>">
            <label>Yeni Şifre
                <input type="password" name="sifre" required autofocus <?= sifreAlanOzellikleri() ?>>
                <small class="ipucu"><?= e(SIFRE_KURALI) ?></small>
            </label>
            <label>Yeni Şifre (tekrar)
                <input type="password" name="sifre_tekrar" required autocomplete="new-password" data-esles="sifre">
            </label>
            <button type="submit" class="dugme">Şifreyi Kaydet</button>
        </form>
    <?php endif; ?>
</div>
<?php require 'footer.php'; ?>
