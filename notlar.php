<?php
require 'config.php';
girisGerekli();
$kid = kullaniciId();

$kayitlar = kayitlariGetir($db, $kid);
$donemler = array_unique(array_column($kayitlar, 'donem'));
usort($donemler, function ($a, $b) { return donemAnahtari($b) - donemAnahtari($a); });
$seciliDonem = $_GET['donem'] ?? ($donemler[0] ?? varsayilanDonem());

// Oranı düzenlenen ders kaydı (yalnızca kullanıcının kendi kaydı)
$oranKaydi = null;
$oranId = (int)($_POST['kayit_id'] ?? $_GET['oran'] ?? 0);
foreach ($kayitlar as $k) {
    if ((int)$k['kayit_id'] === $oranId) {
        $oranKaydi = $k;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['islem'] ?? '') === 'oran') {
    csrfKontrol();
    $donemAdresi = 'notlar.php?donem=' . urlencode($_POST['donem'] ?? $seciliDonem);
    if (!$oranKaydi) {
        mesaj('Ders kaydı bulunamadı.', 'hata');
        yonlendir($donemAdresi);
    }
    if (isset($_POST['varsayilan'])) {
        $yeni = VARSAYILAN_AGIRLIK;
    } else {
        $yeni = [];
        foreach (['vize', 'odev', 'final'] as $alan) {
            $yeni[$alan] = notDegeri($_POST['agirlik_' . $alan] ?? '');
        }
        $hata = agirlikHatasi($yeni['vize'], $yeni['odev'], $yeni['final']);
        if ($hata) {
            mesaj($hata, 'hata');
            yonlendir($donemAdresi . '&oran=' . $oranId . '#oran-formu');
        }
    }
    $db->prepare('UPDATE ogrenci_dersler SET agirlik_vize = ?, agirlik_odev = ?, agirlik_final = ? WHERE id = ? AND kullanici_id = ?')
       ->execute([$yeni['vize'], $yeni['odev'], $yeni['final'], $oranId, $kid]);
    mesaj($oranKaydi['ders_kodu'] . ' için oranlar ' . agirlikGoster($yeni) . ' olarak kaydedildi.');
    yonlendir($donemAdresi);
}

// Senaryolar: finali girilmemiş dersler için kaydedilmiş "beklenen final" takımları.
// Gerçek notları değiştirmez; yalnızca tahmini ortalamaları hesaplamak içindir.
const SENARYO_SINIRI = 10; // dönem başına

$islem = $_POST['islem'] ?? '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($islem === 'senaryo_kaydet' || $islem === 'senaryo_sil')) {
    csrfKontrol();
    $donem = (string)($_POST['donem'] ?? '');
    $donemAdresi = 'notlar.php?donem=' . urlencode($donem);

    if ($islem === 'senaryo_sil') {
        $s = $db->prepare('DELETE FROM senaryolar WHERE id = ? AND kullanici_id = ?');
        $s->execute([(int)($_POST['senaryo_id'] ?? 0), $kid]);
        mesaj($s->rowCount() ? 'Senaryo silindi.' : 'Senaryo bulunamadı.', $s->rowCount() ? 'basari' : 'hata');
        yonlendir($donemAdresi);
    }

    $ad = trim(preg_replace('/\s+/u', ' ', (string)($_POST['ad'] ?? '')));
    $gelen = json_decode((string)($_POST['degerler'] ?? ''), true);
    // Yalnızca bu dönemde kullanıcıya ait, finali girilmemiş ders kayıtları kabul edilir
    $uygun = [];
    foreach ($kayitlar as $k) {
        if ($k['donem'] === $donem && finalBekliyor($k)) {
            $uygun[(int)$k['kayit_id']] = true;
        }
    }
    $degerler = [];
    foreach (is_array($gelen) ? $gelen : [] as $kayitId => $deger) {
        $v = notDegeri((string)$deger);
        if (isset($uygun[(int)$kayitId]) && $v !== null && $v !== false) {
            $degerler[(int)$kayitId] = $v;
        }
    }

    $hata = null;
    if ($ad === '' || mb_strlen($ad) > 60) {
        $hata = 'Senaryo adı 1-60 karakter olmalı.';
    } elseif (!$degerler) {
        $hata = 'Kaydetmek için en az bir dersin Beklenen kutusuna 0-100 arası bir not yaz.';
    }
    if (!$hata) {
        $s = $db->prepare('SELECT id FROM senaryolar WHERE kullanici_id = ? AND donem = ? AND ad = ?');
        $s->execute([$kid, $donem, $ad]);
        $senaryoId = $s->fetchColumn();
        if (!$senaryoId) {
            $s = $db->prepare('SELECT COUNT(*) FROM senaryolar WHERE kullanici_id = ? AND donem = ?');
            $s->execute([$kid, $donem]);
            if ($s->fetchColumn() >= SENARYO_SINIRI) {
                $hata = 'Bir dönem için en fazla ' . SENARYO_SINIRI . ' senaryo kaydedilebilir. Önce birini sil.';
            }
        }
    }
    if ($hata) {
        mesaj($hata, 'hata');
        yonlendir($donemAdresi . '#senaryolar');
    }

    $db->beginTransaction();
    if ($senaryoId) {
        $db->prepare('DELETE FROM senaryo_notlari WHERE senaryo_id = ?')->execute([$senaryoId]);
    } else {
        $db->prepare('INSERT INTO senaryolar (kullanici_id, donem, ad) VALUES (?, ?, ?)')->execute([$kid, $donem, $ad]);
        $senaryoId = $db->lastInsertId();
    }
    $ekle = $db->prepare('INSERT INTO senaryo_notlari (senaryo_id, ogrenci_ders_id, final) VALUES (?, ?, ?)');
    foreach ($degerler as $kayitId => $v) {
        $ekle->execute([$senaryoId, $kayitId, $v]);
    }
    $db->commit();
    mesaj('"' . $ad . '" senaryosu ' . count($degerler) . ' dersle kaydedildi.');
    yonlendir($donemAdresi . '&senaryo=' . $senaryoId . '#senaryolar');
}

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

// Tahmini AGNO için: diğer dönemlerde notu olan her dersin son denemesi (dönem anahtarıyla).
// Sayfa, bu dönemin dersine not ya da beklenen girilmişse ve daha sonra alınmamışsa onu kullanır;
// girilmemişse diğer dönemdeki not sayılmaya devam eder (AGNO'da son alınan not geçerlidir).
$digerSon = [];
foreach ($kayitlar as $k) {
    if ($k['katsayi'] === null || $k['donem'] === $seciliDonem) {
        continue;
    }
    if (!isset($digerSon[$k['ders_id']]) || donemAnahtari($k['donem']) > donemAnahtari($digerSon[$k['ders_id']]['donem'])) {
        $digerSon[$k['ders_id']] = $k;
    }
}
$digerDersler = [];
foreach ($digerSon as $dersId => $k) {
    $digerDersler[$dersId] = ['carpan' => $k['carpan'], 'katsayi' => $k['katsayi'], 'anahtar' => donemAnahtari($k['donem'])];
}

// Bu dönemin senaryoları (yüklenince Beklenen kutularını doldurur)
$s = $db->prepare('SELECT s.id, s.ad, sn.ogrenci_ders_id, sn.final
                   FROM senaryolar s LEFT JOIN senaryo_notlari sn ON sn.senaryo_id = s.id
                   WHERE s.kullanici_id = ? AND s.donem = ? ORDER BY s.ad');
$s->execute([$kid, $seciliDonem]);
$senaryolar = [];
foreach ($s->fetchAll() as $r) {
    $senaryolar[$r['id']]['id'] = (int)$r['id'];
    $senaryolar[$r['id']]['ad'] = $r['ad'];
    $senaryolar[$r['id']]['degerler'] = $senaryolar[$r['id']]['degerler'] ?? new stdClass();
    if ($r['ogrenci_ders_id'] !== null) {
        $senaryolar[$r['id']]['degerler']->{$r['ogrenci_ders_id']} = (float)$r['final'];
    }
}
$senaryolar = array_values($senaryolar);
$finalsizDers = count(array_filter($donemKayitlari, 'finalBekliyor'));

$kurallar = [
    'harfler'   => HARF_TABLOSU,
    'dcSinir'   => DC_ANO_SINIRI,
    'digerDersler' => (object)$digerDersler,
    'donemAnahtari' => donemAnahtari($seciliDonem),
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
<?php $krediEksik = array_unique(array_column(array_filter($kayitlar, function ($k) { return $k['kredi_eksik']; }), 'ders_kodu')); ?>
<?php if ($krediEksik): ?>
    <div class="uyari uyari-dikkat">
        Ortalaman krediyle hesaplanıyor ama <?= count($krediEksik) ?> dersin kredisi bilinmiyor (<?= e(implode(', ', array_slice($krediEksik, 0, 6))) ?><?= count($krediEksik) > 6 ? '…' : '' ?>);
        bu derslerde AKTS kullanıldı, ortalama OBS'dekinden farklı çıkabilir. Transkripti aktar ya da
        <a href="dersler.php?donem=tumu">Dersler</a> sayfasından kredisini gir.
    </div>
<?php endif; ?>
<form method="post" class="kart" id="not-formu">
    <?= csrfAlan() ?>
    <input type="hidden" name="donem" value="<?= e($seciliDonem) ?>">
    <p class="ipucu">
        Başarı notu varsayılan olarak Vize × %37,5 + Ödev × %12,5 + Final × %50 ile hesaplanır; oranı farklı olan dersin
        altındaki <strong>Oran</strong> bağlantısından kendi oranını girebilirsin. Bütünleme notu girilirse finalin yerine geçer.
        Finali henüz olmayan dersler için <strong>Beklenen</strong> sütununa tahmini notunu yazarak ortalamanın nasıl değişeceğini görebilirsin.
        Bu sütun kaydedilmez.
    </p>
    <div class="tablo-kap">
        <table class="tablo not-tablosu">
            <thead>
            <tr>
                <th>Ders</th><th><?= ortalamaTuru($db, $kid) === 'akts' ? 'AKTS' : 'Kredi' ?></th><th>Vize</th><th>Ödev</th><th>Final</th><th>Büt.</th>
                <th>Beklenen</th><th>Başarı</th><th>Harf</th><th>Durum</th><th>Finalden gereken</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($donemKayitlari as $k):
                $durum = $k['harf'] ? dersDurumu($k['harf'], $donemTamam ? $ano : null) : '–';
                $id = (int)$k['kayit_id'];
            ?>
                <tr data-not-satiri data-carpan="<?= $k['carpan'] ?>" data-kayit-id="<?= $id ?>" data-ders-id="<?= (int)$k['ders_id'] ?>"
                    <?php if ($k['transkript']): ?>data-transkript-harf="<?= e($k['harf']) ?>" data-transkript-katsayi="<?= $k['katsayi'] ?>"<?php endif; ?>
                    data-agirlik-vize="<?= $k['agirlik']['vize'] ?>" data-agirlik-odev="<?= $k['agirlik']['odev'] ?>" data-agirlik-final="<?= $k['agirlik']['final'] ?>">
                    <td><strong><?= e($k['ders_kodu']) ?></strong><br><small><?= e($k['ders_adi']) ?></small>
                        <?php if (!$k['transkript']): ?>
                        <br><a href="notlar.php?donem=<?= e(urlencode($seciliDonem)) ?>&amp;oran=<?= $id ?>#oran-formu"
                               class="oran<?= varsayilanAgirlikMi($k['agirlik']) ? '' : ' oran-ozel' ?>"
                               title="Vize / Ödev / Final oranları">Oran: <?= agirlikGoster($k['agirlik']) ?></a>
                        <?php endif; ?></td>
                    <td><?= e(krediGoster($k['carpan'])) ?><?php if ($k['kredi_eksik']): ?><small class="soluk" title="Kredisi bilinmiyor, AKTS kullanıldı"> (AKTS)</small><?php endif; ?></td>
                    <?php if ($k['transkript']): ?>
                        <td colspan="5" class="transkript-notu">Transkriptten aktarıldı (resmi not). Değiştirmek için transkripti yeniden aktar.</td>
                    <?php else: ?>
                    <?php foreach (['vize', 'odev', 'final', 'butunleme'] as $alan): ?>
                        <td><input type="number" name="notlar[<?= $id ?>][<?= $alan ?>]" data-alan="<?= $alan ?>"
                                   value="<?= $k[$alan] === null ? '' : e($k[$alan] + 0) ?>" min="0" max="100" step="0.01" class="not-girdi"></td>
                    <?php endforeach; ?>
                    <td><input type="number" data-alan="beklenen" min="0" max="100" step="1" class="not-girdi beklenen" placeholder="?"></td>
                    <?php endif; ?>
                    <td data-sonuc="basari"><?= notGoster($k['basari']) ?></td>
                    <td data-sonuc="harf"><?= $k['harf'] ? '<span class="harf harf-' . e($k['harf']) . '">' . e($k['harf']) . '</span>' : '–' ?></td>
                    <td data-sonuc="durum"><?= e($durum) ?></td>
                    <td data-sonuc="gereken">
                        <?php
                        $gereken = finalBekliyor($k) ? gerekenFinaller($k['vize'], $k['odev'], $k['agirlik']) : null;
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

<?php if ($finalsizDers): ?>
<section class="kart" id="senaryolar" data-senaryolar>
    <h2>Senaryolar</h2>
    <p class="ipucu" style="margin-top:0">Finali henüz girilmemiş <?= $finalsizDers ?> ders için <strong>Beklenen</strong> kutularını doldurup ortalamanın nasıl değişeceğini dene.
        Senaryolar gerçek notlarını değiştirmez.</p>

    <div class="senaryo-satir">
        <span class="senaryo-etiket">Hızlı doldur</span>
        <?php foreach ([50, 60, 70, 80, 90] as $n): ?>
            <button type="button" class="dugme dugme-ikincil dugme-kucuk" data-hizli-not="<?= $n ?>">Hepsi <?= $n ?></button>
        <?php endforeach; ?>
        <button type="button" class="dugme dugme-ikincil dugme-kucuk" data-hizli-not="">Temizle</button>
    </div>

    <div class="senaryo-satir">
        <span class="senaryo-etiket">Hedef</span>
        <select data-hedef-tur aria-label="Hedef ortalama türü">
            <option value="ano">Dönem ortalaması (ANO)</option>
            <option value="agno">Genel ortalama (AGNO)</option>
        </select>
        <span>en az</span>
        <input type="number" data-hedef-deger min="0" max="4" step="0.01" value="3.00" class="girdi-kisa" aria-label="Hedef ortalama">
        <button type="button" class="dugme dugme-ikincil dugme-kucuk" data-hedef-hesapla>Gereken finali bul</button>
    </div>
    <p class="ipucu" data-hedef-sonuc></p>

    <div class="senaryo-satir">
        <span class="senaryo-etiket">Kayıtlı</span>
        <?php if ($senaryolar): ?>
            <select data-senaryo-sec aria-label="Kayıtlı senaryo">
                <option value="">Senaryo seç…</option>
                <?php foreach ($senaryolar as $sn): ?>
                    <option value="<?= $sn['id'] ?>" <?= (int)($_GET['senaryo'] ?? 0) === $sn['id'] ? 'selected' : '' ?>><?= e($sn['ad']) ?></option>
                <?php endforeach; ?>
            </select>
            <form method="post" data-onay="Seçili senaryo silinsin mi?" data-senaryo-sil-formu hidden>
                <?= csrfAlan() ?>
                <input type="hidden" name="islem" value="senaryo_sil">
                <input type="hidden" name="donem" value="<?= e($seciliDonem) ?>">
                <input type="hidden" name="senaryo_id" value="">
                <button type="submit" class="dugme dugme-tehlike dugme-kucuk">Sil</button>
            </form>
        <?php else: ?>
            <span class="soluk">Henüz kayıtlı senaryo yok.</span>
        <?php endif; ?>
    </div>

    <form method="post" class="senaryo-satir" data-senaryo-kaydet-formu>
        <?= csrfAlan() ?>
        <input type="hidden" name="islem" value="senaryo_kaydet">
        <input type="hidden" name="donem" value="<?= e($seciliDonem) ?>">
        <input type="hidden" name="degerler" value="">
        <span class="senaryo-etiket">Kaydet</span>
        <input type="text" name="ad" maxlength="60" required placeholder="Senaryo adı, ör. İyimser" aria-label="Senaryo adı">
        <button type="submit" class="dugme dugme-kucuk">Beklenenleri senaryo olarak kaydet</button>
    </form>
    <p class="ipucu">Aynı adla kaydedersen o senaryo güncellenir. Bir dönemde en fazla <?= SENARYO_SINIRI ?> senaryo tutulur.</p>
</section>
<script>window.NOT_SENARYOLARI = <?= json_encode($senaryolar, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;</script>
<?php endif; ?>
<?php endif; ?>

<?php if ($oranKaydi && $oranKaydi['donem'] === $seciliDonem): $a = $oranKaydi['agirlik']; ?>
<section class="kart" id="oran-formu">
    <h2><?= e($oranKaydi['ders_kodu']) ?> için not oranları</h2>
    <p class="ipucu" style="margin-top:0">Bu oranlar yalnızca senin bu dönemki kaydın için geçerlidir; dersi alan diğer öğrencileri etkilemez.
        Oranı 0 olan not (ör. ödevi olmayan ders) hesaba katılmaz.</p>
    <form method="post" class="form form-dar" data-oran-formu>
        <?= csrfAlan() ?>
        <input type="hidden" name="islem" value="oran">
        <input type="hidden" name="kayit_id" value="<?= (int)$oranKaydi['kayit_id'] ?>">
        <input type="hidden" name="donem" value="<?= e($seciliDonem) ?>">
        <label>Hazır seçenek
            <select data-hazir-oran>
                <option value="">Özel</option>
                <?php foreach (HAZIR_AGIRLIKLAR as $ad => $h): ?>
                    <option value="<?= implode(',', $h) ?>" <?= abs($h[0] - $a['vize']) < 0.001 && abs($h[1] - $a['odev']) < 0.001 ? 'selected' : '' ?>><?= e($ad) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <div class="oran-girdiler">
            <?php foreach (['vize' => 'Vize %', 'odev' => 'Ödev %', 'final' => 'Final %'] as $alan => $etiket): ?>
                <label><?= $etiket ?>
                    <input type="number" name="agirlik_<?= $alan ?>" value="<?= e($a[$alan] + 0) ?>" min="<?= $alan === 'final' ? '1' : '0' ?>" max="100" step="0.5" required>
                </label>
            <?php endforeach; ?>
        </div>
        <p class="ipucu" data-oran-toplam></p>
        <div class="islemler" style="justify-content:flex-start">
            <button type="submit" class="dugme">Oranları Kaydet</button>
            <?php if (!varsayilanAgirlikMi($a)): ?>
                <button type="submit" name="varsayilan" value="1" class="dugme dugme-ikincil" formnovalidate>Varsayılana döndür</button>
            <?php endif; ?>
            <a href="notlar.php?donem=<?= e(urlencode($seciliDonem)) ?>" class="dugme dugme-ikincil">Vazgeç</a>
        </div>
    </form>
</section>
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
