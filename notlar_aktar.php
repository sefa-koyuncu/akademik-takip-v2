<?php
require 'config.php';
require 'obs.php';
girisGerekli();
$kid = kullaniciId();

const AKTARMA_EN_FAZLA_DERS = 50;
const NOT_ALANLARI = ['vize' => 'Vize', 'odev' => 'Ödev', 'final' => 'Final', 'butunleme' => 'Büt.'];

// Önizleme satırına havuzdaki ders ve öğrencinin mevcut kaydı bilgisini ekler
function satirZenginlestir(PDO $db, $kid, $donem, array $satir)
{
    $s = $db->prepare('SELECT id, ders_adi, akts FROM dersler WHERE ders_kodu = ?');
    $s->execute([$satir['kod']]);
    $satir['havuz'] = $s->fetch() ?: null;
    $satir['mevcut'] = null;
    if ($satir['havuz']) {
        $s = $db->prepare('SELECT od.id, n.vize, n.odev, n.final, n.butunleme
                           FROM ogrenci_dersler od LEFT JOIN notlar n ON n.ogrenci_ders_id = od.id
                           WHERE od.kullanici_id = ? AND od.ders_id = ? AND od.donem = ?');
        $s->execute([$kid, $satir['havuz']['id'], $donem]);
        $satir['mevcut'] = $s->fetch() ?: null;
    }
    return $satir;
}

$adim = 'yapistir'; // yapistir -> onizle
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
        $sonuc = obsAyristir($metin);
        $uyarilar = $sonuc['uyarilar'];
        if (!$sonuc['dersler']) {
            $hatalar[] = 'Yapıştırılan metinde ders bulunamadı. OBS\'deki "Özet Not Durumu" tablosunu ders başlıklarıyla birlikte kopyalayın.';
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

    if ($islem === 'kaydet') {
        $donem = $_POST['donem'] ?? '';
        if (!in_array($donem, donemSecenekleri(), true)) {
            $hatalar[] = 'Geçerli bir dönem seçin.';
            $donem = varsayilanDonem();
        }
        foreach (array_slice((array)($_POST['satir'] ?? []), 0, AKTARMA_EN_FAZLA_DERS) as $g) {
            $satir = ['sec' => !empty($g['sec']), 'kod' => obsKodNormalize((string)($g['kod'] ?? '')),
                      'ad' => trim((string)($g['ad'] ?? '')), 'akts' => trim((string)($g['akts'] ?? '')),
                      'aciklama' => (string)($g['aciklama'] ?? '')];
            foreach (array_keys(NOT_ALANLARI) as $alan) {
                $satir[$alan] = trim((string)($g[$alan] ?? ''));
            }
            $satirlar[] = satirZenginlestir($db, $kid, $donem, $satir);
        }

        // Önce tüm seçili satırları doğrula; hata varsa hiçbir şey kaydedilmez
        $kaydedilecek = [];
        $gorulen = [];
        foreach ($satirlar as $i => $satir) {
            if (!$satir['sec']) {
                continue;
            }
            $kod = $satir['kod'] !== '' ? $satir['kod'] : 'Satır ' . ($i + 1);
            if (!preg_match('/^[A-Z0-9]{2,20}$/', $satir['kod'])) {
                $hatalar[] = $kod . ': ders kodu geçersiz.';
            }
            if (isset($gorulen[$satir['kod']])) {
                $hatalar[] = $kod . ': aynı ders birden fazla seçili, birinin işaretini kaldırın.';
            }
            $gorulen[$satir['kod']] = true;
            if (!$satir['havuz']) {
                $akts = (int)$satir['akts'];
                if ($satir['ad'] === '' || mb_strlen($satir['ad']) > 150) {
                    $hatalar[] = $kod . ': ders adı boş olamaz.';
                }
                if ((string)$akts !== $satir['akts'] || $akts < 1 || $akts > 30) {
                    $hatalar[] = $kod . ': yeni ders için AKTS (1-30) girin.';
                }
            }
            $notlar = [];
            foreach (NOT_ALANLARI as $alan => $etiket) {
                $v = notDegeri($satir[$alan]);
                if ($v === false) {
                    $hatalar[] = $kod . ': ' . $etiket . ' notu 0-100 arasında olmalı.';
                }
                $notlar[$alan] = $v;
            }
            $kaydedilecek[] = ['satir' => $satir, 'notlar' => $notlar];
        }
        if (!$kaydedilecek && !$hatalar) {
            $hatalar[] = 'Aktarmak için en az bir ders seçin.';
        }

        if (!$hatalar) {
            $yeniDers = 0;
            $yeniKayit = 0;
            $db->beginTransaction();
            foreach ($kaydedilecek as $k) {
                $satir = $k['satir'];
                $dersId = $satir['havuz']['id'] ?? null;
                if (!$dersId) {
                    $db->prepare('INSERT INTO dersler (ders_kodu, ders_adi, akts) VALUES (?, ?, ?)')
                       ->execute([$satir['kod'], $satir['ad'], (int)$satir['akts']]);
                    $dersId = $db->lastInsertId();
                    $yeniDers++;
                }
                $kayitId = $satir['mevcut']['id'] ?? null;
                if (!$kayitId) {
                    $db->prepare('INSERT INTO ogrenci_dersler (kullanici_id, ders_id, donem) VALUES (?, ?, ?)')
                       ->execute([$kid, $dersId, $donem]);
                    $kayitId = $db->lastInsertId();
                    $yeniKayit++;
                }
                // Boş bırakılan notlar mevcut değeri silmez (COALESCE)
                $db->prepare('INSERT INTO notlar (ogrenci_ders_id, vize, odev, final, butunleme) VALUES (?, ?, ?, ?, ?)
                              ON DUPLICATE KEY UPDATE vize = COALESCE(VALUES(vize), vize), odev = COALESCE(VALUES(odev), odev),
                                                      final = COALESCE(VALUES(final), final), butunleme = COALESCE(VALUES(butunleme), butunleme)')
                   ->execute([$kayitId, $k['notlar']['vize'], $k['notlar']['odev'], $k['notlar']['final'], $k['notlar']['butunleme']]);
            }
            $db->commit();
            mesaj(count($kaydedilecek) . ' ders aktarıldı'
                . ($yeniKayit ? ", $yeniKayit ders bu döneme eklendi" : '')
                . ($yeniDers ? ", $yeniDers yeni ders havuza eklendi" : '') . '.');
            yonlendir('notlar.php?donem=' . urlencode($donem));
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
    <ol class="adimlar">
        <li>OBS'de <strong>Özet Not Durumu</strong> sayfasını aç.</li>
        <li>Dönem adından son dersin son satırına kadar tabloyu fareyle seç ve kopyala (Ctrl+C).</li>
        <li>Aşağıdaki kutuya yapıştır (Ctrl+V) ve <strong>Önizle</strong>'ye bas. Hiçbir şey sen onaylamadan kaydedilmez.</li>
    </ol>
    <form method="post" class="form">
        <?= csrfAlan() ?>
        <input type="hidden" name="islem" value="onizle">
        <textarea name="metin" rows="14" required placeholder="2026-2027 Güz&#10;BIL203(1) - NESNE YÖNELİMLİ PROGRAMLAMA | Ort: - Not: - ...&#10;Vize    70    01.12.2026    52.10&#10;Kısa Snv    --    --    --"><?= e($metin) ?></textarea>
        <button type="submit" class="dugme" style="align-self:flex-start">Önizle</button>
    </form>
    <p class="ipucu">Ödev, Kısa Sınav ve Proje notları sitedeki <strong>Ödev</strong> alanına yazılır; bir derste birden fazlası varsa ortalaması alınır. Metin hiçbir yere gönderilmez.</p>
</section>
<?php else: ?>
<form method="post" class="kart">
    <?= csrfAlan() ?>
    <input type="hidden" name="islem" value="kaydet">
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
