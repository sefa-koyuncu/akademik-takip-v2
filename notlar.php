<?php
require 'config.php';
girisGerekli();
$kid = kullaniciId();

$kayitlar = kayitlariGetir($db, $kid);
$donemler = array_unique(array_column($kayitlar, 'donem'));
usort($donemler, function ($a, $b) { return donemAnahtari($b) - donemAnahtari($a); });
$seciliDonem = $_GET['donem'] ?? ($donemler[0] ?? varsayilanDonem());

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfKontrol();
    $gelen = $_POST['notlar'] ?? [];
    $benimKayitlarim = array_column($kayitlar, 'kayit_id');
    $hataVar = false;

    $kaydet = $db->prepare(
        'INSERT INTO notlar (ogrenci_ders_id, vize, odev, final, butunleme) VALUES (?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE vize = VALUES(vize), odev = VALUES(odev), final = VALUES(final), butunleme = VALUES(butunleme)'
    );
    foreach ($gelen as $kayitId => $n) {
        if (!in_array((string)$kayitId, array_map('strval', $benimKayitlarim), true)) {
            continue; // Başka kullanıcıya ait kayıt
        }
        $degerler = [];
        foreach (['vize', 'odev', 'final', 'butunleme'] as $alan) {
            $v = notDegeri($n[$alan] ?? '');
            if ($v === false) {
                $hataVar = true;
                $v = null;
            }
            $degerler[] = $v;
        }
        $kaydet->execute(array_merge([(int)$kayitId], $degerler));
    }
    mesaj($hataVar ? 'Notlar kaydedildi, ancak 0-100 aralığında olmayan değerler boş bırakıldı.' : 'Notlar kaydedildi.',
          $hataVar ? 'hata' : 'basari');
    yonlendir('notlar.php?donem=' . urlencode($_POST['donem'] ?? $seciliDonem));
}

$donemKayitlari = array_values(array_filter($kayitlar, function ($k) use ($seciliDonem) {
    return $k['donem'] === $seciliDonem;
}));

// Dönemdeki tüm derslerin notu kesinleşmişse DC durumu belli olur
$donemTamam = $donemKayitlari && !in_array(null, array_column($donemKayitlari, 'katsayi'), true);
$ano  = donemOrtalamasi($kayitlar, $seciliDonem);
$agno = genelOrtalama($kayitlar);

// Tahmini AGNO için: bu dönem dışında kalan derslerin son notları
$buDonemDersleri = array_column($donemKayitlari, 'ders_id');
$digerSon = [];
foreach ($kayitlar as $k) {
    if ($k['katsayi'] === null || $k['donem'] === $seciliDonem || in_array($k['ders_id'], $buDonemDersleri)) {
        continue;
    }
    if (!isset($digerSon[$k['ders_id']]) || donemAnahtari($k['donem']) > donemAnahtari($digerSon[$k['ders_id']]['donem'])) {
        $digerSon[$k['ders_id']] = $k;
    }
}
$digerAkts = 0;
$digerAgirlik = 0;
foreach ($digerSon as $k) {
    $digerAkts += $k['akts'];
    $digerAgirlik += $k['akts'] * $k['katsayi'];
}

$kurallar = [
    'vize'      => AGIRLIK_VIZE,
    'odev'      => AGIRLIK_ODEV,
    'final'     => AGIRLIK_FINAL,
    'harfler'   => HARF_TABLOSU,
    'dcSinir'   => DC_ANO_SINIRI,
    'digerAkts' => $digerAkts,
    'digerAgirlik' => $digerAgirlik,
];

$sayfaBasligi = 'Notlar';
require 'header.php';
?>
<div class="sayfa-baslik">
    <h1>Notlar</h1>
    <div class="baslik-islemler">
    <a href="notlar_aktar.php" class="dugme dugme-ikincil">OBS'den aktar</a>
    <form method="get" class="donem-sec">
        <select name="donem" data-otomatik-gonder>
            <?php if (!in_array($seciliDonem, $donemler, true)): ?>
                <option selected><?= e($seciliDonem) ?></option>
            <?php endif; ?>
            <?php foreach ($donemler as $d): ?>
                <option <?= $d === $seciliDonem ? 'selected' : '' ?>><?= e($d) ?></option>
            <?php endforeach; ?>
        </select>
    </form>
    </div>
</div>

<div class="ozet-kartlar">
    <div class="ozet">
        <span class="ozet-etiket">Dönem ortalaması (ANO)</span>
        <span class="ozet-deger"><?= ortalamaGoster($ano) ?></span>
        <span class="ozet-alt">Notu kesinleşen dersler</span>
    </div>
    <div class="ozet ozet-tahmin">
        <span class="ozet-etiket">Tahmini ANO</span>
        <span class="ozet-deger" data-tahmini-ano>–</span>
        <span class="ozet-alt">Beklenen final notlarıyla</span>
    </div>
    <div class="ozet">
        <span class="ozet-etiket">Genel ortalama (AGNO)</span>
        <span class="ozet-deger"><?= ortalamaGoster($agno) ?></span>
        <span class="ozet-alt">Tüm dönemler</span>
    </div>
    <div class="ozet ozet-tahmin">
        <span class="ozet-etiket">Tahmini AGNO</span>
        <span class="ozet-deger" data-tahmini-agno>–</span>
        <span class="ozet-alt">Beklenen final notlarıyla</span>
    </div>
</div>

<div class="uyari uyari-dikkat" data-dc-uyari hidden></div>

<?php if (!$donemKayitlari): ?>
    <div class="kart">
        <p class="bos">Bu dönem için kayıtlı ders yok. Önce <a href="dersler.php">Dersler</a> sayfasından ders ekleyin ya da notlarınızı <a href="notlar_aktar.php">OBS'den aktarın</a>.</p>
    </div>
<?php else: ?>
<form method="post" class="kart" id="not-formu">
    <?= csrfAlan() ?>
    <input type="hidden" name="donem" value="<?= e($seciliDonem) ?>">
    <p class="ipucu">
        Başarı notu = Vize × %37,5 + Ödev × %12,5 + Final × %50. Bütünleme notu girilirse finalin yerine geçer.
        Finali henüz olmayan dersler için <strong>Beklenen</strong> sütununa tahmini notunu yazarak ortalamanın nasıl değişeceğini görebilirsin.
        Bu sütun kaydedilmez.
    </p>
    <div class="tablo-kap">
        <table class="tablo not-tablosu">
            <thead>
            <tr>
                <th>Ders</th><th>AKTS</th><th>Vize</th><th>Ödev</th><th>Final</th><th>Büt.</th>
                <th>Beklenen</th><th>Başarı</th><th>Harf</th><th>Durum</th><th>Finalden gereken</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($donemKayitlari as $k):
                $durum = $k['harf'] ? dersDurumu($k['harf'], $donemTamam ? $ano : null) : '–';
                $id = (int)$k['kayit_id'];
            ?>
                <tr data-not-satiri data-akts="<?= (int)$k['akts'] ?>">
                    <td><strong><?= e($k['ders_kodu']) ?></strong><br><small><?= e($k['ders_adi']) ?></small></td>
                    <td><?= (int)$k['akts'] ?></td>
                    <?php foreach (['vize', 'odev', 'final', 'butunleme'] as $alan): ?>
                        <td><input type="number" name="notlar[<?= $id ?>][<?= $alan ?>]" data-alan="<?= $alan ?>"
                                   value="<?= $k[$alan] === null ? '' : e($k[$alan] + 0) ?>" min="0" max="100" step="0.01" class="not-girdi"></td>
                    <?php endforeach; ?>
                    <td><input type="number" data-alan="beklenen" min="0" max="100" step="1" class="not-girdi beklenen" placeholder="?"></td>
                    <td data-sonuc="basari"><?= notGoster($k['basari']) ?></td>
                    <td data-sonuc="harf"><?= $k['harf'] ? '<span class="harf harf-' . e($k['harf']) . '">' . e($k['harf']) . '</span>' : '–' ?></td>
                    <td data-sonuc="durum"><?= e($durum) ?></td>
                    <td data-sonuc="gereken">
                        <?php
                        $gereken = ($k['final'] === null && $k['butunleme'] === null) ? gerekenFinaller($k['vize'], $k['odev']) : null;
                        if ($gereken) {
                            foreach ($gereken as $harf => $deger) {
                                echo '<span class="gereken">' . e($harf) . ': ' . ($deger === null ? '✕' : $deger) . '</span> ';
                            }
                        } else {
                            echo '–';
                        }
                        ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <div class="form-alt">
        <button type="submit" class="dugme">Notları Kaydet</button>
        <span class="ipucu">✕: o harf notu artık mümkün değil. DC, dönem ortalaması 2,50 ve üzerindeyse geçer sayılır.</span>
    </div>
</form>
<?php endif; ?>

<details class="kart">
    <summary>Harf notu tablosu (NEÜ Yönetmeliği)</summary>
    <table class="tablo tablo-kucuk">
        <thead><tr><th>Puan</th><th>Harf</th><th>Katsayı</th><th>Durum</th></tr></thead>
        <tbody>
        <?php $ust = 100; foreach (HARF_TABLOSU as $s): ?>
            <tr>
                <td><?= $s[0] ?>–<?= $ust ?></td>
                <td><span class="harf harf-<?= $s[1] ?>"><?= $s[1] ?></span></td>
                <td><?= number_format($s[2], 2, ',', '') ?></td>
                <td><?= $s[1] === 'DC' ? 'ANO ≥ 2,50 ise geçer' : ($s[0] >= 60 ? 'Geçer' : 'Başarısız') ?></td>
            </tr>
        <?php $ust = $s[0] - 1; endforeach; ?>
        </tbody>
    </table>
</details>

<script>window.NOT_KURALLARI = <?= json_encode($kurallar) ?>;</script>
<?php require 'footer.php'; ?>
