<?php
// Ortak sayfa üst kısmı. Kullanımdan önce $sayfaBasligi tanımlanmalı.
$aktifSayfa = basename($_SERVER['SCRIPT_NAME']);
$menu = [
    'panel.php'    => 'Panel',
    'dersler.php'  => 'Dersler',
    'notlar.php'   => 'Notlar',
    'odevler.php'  => 'Ödevler',
    'sinavlar.php' => 'Sınavlar',
    'plan.php'     => 'Çalışma Planı',
    'profil.php'   => 'Profil',
];
if (!empty($_SESSION['kullanici_id']) && yoneticiMi()) {
    $menu['yonetim.php'] = 'Yönetim';
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($sayfaBasligi) ?> | Akademik Takip</title>
    <script>
        // Tema, sayfa çizilmeden önce uygulanır (beyaz yanıp sönmeyi önler).
        // Kayıtlı tercih yoksa işletim sisteminin ayarı kullanılır.
        (function () {
            var tema = localStorage.getItem('tema');
            if (tema !== 'acik' && tema !== 'koyu') {
                tema = window.matchMedia('(prefers-color-scheme: dark)').matches ? 'koyu' : 'acik';
            }
            document.documentElement.setAttribute('data-tema', tema);
        })();
    </script>
    <link rel="stylesheet" href="css/style.css?v=<?= filemtime(__DIR__ . '/css/style.css') ?>">
</head>
<body>
<?php if (!empty($_SESSION['kullanici_id'])): ?>
<header class="ust">
    <div class="ust-ic">
        <a href="panel.php" class="logo">Akademik Takip</a>
        <button class="tema-dugme" type="button" data-tema-dugme title="Temayı değiştir" aria-label="Temayı değiştir"></button>
        <button class="menu-dugme" type="button" aria-label="Menüyü aç" data-menu-dugme>☰</button>
        <nav class="menu" data-menu>
            <?php foreach ($menu as $dosya => $ad): ?>
                <a href="<?= $dosya ?>" class="<?= $aktifSayfa === $dosya ? 'aktif' : '' ?>"><?= e($ad) ?></a>
            <?php endforeach; ?>
            <a href="cikis.php" class="cikis">Çıkış (<?= e($_SESSION['ad_soyad']) ?>)</a>
        </nav>
    </div>
</header>
<?php else: ?>
<button class="tema-dugme tema-dugme-kose" type="button" data-tema-dugme title="Temayı değiştir" aria-label="Temayı değiştir"></button>
<?php endif; ?>
<main class="icerik">
<?php if (!empty($_SESSION['mesaj'])): ?>
    <div class="uyari uyari-<?= e($_SESSION['mesaj']['tur']) ?>"><?= e($_SESSION['mesaj']['metin']) ?></div>
    <?php unset($_SESSION['mesaj']); ?>
<?php endif; ?>
<?php foreach ($_SESSION['bildirimler'] ?? [] as $b): ?>
    <div class="uyari uyari-bilgi"><?= e($b) ?></div>
<?php endforeach; unset($_SESSION['bildirimler']); ?>
