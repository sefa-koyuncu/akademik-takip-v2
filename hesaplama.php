<?php
/*
 * Öğrenci Akademik Planlama ve Takip Sistemi
 * Web Programlama Dersi Dönem Projesi (2026-2027 Güz) · Proje No: 51
 * Geliştirici: Sefa Koyuncu · 24100011023
 */

// Not hesaplama kuralları
// Necmettin Erbakan Üniversitesi Ön Lisans ve Lisans Eğitim-Öğretim ve Sınav Yönetmeliği (Madde 12, 14, 15)

// Varsayılan ağırlıklar (yüzde). Öğrenci her dersi için kendi oranını girebilir.
const VARSAYILAN_AGIRLIK = ['vize' => 37.5, 'odev' => 12.5, 'final' => 50.0];

// Oran düzenlerken sunulan hazır seçenekler: vize, ödev, final
const HAZIR_AGIRLIKLAR = [
    'Standart (37,5 / 12,5 / 50)' => [37.5, 12.5, 50],
    '25 / 25 / 50'                => [25, 25, 50],
    '30 / 20 / 50'                => [30, 20, 50],
    '40 / 0 / 60 (ödev yok)'      => [40, 0, 60],
];

// Yüzde ağırlıkları 0-1 aralığındaki oranlara çevirir; verilmezse varsayılan kullanılır
function agirlikOranlari($agirlik = null)
{
    $a = $agirlik ?: VARSAYILAN_AGIRLIK;
    return ['vize' => $a['vize'] / 100, 'odev' => $a['odev'] / 100, 'final' => $a['final'] / 100];
}

// Ağırlıklar geçerli mi? Her biri 0-100, final 0'dan büyük, toplamı 100. Hata metni ya da null döner.
function agirlikHatasi($vize, $odev, $final)
{
    foreach ([$vize, $odev, $final] as $v) {
        if ($v === null || $v === false) {
            return 'Her oran 0 ile 100 arasında bir sayı olmalı.';
        }
    }
    if ($final <= 0) {
        return 'Final oranı 0 olamaz.';
    }
    if (abs($vize + $odev + $final - 100) > 0.001) {
        return 'Oranların toplamı 100 olmalı (şu an ' . notGoster($vize + $odev + $final) . ').';
    }
    return null;
}

function varsayilanAgirlikMi(array $agirlik)
{
    return abs($agirlik['vize'] - VARSAYILAN_AGIRLIK['vize']) < 0.001
        && abs($agirlik['odev'] - VARSAYILAN_AGIRLIK['odev']) < 0.001;
}

function agirlikGoster(array $agirlik)
{
    return notGoster($agirlik['vize']) . ' / ' . notGoster($agirlik['odev']) . ' / ' . notGoster($agirlik['final']);
}

// Alt sınır, harf, katsayı (büyükten küçüğe)
const HARF_TABLOSU = [
    [90, 'AA', 4.00],
    [85, 'BA', 3.50],
    [75, 'BB', 3.00],
    [70, 'CB', 2.50],
    [60, 'CC', 2.00],
    [55, 'DC', 1.50],
    [50, 'DD', 1.00],
    [40, 'FD', 0.50],
    [0,  'FF', 0.00],
];

// Transkriptte görülebilen ve ortalamaya giren harfler: tablodakiler + DZ (devamsızlık, katsayı 0)
function transkriptKatsayisi($harf)
{
    if ($harf === 'DZ') {
        return 0.0;
    }
    foreach (HARF_TABLOSU as $satir) {
        if ($satir[1] === $harf) {
            return $satir[2];
        }
    }
    return null; // Ortalamaya girmeyen ya da tanınmayan harf (ör. MU, G)
}

// DC notunun geçer sayılması için gereken en düşük dönem ortalaması
const DC_ANO_SINIRI = 2.50;

// Vize, ödev ve final/bütünleme notundan başarı notunu hesaplar.
// Bütünleme notu girilmişse finalin yerine geçer. Eksik not varsa null döner;
// oranı 0 olan not (ör. ödevi olmayan ders) gerekmez.
// $agirlik: ['vize','odev','final'] yüzde olarak; verilmezse varsayılan (37,5 / 12,5 / 50)
function basariNotu($vize, $odev, $final, $butunleme, $agirlik = null)
{
    $o = agirlikOranlari($agirlik);
    $sinav = ($butunleme !== null) ? $butunleme : $final;
    if (($vize === null && $o['vize'] > 0) || ($odev === null && $o['odev'] > 0) || $sinav === null) {
        return null;
    }
    return round((float)$vize * $o['vize'] + (float)$odev * $o['odev'] + $sinav * $o['final'], 2);
}

// Başarı notu, harf tablosundaki tam sayı aralıklara göre değerlendirilir: önce tam sayıya
// yuvarlanır, ,5 ve üstü yukarı (54,5 -> 55 -> DC).
function yuvarlanmisPuan($puan)
{
    return (int)floor($puan + 0.5 + 1e-9);
}

// Başarı notunun harf karşılığını ve katsayısını döner
function harfNotu($puan)
{
    $puan = yuvarlanmisPuan($puan);
    foreach (HARF_TABLOSU as $satir) {
        if ($puan >= $satir[0]) {
            return ['harf' => $satir[1], 'katsayi' => $satir[2]];
        }
    }
    return ['harf' => 'FF', 'katsayi' => 0.0];
}

// Ders durumunu belirler: DC, dönem ortalaması 2,50 ve üzerindeyse geçer sayılır
function dersDurumu($harf, $ano)
{
    if (in_array($harf, ['AA', 'BA', 'BB', 'CB', 'CC'], true)) {
        return 'Geçti';
    }
    if ($harf === 'DC') {
        if ($ano === null) {
            return 'Şartlı';
        }
        return ($ano >= DC_ANO_SINIRI) ? 'Geçti (DC)' : 'Kaldı (DC)';
    }
    return 'Kaldı';
}

// Her harf notu için finalden (veya bütünlemeden) alınması gereken en düşük notu hesaplar.
// Değer 100'ü aşıyorsa null (imkânsız), 0 veya altındaysa 0 döner.
function gerekenFinaller($vize, $odev, $agirlik = null)
{
    $o = agirlikOranlari($agirlik);
    if (($vize === null && $o['vize'] > 0) || ($odev === null && $o['odev'] > 0)) {
        return null;
    }
    $mevcut = (float)$vize * $o['vize'] + (float)$odev * $o['odev'];
    $sonuc = [];
    foreach (HARF_TABLOSU as $satir) {
        if ($satir[0] < 55) {
            break; // DD ve altı başarısız notlar, hedef olarak gösterilmez
        }
        // Başarı notu yuvarlandığı için eşiğin 0,5 altı yeter (ör. DC için 54,5).
        // Küçük kayan nokta hatalarına karşı 1e-9 düşülür.
        $gereken = ceil(($satir[0] - 0.5 - $mevcut) / $o['final'] - 1e-9);
        // Başarı notu önce iki haneye yuvarlandığından (33,33 gibi oranlarda) sonuç bir puan kayabilir;
        // basariNotu ile aynı hesapla kontrol edip düzeltilir.
        $yeter = function ($final) use ($vize, $odev, $agirlik, $satir) {
            return yuvarlanmisPuan(basariNotu($vize, $odev, (float)$final, null, $agirlik)) >= $satir[0];
        };
        while ($gereken > 0 && $gereken <= 101 && $yeter($gereken - 1)) {
            $gereken--;
        }
        while ($gereken >= 0 && $gereken <= 100 && !$yeter($gereken)) {
            $gereken++;
        }
        $sonuc[$satir[1]] = ($gereken > 100) ? null : max(0, (int)$gereken);
    }
    return $sonuc;
}

// Ağırlıklı ortalama: Σ(çarpan × katsayı) / Σçarpan, virgülden sonra iki haneye yuvarlanır.
// Çarpan, kullanıcının ayarına göre dersin kredisi ya da AKTS'sidir (kayitlariGetir 'carpan' olarak ekler).
// $dersler: her biri 'carpan' (yoksa 'akts') ve 'katsayi' içeren dizi
function agirlikliOrtalama(array $dersler)
{
    $toplamAkts = 0;
    $toplamAgirlik = 0;
    foreach ($dersler as $d) {
        $carpan = $d['carpan'] ?? $d['akts'];
        $toplamAkts += $carpan;
        $toplamAgirlik += $carpan * $d['katsayi'];
    }
    if ($toplamAkts == 0) {
        return null;
    }
    return round($toplamAgirlik / $toplamAkts, 2);
}

// "2026-2027 Güz" gibi dönem adlarını sıralamak için sayısal anahtar üretir
function donemAnahtari($donem)
{
    $yil = (int)substr($donem, 0, 4);
    $sira = 0;
    if (mb_stripos($donem, 'Güz') !== false) {
        $sira = 1;
    } elseif (mb_stripos($donem, 'Bahar') !== false) {
        $sira = 2;
    } elseif (mb_stripos($donem, 'Yaz') !== false) {
        $sira = 3;
    }
    return $yil * 10 + $sira;
}

// Seçilebilecek dönem listesi (bir önceki yıldan itibaren)
function donemSecenekleri()
{
    $buYil = (int)date('Y');
    if ((int)date('n') < 9) {
        $buYil--; // Eylülden önce bir önceki akademik yıl devam ediyor
    }
    $liste = [];
    for ($y = $buYil + 1; $y >= $buYil - 5; $y--) {
        foreach (['Yaz', 'Bahar', 'Güz'] as $yariyil) {
            $liste[] = $y . '-' . ($y + 1) . ' ' . $yariyil;
        }
    }
    return $liste;
}

function varsayilanDonem()
{
    $ay = (int)date('n');
    $yil = (int)date('Y');
    if ($ay >= 9) {
        return $yil . '-' . ($yil + 1) . ' Güz';
    }
    if ($ay <= 1) {
        return ($yil - 1) . '-' . $yil . ' Güz';
    }
    if ($ay <= 6) {
        return ($yil - 1) . '-' . $yil . ' Bahar';
    }
    return ($yil - 1) . '-' . $yil . ' Yaz';
}

// Formdan gelen kredi: boşsa null, 0,5-30 arası (en fazla bir ondalık) ise sayı, değilse false
function krediDegeri($metin)
{
    $metin = str_replace(',', '.', trim((string)$metin));
    if ($metin === '') {
        return null;
    }
    if (!preg_match('/^\d{1,2}(\.\d)?$/', $metin) || (float)$metin < 0.5 || (float)$metin > 30) {
        return false;
    }
    return (float)$metin;
}

// Krediyi ekranda gösterir: 2 -> "2", 2.5 -> "2,5", bilinmiyorsa "?"
function krediGoster($kredi)
{
    return $kredi === null ? '?' : str_replace('.', ',', (string)(float)$kredi);
}

// Ortalama türüne göre dersin çarpanı: kredi seçiliyse kredi, kredisi bilinmiyorsa AKTS (kredi_eksik işaretlenir)
function carpanBul(array $k, $tur)
{
    if ($tur === 'kredi' && $k['kredi'] !== null) {
        return [(float)$k['kredi'], false];
    }
    return [(float)$k['akts'], $tur === 'kredi'];
}

// Kullanıcının ortalama türü: 'kredi' (varsayılan, OBS gibi) ya da 'akts'
function ortalamaTuru(PDO $db, $kullaniciId)
{
    $s = $db->prepare('SELECT ortalama_turu FROM kullanicilar WHERE id = ?');
    $s->execute([$kullaniciId]);
    return $s->fetchColumn() === 'akts' ? 'akts' : 'kredi';
}

// Kullanıcının tüm ders kayıtlarını notlarıyla birlikte getirir ve hesaplanan alanları ekler
function kayitlariGetir(PDO $db, $kullaniciId)
{
    $tur = ortalamaTuru($db, $kullaniciId);
    $sorgu = $db->prepare(
        'SELECT od.id AS kayit_id, od.donem, d.id AS ders_id, d.ders_kodu, d.ders_adi, d.akts, d.kredi,
                od.agirlik_vize, od.agirlik_odev, od.agirlik_final, od.tekrar_islendi, od.tekrar_kaynak_id,
                n.vize, n.odev, n.final, n.butunleme, n.transkript_ort, n.transkript_harf
         FROM ogrenci_dersler od
         JOIN dersler d ON d.id = od.ders_id
         LEFT JOIN notlar n ON n.ogrenci_ders_id = od.id
         WHERE od.kullanici_id = ?
         ORDER BY d.ders_kodu'
    );
    $sorgu->execute([$kullaniciId]);
    $kayitlar = [];
    foreach ($sorgu->fetchAll() as $k) {
        foreach (['vize', 'odev', 'final', 'butunleme'] as $alan) {
            $k[$alan] = ($k[$alan] === null) ? null : (float)$k[$alan];
        }
        $k['akts'] = (int)$k['akts'];
        $k['kredi'] = ($k['kredi'] === null) ? null : (float)$k['kredi'];
        list($k['carpan'], $k['kredi_eksik']) = carpanBul($k, $tur);
        $k['agirlik'] = ['vize' => (float)$k['agirlik_vize'], 'odev' => (float)$k['agirlik_odev'],
                         'final' => (float)$k['agirlik_final']];
        $kayitlar[] = notSonucu($k);
    }
    return $kayitlar;
}

// Kayda başarı notu, harf ve katsayıyı ekler. Transkript notu varsa resmi kayıt olduğu için
// o geçerlidir (vize/final girilmiş olsa bile); yoksa vize, ödev ve finalden hesaplanır.
function notSonucu(array $k)
{
    $tHarf = $k['transkript_harf'] ?? null;
    $tKatsayi = ($tHarf === null) ? null : transkriptKatsayisi($tHarf);
    if ($tKatsayi !== null) {
        $tOrt = $k['transkript_ort'] ?? null;
        $k['transkript'] = true;
        $k['basari'] = ($tOrt === null) ? null : (float)$tOrt;
        $k['harf'] = $tHarf;
        $k['katsayi'] = $tKatsayi;
        return $k;
    }
    $k['transkript'] = false;
    $k['basari'] = basariNotu($k['vize'], $k['odev'], $k['final'], $k['butunleme'], $k['agirlik']);
    $k['harf'] = null;
    $k['katsayi'] = null;
    if ($k['basari'] !== null) {
        $h = harfNotu($k['basari']);
        $k['harf'] = $h['harf'];
        $k['katsayi'] = $h['katsayi'];
    }
    return $k;
}

// Finali beklenen ders mi? (finali/bütünlemesi girilmemiş ve transkript notu olmayan)
function finalBekliyor(array $k)
{
    return empty($k['transkript']) && $k['final'] === null && $k['butunleme'] === null;
}

// ---------------------------------------------------------------------------
// Kalınan derslerin tekrarı
//
// Kalınan ders (DD, FD, FF, DZ ya da dönem ortalaması 2,50'nin altındayken DC) bir sonraki yılın
// aynı yarıyılına (Güz -> Güz, Bahar -> Bahar) otomatik eklenir. Kalınan kayıt "işlendi" olarak
// işaretlenir; öğrenci eklenen dersi çıkarırsa bir daha eklenmez. Ders daha sonraki bir dönemde
// zaten alınmışsa eklenmez. Sonradan geçilirse (ör. bütünleme) ve eklenen derse henüz not
// girilmemişse eklenen ders geri çıkarılır.

const KALINAN_HARFLER = ['DD', 'FD', 'FF', 'DZ'];

// Kayıt kalınmış bir ders mi? DC, yalnızca dönemin bütün notları kesinken ve ANO < 2,50 ise kalınmış sayılır.
function kaldiMi(array $k, array $kayitlar)
{
    if ($k['katsayi'] === null) {
        return false;
    }
    if (in_array($k['harf'], KALINAN_HARFLER, true)) {
        return true;
    }
    if ($k['harf'] !== 'DC') {
        return false;
    }
    $donemdekiler = array_filter($kayitlar, function ($d) use ($k) { return $d['donem'] === $k['donem']; });
    if (in_array(null, array_column($donemdekiler, 'katsayi'), true)) {
        return false; // Dönem tamamlanmadan DC'nin durumu belli olmaz
    }
    return donemOrtalamasi($kayitlar, $k['donem']) < DC_ANO_SINIRI;
}

// Kalınan dönemden sonraki ilk aynı yarıyıl; içinde bulunulan dönemden önceyse ileri kaydırılır.
// Yaz okulu için ve seçilebilir dönemler dışında kalırsa null döner.
function tekrarDonemi($donem, $simdikiDonem)
{
    if (!preg_match('/^(\d{4})-\d{4} (Güz|Bahar)$/u', $donem, $m)) {
        return null;
    }
    $yil = (int)$m[1] + 1;
    $hedef = $yil . '-' . ($yil + 1) . ' ' . $m[2];
    while (donemAnahtari($hedef) < donemAnahtari($simdikiDonem)) {
        $yil++;
        $hedef = $yil . '-' . ($yil + 1) . ' ' . $m[2];
    }
    return in_array($hedef, donemSecenekleri(), true) ? $hedef : null;
}

// Eklenen ders kaydında henüz hiç not yok mu?
function notsuzMu(array $k)
{
    return empty($k['transkript']) && $k['vize'] === null && $k['odev'] === null
        && $k['final'] === null && $k['butunleme'] === null;
}

// Yapılacakları hesaplar (veritabanına dokunmaz):
//  'ekle'    => [['kaynak' => kalınan kayıt, 'donem' => hedef], ...]
//  'isaretle'=> [kalınan kayıt id'leri]  (sonraki dönemde zaten alınmış; eklenmeden işlendi sayılır)
//  'cikar'   => [['kayit' => eklenen kayıt, 'kaynak' => kalınan kayıt], ...]
function tekrarPlani(array $kayitlar, $simdikiDonem)
{
    $plan = ['ekle' => [], 'isaretle' => [], 'cikar' => []];
    $kimlik = array_column($kayitlar, null, 'kayit_id');

    foreach ($kayitlar as $k) {
        if (empty($k['tekrar_kaynak_id']) || !isset($kimlik[$k['tekrar_kaynak_id']])) {
            continue;
        }
        if (!notsuzMu($k)) {
            continue; // Not girilmiş derse dokunulmaz
        }
        $kaynak = $kimlik[$k['tekrar_kaynak_id']];
        if (!kaldiMi($kaynak, $kayitlar)) {
            $plan['cikar'][] = ['kayit' => $k, 'kaynak' => $kaynak, 'gecilen' => null];
            continue;
        }
        // Kalınan dönemle eklenen dönem arasında ders tekrar alınıp geçildiyse eklenen ders gereksizdir
        // (ör. transkriptin sonraki dönemleri sonradan aktarıldığında)
        foreach ($kayitlar as $d) {
            $anahtar = donemAnahtari($d['donem']);
            if ($d['ders_id'] === $k['ders_id'] && $anahtar > donemAnahtari($kaynak['donem'])
                && $anahtar < donemAnahtari($k['donem']) && $d['katsayi'] !== null && !kaldiMi($d, $kayitlar)) {
                $plan['cikar'][] = ['kayit' => $k, 'kaynak' => $kaynak, 'gecilen' => $d];
                break;
            }
        }
    }

    foreach ($kayitlar as $k) {
        if (!empty($k['tekrar_islendi']) || !kaldiMi($k, $kayitlar)) {
            continue;
        }
        $anahtar = donemAnahtari($k['donem']);
        $sonradanAlindi = false;
        foreach ($kayitlar as $d) {
            if ($d['ders_id'] === $k['ders_id'] && donemAnahtari($d['donem']) > $anahtar) {
                $sonradanAlindi = true;
                break;
            }
        }
        if ($sonradanAlindi) {
            $plan['isaretle'][] = $k['kayit_id'];
            continue;
        }
        $hedef = tekrarDonemi($k['donem'], $simdikiDonem);
        if ($hedef !== null) {
            $plan['ekle'][] = ['kaynak' => $k, 'donem' => $hedef];
        }
    }
    return $plan;
}

// Planı uygular; kullanıcıya gösterilecek bildirimleri döner
function tekrarDersleriniGuncelle(PDO $db, $kullaniciId)
{
    $plan = tekrarPlani(kayitlariGetir($db, $kullaniciId), varsayilanDonem());
    if (!$plan['ekle'] && !$plan['isaretle'] && !$plan['cikar']) {
        return [];
    }
    $bildirimler = [];
    $isaretle = $db->prepare('UPDATE ogrenci_dersler SET tekrar_islendi = ? WHERE id = ? AND kullanici_id = ?');
    $db->beginTransaction();
    foreach ($plan['cikar'] as $c) {
        $db->prepare('DELETE FROM ogrenci_dersler WHERE id = ? AND kullanici_id = ?')
           ->execute([$c['kayit']['kayit_id'], $kullaniciId]);
        if ($c['gecilen'] === null) {
            // Kalınan ders sonradan geçildi (ör. bütünleme); tekrar kalınırsa yeniden eklenebilsin
            $isaretle->execute([0, $c['kaynak']['kayit_id'], $kullaniciId]);
        }
        $gecilenDonem = $c['gecilen'] === null ? $c['kaynak']['donem'] : $c['gecilen']['donem'];
        $bildirimler[] = $c['kayit']['ders_kodu'] . ' dersini ' . $gecilenDonem . ' döneminde '
            . ($c['gecilen'] === null ? 'artık ' : '') . 'geçtiğin için ' . $c['kayit']['donem'] . ' döneminden çıkarıldı.';
    }
    foreach ($plan['isaretle'] as $id) {
        $isaretle->execute([1, $id, $kullaniciId]);
    }
    foreach ($plan['ekle'] as $e) {
        $k = $e['kaynak'];
        $db->prepare('INSERT INTO ogrenci_dersler (kullanici_id, ders_id, donem, tekrar_kaynak_id) VALUES (?, ?, ?, ?)')
           ->execute([$kullaniciId, $k['ders_id'], $e['donem'], $k['kayit_id']]);
        $isaretle->execute([1, $k['kayit_id'], $kullaniciId]);
        $bildirimler[] = $k['ders_kodu'] . ' dersinden ' . $k['donem'] . ' döneminde kaldığın için ders '
            . $e['donem'] . ' dönemine eklendi. İstemiyorsan Dersler sayfasından çıkarabilirsin.';
    }
    $db->commit();
    return $bildirimler;
}

// Bir dönemin ortalaması (ANO): yalnızca notu kesinleşmiş dersler dahil edilir
function donemOrtalamasi(array $kayitlar, $donem)
{
    $dersler = [];
    foreach ($kayitlar as $k) {
        if ($k['donem'] === $donem && $k['katsayi'] !== null) {
            $dersler[] = $k;
        }
    }
    return agirlikliOrtalama($dersler);
}

// AGNO: tekrar edilen derslerde en son dönemde alınan not dikkate alınır
function genelOrtalama(array $kayitlar)
{
    $sonNotlar = [];
    foreach ($kayitlar as $k) {
        if ($k['katsayi'] === null) {
            continue;
        }
        $id = $k['ders_id'];
        if (!isset($sonNotlar[$id]) || donemAnahtari($k['donem']) > donemAnahtari($sonNotlar[$id]['donem'])) {
            $sonNotlar[$id] = $k;
        }
    }
    return agirlikliOrtalama(array_values($sonNotlar));
}

// Grafik için her dönemin ANO'su ve o döneme kadarki AGNO (eskiden yeniye sıralı)
function donemGecmisi(array $kayitlar)
{
    $donemler = array_unique(array_column($kayitlar, 'donem'));
    usort($donemler, function ($a, $b) { return donemAnahtari($a) - donemAnahtari($b); });
    $gecmis = [];
    foreach ($donemler as $donem) {
        $ano = donemOrtalamasi($kayitlar, $donem);
        if ($ano === null) {
            continue; // Notu kesinleşmiş dersi olmayan dönem grafiğe girmez
        }
        $anahtar = donemAnahtari($donem);
        $oncekiler = array_filter($kayitlar, function ($k) use ($anahtar) {
            return donemAnahtari($k['donem']) <= $anahtar;
        });
        $gecmis[] = ['donem' => $donem, 'ano' => $ano, 'agno' => genelOrtalama($oncekiler)];
    }
    return $gecmis;
}

function notGoster($deger)
{
    if ($deger === null) {
        return '–';
    }
    return rtrim(rtrim(number_format($deger, 2, ',', ''), '0'), ',');
}

function ortalamaGoster($deger)
{
    return ($deger === null) ? '–' : number_format($deger, 2, ',', '');
}

// Formdan gelen not değerini 0-100 arası sayıya ya da null'a çevirir; geçersizse false döner
function notDegeri($deger)
{
    $deger = trim(str_replace(',', '.', (string)$deger));
    if ($deger === '') {
        return null;
    }
    if (!is_numeric($deger) || $deger < 0 || $deger > 100) {
        return false;
    }
    return round((float)$deger, 2);
}
