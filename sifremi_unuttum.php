<?php
require 'config.php';

if (!empty($_SESSION['kullanici_id'])) {
    yonlendir('panel.php');
}

const SIFIRLAMA_SURESI_DK = 60;  // Bağlantı kaç dakika geçerli
const YENI_ISTEK_ARALIGI_SN = 60; // Aynı hesap için iki istek arasındaki en kısa süre

$gonderildi = false;
$kullaniciAdi = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfKontrol();
    $kullaniciAdi = trim($_POST['kullanici'] ?? '');

    // Süresi dolmuş bağlantıları temizle
    $db->exec('DELETE FROM sifre_sifirlama WHERE son_kullanma < NOW()');

    $s = $db->prepare('SELECT id, ad_soyad, email FROM kullanicilar WHERE ogrenci_no = ? OR email = ?');
    $s->execute([$kullaniciAdi, $kullaniciAdi]);
    $kullanici = $s->fetch();

    if ($kullanici) {
        // Kısa sürede tekrar tekrar istenirse yeni e-posta gönderilmez
        $s = $db->prepare('SELECT COUNT(*) FROM sifre_sifirlama
                           WHERE kullanici_id = ? AND olusturma > NOW() - INTERVAL ' . YENI_ISTEK_ARALIGI_SN . ' SECOND');
        $s->execute([$kullanici['id']]);
        if ($s->fetchColumn() == 0) {
            // Yalnızca en son bağlantı geçerli olsun
            $db->prepare('DELETE FROM sifre_sifirlama WHERE kullanici_id = ?')->execute([$kullanici['id']]);

            $anahtar = bin2hex(random_bytes(32)); // Bağlantıdaki anahtar; veritabanına yalnızca özeti yazılır
            $db->prepare('INSERT INTO sifre_sifirlama (kullanici_id, anahtar_hash, son_kullanma)
                           VALUES (?, ?, NOW() + INTERVAL ' . SIFIRLAMA_SURESI_DK . ' MINUTE)')
               ->execute([$kullanici['id'], hash('sha256', $anahtar)]);

            $baglanti = siteAdresi() . '/sifre_sifirla.php?anahtar=' . $anahtar;
            $metin = "Merhaba {$kullanici['ad_soyad']},\n\n"
                   . "Akademik Takip hesabın için şifre sıfırlama isteği aldık. Yeni şifreni belirlemek için bağlantıyı aç:\n\n"
                   . $baglanti . "\n\n"
                   . 'Bağlantı ' . SIFIRLAMA_SURESI_DK . " dakika geçerlidir ve yalnızca bir kez kullanılabilir.\n"
                   . "Bu isteği sen yapmadıysan bu e-postayı yok sayabilirsin; şifren değişmez.";
            epostaGonder($kullanici['email'], 'Akademik Takip - Şifre sıfırlama', $metin);
        }
    }

    // Hesap olsun olmasın aynı mesaj gösterilir; böylece hangi e-postaların kayıtlı olduğu öğrenilemez
    $gonderildi = true;
}

$sayfaBasligi = 'Şifremi Unuttum';
require 'header.php';
?>
<div class="kart kart-dar">
    <h1>Şifremi Unuttum</h1>
    <?php if ($gonderildi): ?>
        <div class="uyari uyari-basari">
            Bu bilgilerle kayıtlı bir hesap varsa, şifre sıfırlama bağlantısı hesabın e-posta adresine gönderildi.
            Bağlantı <?= SIFIRLAMA_SURESI_DK ?> dakika geçerlidir.
        </div>
        <?php if (EPOSTA_MODU === 'dosya'): ?>
            <p class="ipucu">Geliştirme modu: e-postalar gönderilmez, <code><?= e(epostaKlasoru()) ?></code> klasörüne dosya olarak kaydedilir.</p>
        <?php endif; ?>
        <p class="alt-baglanti"><a href="giris.php">Giriş sayfasına dön</a></p>
    <?php else: ?>
        <p class="aciklama">Öğrenci numaranı ya da e-posta adresini yaz, şifreni sıfırlaman için bir bağlantı gönderelim.</p>
        <form method="post" class="form">
            <?= csrfAlan() ?>
            <label>Öğrenci Numarası veya E-posta
                <input type="text" name="kullanici" value="<?= e($kullaniciAdi) ?>" required autofocus>
            </label>
            <button type="submit" class="dugme">Bağlantı Gönder</button>
        </form>
        <p class="alt-baglanti"><a href="giris.php">Giriş sayfasına dön</a></p>
    <?php endif; ?>
</div>
<?php require 'footer.php'; ?>
