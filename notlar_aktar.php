<?php
require 'config.php';
require 'obs.php';
girisGerekli();
$kid = kullaniciId();

const AKTARMA_EN_FAZLA_DERS = 60;
const NOT_ALANLARI = ['vize' => 'Vize', 'odev' => 'Ödev', 'final' => 'Final', 'butunleme' => 'Büt.'];

// Önizleme satırına havuzdaki ders ve öğrencinin o dönemdeki mevcut kaydı bilgisini ekler
function satirZenginlestir(PDO $db, $kid, $donem, array $satir)
{
    $s = $db->prepare('SELECT id, ders_adi, akts, kredi FROM dersler WHERE ders_kodu = ?');
    $s->execute([$satir['kod']]);
    $satir['havuz'] = $s->fetch() ?: null;
    $satir['mevcut'] = null;
    if ($satir['havuz']) {
        $s = $db->prepare('SELECT od.id, od.agirlik_vize, od.agirlik_odev, od.agirlik_final,
                                  n.vize, n.odev, n.final, n.butunleme, n.transkript_ort, n.transkript_harf
                           FROM ogrenci_dersler od LEFT JOIN notlar n ON n.ogrenci_ders_id = od.id
                           WHERE od.kullanici_id = ? AND od.ders_id = ? AND od.donem = ?');
        $s->execute([$kid, $satir['havuz']['id'], $donem]);
        $satir['mevcut'] = $s->fetch() ?: null;
    }
    return $satir;
}

// Mevcut kaydın şu anki harfi (transkript notu ya da vize/finalden hesaplanan); yoksa null
function mevcutHarf($mevcut)
{
    if (!$mevcut) {
        return null;
    }
    $k = $mevcut;
    foreach (['vize', 'odev', 'final', 'butunleme'] as $alan) {
        $k[$alan] = ($k[$alan] === null) ? null : (float)$k[$alan];
    }
    $k['agirlik'] = ['vize' => (float)$k['agirlik_vize'], 'odev' => (float)$k['agirlik_odev'],
                     'final' => (float)$k['agirlik_final']];
    return notSonucu($k)['harf'];
}

$adim = 'yapistir'; // yapistir -> onizle
$tur = 'ozet';      // ozet: Özet Not Durumu, transkript: Transkript
$metin = '';
$donem = varsayilanDonem();
$satirlar = [];
$uyarilar = [];
$hatalar = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfKontrol();
    $islem = $_POST['islem'] ?? '';

    if ($islem === 'onizle') {
        $metin = (string)($_POST['metin'] ?? '');
        if (obsTranskriptMi($metin)) {
            // --- Transkript: her ders kendi dönemiyle, AKTS ve kesin notuyla gelir
            $tur = 'transkript';
            $sonuc = obsTranskriptAyristir($metin);
            $uyarilar = $sonuc['uyarilar'];
            $dersler = $sonuc['dersler'];
            usort($dersler, function ($a, $b) {
                return donemAnahtari($a['donem']) - donemAnahtari($b['donem']) ?: strcmp($a['kod'], $b['kod']);
            });
            if (!$dersler) {
                $hatalar[] = 'Transkriptte ders bulunamadı. Tabloyu dönem başlıkları ve "Ders Kodu" satırıyla birlikte kopyalayın.';
            } elseif (count($dersler) > AKTARMA_EN_FAZLA_DERS) {
                $hatalar[] = 'Bir seferde en fazla ' . AKTARMA_EN_FAZLA_DERS . ' ders aktarılabilir; transkripti parça parça yapıştırın.';
            } else {
                foreach ($dersler as $d) {
                    $satir = ['sec' => true, 'kod' => $d['kod'], 'ad' => $d['ad'], 'donem' => $d['donem'],
                              'akts' => $d['akts'] === null ? '' : (string)$d['akts'],
                              'kredi' => $d['kredi'] === null ? '' : krediGoster($d['kredi']),
                              'ort' => $d['ort'] === null ? '' : notGoster($d['ort']),
                              'harf' => (string)$d['harf'], 'aciklama' => ''];
                    $satir = satirZenginlestir($db, $kid, $d['donem'], $satir);
                    $not = [];
                    if (!in_array($d['donem'], donemSecenekleri(), true)) {
                        $satir['sec'] = false;
                        $not[] = 'Dönem (' . $d['donem'] . ') sitedeki listede yok, aktarılamaz.';
                    }
                    if ($d['harf'] === null) {
                        $not[] = 'Not henüz kesinleşmemiş; ders notsuz eklenir.';
                    } elseif (transkriptKatsayisi($d['harf']) === null) {
                        $satir['sec'] = false;
                        $not[] = $d['harf'] . ' harfi ortalamaya girmiyor; ders varsayılan olarak seçilmedi.';
                    }
                    if ($satir['havuz'] && $d['akts'] !== null && (int)$satir['havuz']['akts'] !== $d['akts']) {
                        $not[] = 'Havuzda AKTS ' . (int)$satir['havuz']['akts'] . ', transkriptte ' . $d['akts']
                               . '. Havuzdaki kullanılır; yalnızca yönetici değiştirebilir.';
                    }
                    $havuzKredi = $satir['havuz']['kredi'] ?? null;
                    if ($havuzKredi !== null && $d['kredi'] !== null && (float)$havuzKredi !== $d['kredi']) {
                        $not[] = 'Havuzda kredi ' . krediGoster($havuzKredi) . ', transkriptte ' . krediGoster($d['kredi'])
                               . '. Havuzdaki kullanılır; yalnızca yönetici değiştirebilir.';
                    }
                    $eskiHarf = mevcutHarf($satir['mevcut']);
                    if ($eskiHarf !== null && $d['harf'] !== null && $eskiHarf !== $d['harf']) {
                        $not[] = 'Sitedeki harf ' . $eskiHarf . ', transkriptte ' . $d['harf'] . '. Transkript geçerli olur.';
                    }
                    $satir['aciklama'] = implode(' ', $not);
                    $satirlar[] = $satir;
                }
                $adim = 'onizle';
            }
        } else {
            // --- Özet Not Durumu: vize, ödev, final notları; tek dönem
            $sonuc = obsAyristir($metin);
            $uyarilar = $sonuc['uyarilar'];
            if (!$sonuc['dersler']) {
                $hatalar[] = 'Yapıştırılan metinde ders bulunamadı. OBS\'deki "Özet Not Durumu" tablosunu ders başlıklarıyla ya da transkripti sütun başlıklarıyla birlikte kopyalayın.';
            } elseif (count($sonuc['dersler']) > AKTARMA_EN_FAZLA_DERS) {
                $hatalar[] = 'Bir seferde en fazla ' . AKTARMA_EN_FAZLA_DERS . ' ders aktarılabilir.';
            } else {
                if ($sonuc['donem'] && in_array($sonuc['donem'], donemSecenekleri(), true)) {
                    $donem = $sonuc['donem'];
                } elseif ($sonuc['donem']) {
                    $uyarilar[] = 'Metindeki dönem (' . $sonuc['donem'] . ') listede yok; lütfen dönemi seçin.';
                } else {
                    $uyarilar[] = 'Metinde dönem bulunamadı; lütfen dönemi seçin.';
                }
                foreach ($sonuc['dersler'] as $d) {
                    $satir = ['sec' => true, 'kod' => $d['kod'], 'ad' => $d['ad'], 'akts' => '',
                              'aciklama' => implode(' ', $d['notlar'])];
                    foreach (array_keys(NOT_ALANLARI) as $alan) {
                        $satir[$alan] = $d[$alan] === null ? '' : notGoster($d[$alan]);
                    }
                    $satirlar[] = satirZenginlestir($db, $kid, $donem, $satir);
                }
                $adim = 'onizle';
            }
        }
    }

    if ($islem === 'kaydet') {
        $tur = (($_POST['tur'] ?? '') === 'transkript') ? 'transkript' : 'ozet';
        if ($tur === 'ozet') {
            $donem = $_POST['donem'] ?? '';
            if (!in_array($donem, donemSecenekleri(), true)) {
                $hatalar[] = 'Geçerli bir dönem seçin.';
                $donem = varsayilanDonem();
            }
        }
        foreach (array_slice((array)($_POST['satir'] ?? []), 0, AKTARMA_EN_FAZLA_DERS) as $g) {
            $satir = ['sec' => !empty($g['sec']), 'kod' => obsKodNormalize((string)($g['kod'] ?? '')),
                      'ad' => trim((string)($g['ad'] ?? '')), 'akts' => trim((string)($g['akts'] ?? '')),
                      'aciklama' => (string)($g['aciklama'] ?? '')];
            if ($tur === 'transkript') {
                $satir['kredi'] = trim((string)($g['kredi'] ?? ''));
                $satir['donem'] = (string)($g['donem'] ?? '');
                $satir['ort'] = trim((string)($g['ort'] ?? ''));
                $satir['harf'] = mb_strtoupper(trim((string)($g['harf'] ?? '')), 'UTF-8');
            } else {
                $satir['donem'] = $donem;
                foreach (array_keys(NOT_ALANLARI) as $alan) {
                    $satir[$alan] = trim((string)($g[$alan] ?? ''));
                }
            }
            $satirlar[] = satirZenginlestir($db, $kid, $satir['donem'], $satir);
        }

        // Önce tüm seçili satırları doğrula; hata varsa hiçbir şey kaydedilmez
        $kaydedilecek = [];
        $gorulen = [];
        $yeniDersAkts = []; // aynı yeni ders iki dönemde geçerse (tekrar) tek kez eklenir
        foreach ($satirlar as $i => $satir) {
            if (!$satir['sec']) {
                continue;
            }
            $kod = $satir['kod'] !== '' ? $satir['kod'] : 'Satır ' . ($i + 1);
            if (!preg_match('/^[A-Z0-9]{2,20}$/', $satir['kod'])) {
                $hatalar[] = $kod . ': ders kodu geçersiz.';
            }
            if (!in_array($satir['donem'], donemSecenekleri(), true)) {
                $hatalar[] = $kod . ': dönem geçersiz.';
            }
            $anahtar = $satir['kod'] . '|' . $satir['donem'];
            if (isset($gorulen[$anahtar])) {
                $hatalar[] = $kod . ': aynı ders aynı dönemde birden fazla seçili, birinin işaretini kaldırın.';
            }
            $gorulen[$anahtar] = true;
            if (!$satir['havuz']) {
                $akts = (int)$satir['akts'];
                if ($satir['ad'] === '' || mb_strlen($satir['ad']) > 150) {
                    $hatalar[] = $kod . ': ders adı boş olamaz.';
                }
                if ((string)$akts !== $satir['akts'] || $akts < 1 || $akts > 30) {
                    $hatalar[] = $kod . ': yeni ders için AKTS (1-30) girin.';
                } elseif (isset($yeniDersAkts[$satir['kod']]) && $yeniDersAkts[$satir['kod']] !== $akts) {
                    $hatalar[] = $kod . ': aynı yeni ders için farklı AKTS girilmiş.';
                }
                $yeniDersAkts[$satir['kod']] = $akts;
            }
            $notlar = [];
            if ($tur === 'transkript') {
                $kredi = krediDegeri($satir['kredi']);
                if ($kredi === false) {
                    $hatalar[] = $kod . ': kredi 0,5-30 arasında olmalı ya da boş bırakılmalı.';
                }
                $ort = notDegeri($satir['ort']);
                if ($ort === false) {
                    $hatalar[] = $kod . ': başarı notu 0-100 arasında olmalı.';
                }
                if ($satir['harf'] !== '' && transkriptKatsayisi($satir['harf']) === null) {
                    $hatalar[] = $kod . ': "' . $satir['harf'] . '" harfi aktarılamaz (AA-FF ya da DZ olmalı); işaretini kaldırın.';
                }
                if ($satir['harf'] === '' && $ort !== null && $ort !== false) {
                    $hatalar[] = $kod . ': başarı notu girildiyse harf de girilmeli.';
                }
                $notlar = ['ort' => $ort, 'harf' => $satir['harf'] === '' ? null : $satir['harf'],
                           'kredi' => $kredi === false ? null : $kredi];
            } else {
                foreach (NOT_ALANLARI as $alan => $etiket) {
                    $v = notDegeri($satir[$alan]);
                    if ($v === false) {
                        $hatalar[] = $kod . ': ' . $etiket . ' notu 0-100 arasında olmalı.';
                    }
                    $notlar[$alan] = $v;
                }
            }
            $kaydedilecek[] = ['satir' => $satir, 'notlar' => $notlar];
        }
        if (!$kaydedilecek && !$hatalar) {
            $hatalar[] = 'Aktarmak için en az bir ders seçin.';
        }

        if (!$hatalar) {
            $yeniDers = 0;
            $yeniKayit = 0;
            $olusan = []; // bu aktarmada havuza eklenen dersler: kod => id
            $sonDonem = null;
            $db->beginTransaction();
            foreach ($kaydedilecek as $k) {
                $satir = $k['satir'];
                $dersId = $satir['havuz']['id'] ?? ($olusan[$satir['kod']] ?? null);
                if (!$dersId) {
                    $db->prepare('INSERT INTO dersler (ders_kodu, ders_adi, akts, kredi) VALUES (?, ?, ?, ?)')
                       ->execute([$satir['kod'], $satir['ad'], (int)$satir['akts'], $k['notlar']['kredi'] ?? null]);
                    $dersId = $olusan[$satir['kod']] = $db->lastInsertId();
                    $yeniDers++;
                } elseif (($k['notlar']['kredi'] ?? null) !== null) {
                    // Havuzdaki dersin kredisi bilinmiyorsa transkriptteki yazılır (bilineni değiştirmez)
                    $db->prepare('UPDATE dersler SET kredi = ? WHERE id = ? AND kredi IS NULL')
                       ->execute([$k['notlar']['kredi'], $dersId]);
                }
                $kayitId = $satir['mevcut']['id'] ?? null;
                if (!$kayitId) {
                    $db->prepare('INSERT INTO ogrenci_dersler (kullanici_id, ders_id, donem) VALUES (?, ?, ?)')
                       ->execute([$kid, $dersId, $satir['donem']]);
                    $kayitId = $db->lastInsertId();
                    $yeniKayit++;
                }
                if ($tur === 'transkript') {
                    // Kesinleşmemiş ders yalnızca eklenir; kesin not varsa transkript alanlarına yazılır
                    if ($k['notlar']['harf'] !== null) {
                        $db->prepare('INSERT INTO notlar (ogrenci_ders_id, transkript_ort, transkript_harf) VALUES (?, ?, ?)
                                      ON DUPLICATE KEY UPDATE transkript_ort = VALUES(transkript_ort), transkript_harf = VALUES(transkript_harf)')
                           ->execute([$kayitId, $k['notlar']['ort'], $k['notlar']['harf']]);
                    }
                } else {
                    // Boş bırakılan notlar mevcut değeri silmez (COALESCE)
                    $db->prepare('INSERT INTO notlar (ogrenci_ders_id, vize, odev, final, butunleme) VALUES (?, ?, ?, ?, ?)
                                  ON DUPLICATE KEY UPDATE vize = COALESCE(VALUES(vize), vize), odev = COALESCE(VALUES(odev), odev),
                                                          final = COALESCE(VALUES(final), final), butunleme = COALESCE(VALUES(butunleme), butunleme)')
                       ->execute([$kayitId, $k['notlar']['vize'], $k['notlar']['odev'], $k['notlar']['final'], $k['notlar']['butunleme']]);
                }
                if ($sonDonem === null || donemAnahtari($satir['donem']) > donemAnahtari($sonDonem)) {
                    $sonDonem = $satir['donem'];
                }
            }
            $db->commit();
            mesaj(count($kaydedilecek) . ' ders aktarıldı'
                . ($yeniKayit ? ", $yeniKayit ders döneme eklendi" : '')
                . ($yeniDers ? ", $yeniDers yeni ders havuza eklendi" : '') . '.');
            yonlendir('notlar.php?donem=' . urlencode($sonDonem));
        }
        $adim = 'onizle';
    }
}

$sayfaBasligi = 'OBS\'den Not Aktar';
require 'header.php';
?>
<div class="sayfa-baslik">
    <h1>OBS'den Not Aktar</h1>
    <a href="notlar.php" class="dugme dugme-ikincil">Notlara dön</a>
</div>

<?php if ($hatalar): ?>
    <div class="uyari uyari-hata">
        <?php foreach ($hatalar as $h): ?><div><?= e($h) ?></div><?php endforeach; ?>
    </div>
<?php endif; ?>
<?php if ($uyarilar): ?>
    <div class="uyari uyari-dikkat">
        <?php foreach ($uyarilar as $u): ?><div><?= e($u) ?></div><?php endforeach; ?>
    </div>
<?php endif; ?>

<?php if ($adim === 'yapistir'): ?>
<section class="kart">
    <h2>1. Notlarını yapıştır</h2>
    <p>İki OBS sayfasından birini yapıştırabilirsin; site hangisi olduğunu kendisi anlar:</p>
    <ul class="adimlar">
        <li><strong>Transkript:</strong> geçmiş dönemlerin kesin notları ve derslerin AKTS'leri. Önce bunu aktarırsan sonraki aktarmalarda AKTS yazman gerekmez.</li>
        <li><strong>Özet Not Durumu:</strong> bu dönemin vize, ödev ve final notları.</li>
    </ul>
    <ol class="adimlar">
        <li>OBS'de sayfayı aç, tabloyu başlıklarıyla birlikte fareyle seç ve kopyala (Ctrl+C).</li>
        <li>Aşağıdaki kutuya yapıştır (Ctrl+V) ve <strong>Önizle</strong>'ye bas. Hiçbir şey sen onaylamadan kaydedilmez.</li>
    </ol>
    <form method="post" class="form">
        <?= csrfAlan() ?>
        <input type="hidden" name="islem" value="onizle">
        <textarea name="metin" rows="14" required placeholder="2026-2027 Güz&#10;BIL203(1) - NESNE YÖNELİMLİ PROGRAMLAMA | Ort: - Not: - ...&#10;Vize    70    01.12.2026    52.10&#10;Kısa Snv    --    --    --"><?= e($metin) ?></textarea>
        <button type="submit" class="dugme" style="align-self:flex-start">Önizle</button>
    </form>
    <p class="ipucu">Özet Not Durumu'nda Ödev, Kısa Sınav ve Proje notları sitedeki <strong>Ödev</strong> alanına yazılır; bir derste birden fazlası varsa ortalaması alınır. Metin hiçbir yere gönderilmez.</p>
</section>
<?php elseif ($tur === 'transkript'): ?>
<form method="post" class="kart">
    <?= csrfAlan() ?>
    <input type="hidden" name="islem" value="kaydet">
    <input type="hidden" name="tur" value="transkript">
    <div class="kart-baslik">
        <h2>2. Transkripti kontrol et ve kaydet</h2>
    </div>
    <p class="ipucu" style="margin:0 0 1rem">Her ders kendi dönemine eklenir. Harfi olan derslerin notu <strong>transkript notu</strong> olarak kaydedilir ve ortalamaya girer; sitede vize/final girilmiş olsa bile transkript geçerli olur. Aktarmak istemediğin dersin işaretini kaldır.</p>
    <div class="tablo-kap">
        <table class="tablo tablo-aktar">
            <thead>
            <tr><th></th><th>Ders</th><th>Dönem</th><th>Kredi</th><th>AKTS</th><th>Ort</th><th>Harf</th><th>Durum</th></tr>
            </thead>
            <tbody>
            <?php foreach ($satirlar as $i => $s): $ad = "satir[$i]"; $eskiHarf = mevcutHarf($s['mevcut']); ?>
                <tr>
                    <td><input type="checkbox" name="<?= $ad ?>[sec]" value="1" <?= $s['sec'] ? 'checked' : '' ?> aria-label="<?= e($s['kod']) ?> aktar"></td>
                    <td>
                        <strong><?= e($s['kod']) ?></strong>
                        <span class="soluk"><?= e($s['havuz']['ders_adi'] ?? $s['ad']) ?></span>
                        <input type="hidden" name="<?= $ad ?>[kod]" value="<?= e($s['kod']) ?>">
                        <input type="hidden" name="<?= $ad ?>[ad]" value="<?= e($s['ad']) ?>">
                        <input type="hidden" name="<?= $ad ?>[donem]" value="<?= e($s['donem']) ?>">
                        <input type="hidden" name="<?= $ad ?>[aciklama]" value="<?= e($s['aciklama']) ?>">
                        <?php if ($s['aciklama'] !== ''): ?><small class="ipucu"><?= e($s['aciklama']) ?></small><?php endif; ?>
                    </td>
                    <td><?= e($s['donem']) ?></td>
                    <td>
                        <?php if (($s['havuz']['kredi'] ?? null) !== null): ?>
                            <?= e(krediGoster($s['havuz']['kredi'])) ?>
                            <input type="hidden" name="<?= $ad ?>[kredi]" value="">
                        <?php else: ?>
                            <input type="text" inputmode="decimal" name="<?= $ad ?>[kredi]" value="<?= e($s['kredi']) ?>" class="girdi-kisa" aria-label="<?= e($s['kod']) ?> kredi" placeholder="?">
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ($s['havuz']): ?>
                            <?= (int)$s['havuz']['akts'] ?>
                        <?php else: ?>
                            <input type="number" name="<?= $ad ?>[akts]" value="<?= e($s['akts']) ?>" min="1" max="30" class="girdi-kisa" aria-label="<?= e($s['kod']) ?> AKTS" placeholder="?">
                        <?php endif; ?>
                    </td>
                    <td><input type="text" inputmode="decimal" name="<?= $ad ?>[ort]" value="<?= e($s['ort']) ?>" class="girdi-kisa" aria-label="<?= e($s['kod']) ?> başarı notu"></td>
                    <td>
                        <input type="text" name="<?= $ad ?>[harf]" value="<?= e($s['harf']) ?>" maxlength="2" class="girdi-kisa" aria-label="<?= e($s['kod']) ?> harf">
                        <?php if ($eskiHarf !== null): ?><small class="soluk">şu an: <?= e($eskiHarf) ?></small><?php endif; ?>
                    </td>
                    <td>
                        <?php if (!$s['havuz']): ?>
                            <span class="rozet">Yeni ders</span>
                        <?php elseif (!$s['mevcut']): ?>
                            <span class="rozet">Döneme eklenecek</span>
                        <?php else: ?>
                            <span class="rozet rozet-yonetici">Kayıtlı, güncellenecek</span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <div class="islemler" style="justify-content:flex-start; margin-top:1rem">
        <button type="submit" class="dugme">Seçili dersleri kaydet</button>
        <a href="notlar_aktar.php" class="dugme dugme-ikincil">Vazgeç</a>
    </div>
</form>
<?php else: ?>
<form method="post" class="kart">
    <?= csrfAlan() ?>
    <input type="hidden" name="islem" value="kaydet">
    <input type="hidden" name="tur" value="ozet">
    <div class="kart-baslik">
        <h2>2. Kontrol et ve kaydet</h2>
        <label class="filtre">Dönem
            <select name="donem">
                <?php foreach (donemSecenekleri() as $d): ?>
                    <option <?= $d === $donem ? 'selected' : '' ?>><?= e($d) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
    </div>
    <p class="ipucu" style="margin:0 0 1rem">Notları burada düzeltebilirsin. Boş bıraktığın not, sitede kayıtlı bir değer varsa onu silmez. Aktarmak istemediğin dersin işaretini kaldır.</p>
    <div class="tablo-kap">
        <table class="tablo tablo-aktar">
            <thead>
            <tr><th></th><th>Ders</th><th>AKTS</th>
                <?php foreach (NOT_ALANLARI as $etiket): ?><th><?= e($etiket) ?></th><?php endforeach; ?>
                <th>Durum</th></tr>
            </thead>
            <tbody>
            <?php foreach ($satirlar as $i => $s): $ad = "satir[$i]"; ?>
                <tr>
                    <td><input type="checkbox" name="<?= $ad ?>[sec]" value="1" <?= $s['sec'] ? 'checked' : '' ?> aria-label="<?= e($s['kod']) ?> aktar"></td>
                    <td>
                        <strong><?= e($s['kod']) ?></strong>
                        <span class="soluk"><?= e($s['havuz']['ders_adi'] ?? $s['ad']) ?></span>
                        <input type="hidden" name="<?= $ad ?>[kod]" value="<?= e($s['kod']) ?>">
                        <input type="hidden" name="<?= $ad ?>[ad]" value="<?= e($s['ad']) ?>">
                        <input type="hidden" name="<?= $ad ?>[aciklama]" value="<?= e($s['aciklama']) ?>">
                        <?php if ($s['aciklama'] !== ''): ?><small class="ipucu"><?= e($s['aciklama']) ?></small><?php endif; ?>
                        <?php if (!empty($s['mevcut']['transkript_harf'])): ?><small class="ipucu">Bu derste transkript notu var; harf transkriptten alınmaya devam eder.</small><?php endif; ?>
                    </td>
                    <td>
                        <?php if ($s['havuz']): ?>
                            <?= (int)$s['havuz']['akts'] ?>
                        <?php else: ?>
                            <input type="number" name="<?= $ad ?>[akts]" value="<?= e($s['akts']) ?>" min="1" max="30" class="girdi-kisa" aria-label="<?= e($s['kod']) ?> AKTS" placeholder="?">
                        <?php endif; ?>
                    </td>
                    <?php foreach (NOT_ALANLARI as $alan => $etiket):
                        $eski = $s['mevcut'][$alan] ?? null; ?>
                        <td>
                            <input type="text" inputmode="decimal" name="<?= $ad ?>[<?= $alan ?>]" value="<?= e($s[$alan]) ?>" class="girdi-kisa" aria-label="<?= e($s['kod'] . ' ' . $etiket) ?>">
                            <?php if ($eski !== null): ?><small class="soluk">şu an: <?= notGoster((float)$eski) ?></small><?php endif; ?>
                        </td>
                    <?php endforeach; ?>
                    <td>
                        <?php if (!$s['havuz']): ?>
                            <span class="rozet">Yeni ders</span>
                        <?php elseif (!$s['mevcut']): ?>
                            <span class="rozet">Döneme eklenecek</span>
                        <?php else: ?>
                            <span class="rozet rozet-yonetici">Kayıtlı, güncellenecek</span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <p class="ipucu">Durum, sayfa açıldığındaki dönem seçimine göredir. Dönemi değiştirirsen kayıt seçtiğin döneme yapılır.</p>
    <div class="islemler" style="justify-content:flex-start; margin-top:1rem">
        <button type="submit" class="dugme">Seçili dersleri kaydet</button>
        <a href="notlar_aktar.php" class="dugme dugme-ikincil">Vazgeç</a>
    </div>
</form>
<?php endif; ?>
<?php require 'footer.php'; ?>
