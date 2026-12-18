<?php
require 'config.php';
girisGerekli();
$kid = kullaniciId();

$kayitlar = kayitlariGetir($db, $kid);
$donemler = array_unique(array_column($kayitlar, 'donem'));
usort($donemler, function ($a, $b) { return donemAnahtari($b) - donemAnahtari($a); });
$sonDonem = $donemler[0] ?? null;

$ano  = $sonDonem ? donemOrtalamasi($kayitlar, $sonDonem) : null;
$agno = genelOrtalama($kayitlar);
$gecmis = donemGecmisi($kayitlar);

$donemKayitlari = array_filter($kayitlar, function ($k) use ($sonDonem) { return $k['donem'] === $sonDonem; });
$dcDersler = array_filter($donemKayitlari, function ($k) { return $k['harf'] === 'DC'; });

// Finali henüz girilmemiş dersler için CC ve BB hedefleri
$hedefler = [];
foreach ($donemKayitlari as $k) {
    if (finalBekliyor($k)) {
        $hedefler[] = ['ders' => $k, 'gereken' => gerekenFinaller($k['vize'], $k['odev'], $k['agirlik'])];
    }
}

$s = $db->prepare(
    'SELECT s.*, d.ders_kodu, d.ders_adi, DATEDIFF(s.tarih, CURDATE()) AS kalan
     FROM sinavlar s JOIN dersler d ON d.id = s.ders_id
     WHERE s.kullanici_id = ? AND s.tarih >= CURDATE()
     ORDER BY s.tarih, s.saat LIMIT 6'
);
$s->execute([$kid]);
$sinavlar = $s->fetchAll();

$s = $db->prepare(
    'SELECT o.*, d.ders_kodu, d.ders_adi, DATEDIFF(o.teslim_tarihi, CURDATE()) AS kalan
     FROM odevler o LEFT JOIN dersler d ON d.id = o.ders_id
     WHERE o.kullanici_id = ? AND o.tamamlandi = 0
     ORDER BY o.teslim_tarihi, o.oncelik LIMIT 6'
);
$s->execute([$kid]);
$odevler = $s->fetchAll();

$s = $db->prepare(
    'SELECT p.*, d.ders_kodu FROM calisma_planlari p LEFT JOIN dersler d ON d.id = p.ders_id
     WHERE p.kullanici_id = ? AND p.tarih = CURDATE() ORDER BY p.baslangic'
);
$s->execute([$kid]);
$bugunPlan = $s->fetchAll();

function kalanYazi($gun)
{
    $gun = (int)$gun;
    if ($gun < 0) {
        return abs($gun) . ' gün gecikti';
    }
    if ($gun === 0) {
        return 'Bugün';
    }
    if ($gun === 1) {
        return 'Yarın';
    }
    return $gun . ' gün kaldı';
}

$sayfaBasligi = 'Panel';
require 'header.php';
?>
<h1>Merhaba, <?= e($_SESSION['ad_soyad']) ?></h1>

<div class="ozet-kartlar">
    <div class="ozet">
        <span class="ozet-etiket">Dönem ortalaması</span>
        <span class="ozet-deger"><?= ortalamaGoster($ano) ?></span>
        <span class="ozet-alt"><?= $sonDonem ? e($sonDonem) : 'Henüz ders yok' ?></span>
    </div>
    <div class="ozet">
        <span class="ozet-etiket">Genel ortalama (AGNO)</span>
        <span class="ozet-deger"><?= ortalamaGoster($agno) ?></span>
        <span class="ozet-alt"><?= ortalamaTuru($db, $kid) === 'akts' ? 'AKTS' : 'Kredi' ?> ağırlıklı</span>
    </div>
    <div class="ozet">
        <span class="ozet-etiket">Yaklaşan sınav</span>
        <span class="ozet-deger"><?= count($sinavlar) ?></span>
        <span class="ozet-alt"><?= $sinavlar ? e($sinavlar[0]['ders_kodu'] . ' · ' . kalanYazi($sinavlar[0]['kalan'])) : 'Planlanmış sınav yok' ?></span>
    </div>
    <div class="ozet">
        <span class="ozet-etiket">Bekleyen ödev</span>
        <span class="ozet-deger"><?= count($odevler) ?></span>
        <span class="ozet-alt"><?= $odevler ? e(kalanYazi($odevler[0]['kalan'])) : 'Hepsi tamam' ?></span>
    </div>
</div>

<?php $krediEksik = array_unique(array_column(array_filter($kayitlar, function ($k) { return $k['kredi_eksik']; }), 'ders_kodu')); ?>
<?php if ($krediEksik): ?>
    <div class="uyari uyari-dikkat">
        Ortalaman krediyle hesaplanıyor ama <?= count($krediEksik) ?> dersin kredisi bilinmiyor (<?= e(implode(', ', array_slice($krediEksik, 0, 6))) ?><?= count($krediEksik) > 6 ? '…' : '' ?>);
        bu derslerde AKTS kullanıldı, ortalama OBS'dekinden farklı çıkabilir. Transkripti aktar ya da
        <a href="dersler.php?donem=tumu">Dersler</a> sayfasından kredisini gir.
    </div>
<?php endif; ?>

<?php if ($dcDersler && $ano !== null && $ano < DC_ANO_SINIRI): ?>
    <div class="uyari uyari-dikkat">
        <strong>DC uyarısı:</strong>
        <?= e(implode(', ', array_column($dcDersler, 'ders_kodu'))) ?> dersinden DC aldın, ancak dönem ortalaman
        <?= ortalamaGoster($ano) ?>. DC'nin geçer sayılması için dönem ortalamasının en az 2,50 olması gerekiyor,
        aksi halde bu ders tekrar edilir.
    </div>
<?php endif; ?>

<section class="kart">
    <div class="kart-baslik"><h2>Akademik performans</h2><a href="notlar.php">Notlar</a></div>
    <?php if (!$gecmis): ?>
        <p class="bos">Notu kesinleşen ders olunca dönemlere göre ortalama grafiği burada görünecek.
            <a href="notlar.php">Not gir →</a></p>
    <?php else: ?>
        <?php require 'grafik.php'; ?>
    <?php endif; ?>
</section>

<div class="izgara">
    <section class="kart">
        <div class="kart-baslik"><h2>Finalden kaç almalıyım?</h2><a href="notlar.php">Tümü</a></div>
        <?php if (!$hedefler): ?>
            <p class="bos">Finali bekleyen ders yok.<?php if (!$kayitlar): ?> <a href="dersler.php">Ders ekle →</a><?php endif; ?></p>
        <?php else: ?>
            <ul class="liste">
                <?php foreach ($hedefler as $h): ?>
                    <li>
                        <strong><?= e($h['ders']['ders_kodu']) ?></strong>
                        <?php if ($h['gereken'] === null): ?>
                            <span class="soluk">Vize ve ödev notunu girince hesaplanır</span>
                        <?php else: ?>
                            <span>CC için <b><?= $h['gereken']['CC'] === null ? '✕' : $h['gereken']['CC'] ?></b></span>
                            <span>BB için <b><?= $h['gereken']['BB'] === null ? '✕' : $h['gereken']['BB'] ?></b></span>
                            <span>AA için <b><?= $h['gereken']['AA'] === null ? '✕' : $h['gereken']['AA'] ?></b></span>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>

    <section class="kart">
        <div class="kart-baslik"><h2>Yaklaşan sınavlar</h2><a href="sinavlar.php">Tümü</a></div>
        <?php if (!$sinavlar): ?>
            <p class="bos">Yaklaşan sınav yok. <a href="sinavlar.php">Sınav ekle →</a></p>
        <?php else: ?>
            <ul class="liste">
                <?php foreach ($sinavlar as $sv): ?>
                    <li class="<?= $sv['kalan'] <= 3 ? 'acil' : '' ?>">
                        <strong><?= e($sv['ders_kodu']) ?></strong> <?= e($sv['tur']) ?>
                        <span class="soluk"><?= date('d.m.Y', strtotime($sv['tarih'])) ?><?= $sv['saat'] ? ' ' . substr($sv['saat'], 0, 5) : '' ?></span>
                        <span class="rozet"><?= kalanYazi($sv['kalan']) ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>

    <section class="kart">
        <div class="kart-baslik"><h2>Bekleyen ödevler</h2><a href="odevler.php">Tümü</a></div>
        <?php if (!$odevler): ?>
            <p class="bos">Bekleyen ödev yok. <a href="odevler.php">Ödev ekle →</a></p>
        <?php else: ?>
            <ul class="liste">
                <?php foreach ($odevler as $o): ?>
                    <li class="<?= $o['kalan'] < 0 ? 'gecikmis' : ($o['kalan'] <= 2 ? 'acil' : '') ?>">
                        <?= oncelikRozeti($o['oncelik']) ?>
                        <strong><?= e(odevAdi($o)) ?></strong>
                        <?php if ($o['baslik'] && $o['ders_kodu']): ?><span class="soluk"><?= e($o['ders_kodu']) ?> · <?= e($o['tur']) ?></span><?php endif; ?>
                        <span class="rozet"><?= kalanYazi($o['kalan']) ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>

    <section class="kart">
        <div class="kart-baslik"><h2>Bugünkü çalışma planı</h2><a href="plan.php">Tümü</a></div>
        <?php if (!$bugunPlan): ?>
            <p class="bos">Bugün için plan yok. <a href="plan.php">Plan ekle →</a></p>
        <?php else: ?>
            <ul class="liste">
                <?php foreach ($bugunPlan as $p): ?>
                    <li class="<?= $p['tamamlandi'] ? 'tamam' : '' ?>">
                        <span class="soluk"><?= substr($p['baslangic'], 0, 5) ?>–<?= substr($p['bitis'], 0, 5) ?></span>
                        <strong><?= e($p['konu']) ?></strong>
                        <?php if ($p['ders_kodu']): ?><span class="soluk"><?= e($p['ders_kodu']) ?></span><?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
</div>
<?php require 'footer.php'; ?>
