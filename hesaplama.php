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

// Başarı notunun harf karşılığını ve katsayısını döner
function harfNotu($puan)
{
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
        // Küçük kayan nokta hatalarına karşı 1e-9 düşülür
        $gereken = ceil(($satir[0] - $mevcut) / $o['final'] - 1e-9);
        $sonuc[$satir[1]] = ($gereken > 100) ? null : max(0, (int)$gereken);
    }
    return $sonuc;
}

// Ağırlıklı ortalama: Σ(AKTS × katsayı) / ΣAKTS, virgülden sonra iki haneye yuvarlanır.
// $dersler: her biri 'akts' ve 'katsayi' içeren dizi
function agirlikliOrtalama(array $dersler)
{
    $toplamAkts = 0;
    $toplamAgirlik = 0;
    foreach ($dersler as $d) {
        $toplamAkts += $d['akts'];
        $toplamAgirlik += $d['akts'] * $d['katsayi'];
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

// Kullanıcının tüm ders kayıtlarını notlarıyla birlikte getirir ve hesaplanan alanları ekler
function kayitlariGetir(PDO $db, $kullaniciId)
{
    $sorgu = $db->prepare(
        'SELECT od.id AS kayit_id, od.donem, d.id AS ders_id, d.ders_kodu, d.ders_adi, d.akts,
                od.agirlik_vize, od.agirlik_odev, od.agirlik_final,
                n.vize, n.odev, n.final, n.butunleme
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
        $k['agirlik'] = ['vize' => (float)$k['agirlik_vize'], 'odev' => (float)$k['agirlik_odev'],
                         'final' => (float)$k['agirlik_final']];
        $k['basari'] = basariNotu($k['vize'], $k['odev'], $k['final'], $k['butunleme'], $k['agirlik']);
        $k['harf'] = null;
        $k['katsayi'] = null;
        if ($k['basari'] !== null) {
            $h = harfNotu($k['basari']);
            $k['harf'] = $h['harf'];
            $k['katsayi'] = $h['katsayi'];
        }
        $kayitlar[] = $k;
    }
    return $kayitlar;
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
