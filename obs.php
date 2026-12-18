<?php
// OBS "Özet Not Durumu" sayfasından kopyalanan metni ayrıştırır.
//
// Beklenen düzen (sütunlar sekme ya da birden çok boşlukla ayrılır):
//   2026-2027 Güz
//   BIL119(1) - BİLGİSAYAR MÜHENDİSLİĞİNE GİRİŞ | Ort: - Not: - Durumu: ...
//   Vize    64    08.12.2026    58.20      <- tür, öğrencinin notu, tarih, sınıf ortalaması
//   Ödev    --    --    --                 <- "--" henüz girilmemiş
//
// Sitede dönem içi not için tek alan ("Ödev", %12,5) olduğundan Ödev, Kısa Sınav, Quiz ve Proje
// bu alana yazılır; bir derste birden fazlası varsa ortalaması alınır.

// OBS'deki not türü -> sitedeki alan
const OBS_NOT_TURLERI = [
    'vize'       => 'vize',
    'ara sınav'  => 'vize',
    'ödev'       => 'odev',
    'kısa snv'   => 'odev',
    'kısa sınav' => 'odev',
    'quiz'       => 'odev',
    'proje'      => 'odev',
    'final'      => 'final',
    'yarıyıl sonu' => 'final',
    'bütünleme'  => 'butunleme',
    'büt'        => 'butunleme',
];

// Ders kodundaki Türkçe harfleri sitedeki kod biçimine (A-Z, 0-9) çevirir
function obsKodNormalize($kod)
{
    $kod = strtr($kod, ['Ç' => 'C', 'Ğ' => 'G', 'İ' => 'I', 'Ö' => 'O', 'Ş' => 'S', 'Ü' => 'U',
                        'ç' => 'C', 'ğ' => 'G', 'ı' => 'I', 'ö' => 'O', 'ş' => 'S', 'ü' => 'U']);
    // Sitede ders kodu yalnızca A-Z ve 0-9 içerir ("İSGGÜV-1" -> "ISGGUV1")
    return preg_replace('/[^A-Z0-9]/', '', strtoupper($kod));
}

// Türkçe büyük/küçük harf duyarsız karşılaştırma için
function obsKucukHarf($metin)
{
    return mb_strtolower(strtr($metin, ['I' => 'ı', 'İ' => 'i']), 'UTF-8');
}

// Dönüş: ['donem' => '2026-2027 Güz' | null,
//         'dersler' => [['kod','ad','vize','odev','final','butunleme','notlar' => [açıklamalar]], ...],
//         'uyarilar' => [...]]
function obsAyristir($metin)
{
    $metin = str_replace(["\r\n", "\r", "\xC2\xA0"], ["\n", "\n", ' '], (string)$metin);
    $sonuc = ['donem' => null, 'dersler' => [], 'uyarilar' => []];

    if (preg_match('/(\d{4})\s*-\s*(\d{4})\s+(Güz|Bahar|Yaz)/iu', $metin, $m)) {
        // "GÜZ", "güz" gibi yazımlar sitedeki "Güz" biçimine çevrilir
        $sonuc['donem'] = $m[1] . '-' . $m[2] . ' ' . mb_convert_case(obsKucukHarf($m[3]), MB_CASE_TITLE, 'UTF-8');
    }

    // Uzun türler önce denensin ("büt" "bütünleme"yi yutmasın)
    $turler = array_keys(OBS_NOT_TURLERI);
    usort($turler, function ($a, $b) { return mb_strlen($b) - mb_strlen($a); });

    $ders = null;
    $parcalar = []; // ders içindeki dönem içi notlar (ortalama için)
    $bitir = function () use (&$ders, &$parcalar, &$sonuc) {
        if ($ders === null) {
            return;
        }
        $degerler = array_column($parcalar, 'not');
        $dolu = array_values(array_filter($degerler, function ($v) { return $v !== null; }));
        if (count($dolu) > 1) {
            $ders['odev'] = round(array_sum($dolu) / count($dolu), 2);
            $ders['notlar'][] = 'Dönem içi notların ortalaması alındı ('
                . implode(', ', array_map(function ($p) { return $p['tur'] . ' ' . notGoster($p['not']); },
                    array_filter($parcalar, function ($p) { return $p['not'] !== null; }))) . ').';
        } elseif (count($dolu) === 1) {
            $ders['odev'] = $dolu[0];
            foreach ($parcalar as $p) {
                if ($p['not'] !== null && obsKucukHarf($p['tur']) !== 'ödev') {
                    $ders['notlar'][] = $p['tur'] . ' notu Ödev alanına yazıldı.';
                }
            }
        }
        $sonuc['dersler'][] = $ders;
        $ders = null;
        $parcalar = [];
    };

    foreach (explode("\n", $metin) as $satir) {
        $satir = trim($satir);
        if ($satir === '') {
            continue;
        }

        // Ders başlığı: KOD(şube) - AD | ...  (ad bir harfle başlar; "Ödev 80 -- --" gibi not satırları eşleşmez)
        if (preg_match('/^([A-Za-zÇĞİÖŞÜçğıöşü]{2,6}\s?\d{2,4}[A-Za-z]?)\s*(?:\(\d+\))?\s*-\s*(\p{L}.*?)\s*(?:\|.*)?$/u', $satir, $m)) {
            $bitir();
            $ders = ['kod' => obsKodNormalize($m[1]), 'ad' => trim($m[2]),
                     'vize' => null, 'odev' => null, 'final' => null, 'butunleme' => null, 'notlar' => []];
            continue;
        }

        // Not satırı: TÜR  NOT  [tarih  ortalama]
        if ($ders !== null && preg_match('/^(\D+?)\s+(--|-|\d+(?:[.,]\d+)?)(?:\s|$)/u', $satir, $m)) {
            $tur = trim($m[1]);
            $alan = null;
            foreach ($turler as $t) {
                if (obsKucukHarf($tur) === $t) {
                    $alan = OBS_NOT_TURLERI[$t];
                    break;
                }
            }
            if ($alan === null) {
                $sonuc['uyarilar'][] = $ders['kod'] . ': "' . $tur . '" türü tanınmadı, atlandı.';
                continue;
            }
            $not = ($m[2] === '--' || $m[2] === '-') ? null : notDegeri($m[2]);
            if ($not === false) {
                $sonuc['uyarilar'][] = $ders['kod'] . ': ' . $tur . ' notu (' . $m[2] . ') 0-100 aralığında değil, atlandı.';
                $not = null;
            }
            if ($alan === 'odev') {
                $parcalar[] = ['tur' => $tur, 'not' => $not];
            } elseif ($not !== null) {
                if ($ders[$alan] !== null && $ders[$alan] !== $not) {
                    $sonuc['uyarilar'][] = $ders['kod'] . ': birden fazla ' . $tur . ' notu var, sonuncusu alındı.';
                }
                $ders[$alan] = $not;
            }
        }
    }
    $bitir();

    return $sonuc;
}

// ---------------------------------------------------------------------------
// OBS transkript sayfası
//
// Beklenen düzen: iki dönem yan yana, her dönemde 7 sütun
//   2024-2025 Güz                     2024-2025 Bahar
//   Ders Kodu  Ders Adı  Kredi  AKTS  Ort  Harf  Z  [boş]  Ders Kodu  Ders Adı ...
//   BIL101     MATEMATİK-1  5   6     70   CB    Z  [boş]  BIL102     MATEMATİK-2 ...
// Hangi dersin hangi döneme ait olduğu, sütun başlığındaki "Ders Kodu" hücrelerinin
// konumundan bulunur; bir dönemde ders az olsa da satırlar kaymaz.

// Metin transkript mi? (sütun başlığında Ders Kodu, AKTS ve Harf birlikte geçer)
function obsTranskriptMi($metin)
{
    foreach (explode("\n", str_replace("\r", '', (string)$metin)) as $satir) {
        $k = obsKucukHarf($satir);
        if (mb_strpos($k, 'ders kodu') !== false && mb_strpos($k, 'akts') !== false && mb_strpos($k, 'harf') !== false) {
            return true;
        }
    }
    return false;
}

// Bir satırı hücrelere böler, boş hücreleri de korur (konum önemli).
// Sekme varsa sekmeden; yoksa (sekmeler boşluğa dönüşmüşse) 2+ boşluktan bölünür,
// her 4 boşluk bir sekme sayılır.
function obsHucreler($satir, $sekmeli)
{
    $satir = rtrim($satir, "\r\n");
    if ($sekmeli) {
        return array_map('trim', explode("\t", $satir));
    }
    $hucreler = [];
    $parcalar = preg_split('/( {2,})/', $satir, -1, PREG_SPLIT_DELIM_CAPTURE);
    foreach ($parcalar as $i => $p) {
        if ($i % 2 === 0) {
            $hucreler[] = trim($p);
        } else {
            $ayirici = max(1, (int)round(strlen($p) / 4));
            for ($j = 1; $j < $ayirici; $j++) {
                $hucreler[] = '';
            }
        }
    }
    return $hucreler;
}

// Dönüş: ['dersler' => [['kod','ad','kredi','akts','ort','harf','donem'], ...], 'uyarilar' => [...]]
// kredi: sayı (ör. 2 ya da 2,5) ya da null
// ort: sayı ya da null; harf: büyük harfli metin ya da null (henüz kesinleşmemiş)
function obsTranskriptAyristir($metin)
{
    $metin = str_replace(["\r\n", "\r", "\xC2\xA0"], ["\n", "\n", ' '], (string)$metin);
    $sekmeli = strpos($metin, "\t") !== false;
    $sonuc = ['dersler' => [], 'uyarilar' => []];
    $bekleyenDonemler = []; // son görülen dönem başlığı satırındaki dönemler
    $bloklar = [];          // [baslangicSutunu => donem]

    foreach (explode("\n", $metin) as $satir) {
        if (trim($satir) === '') {
            continue;
        }
        $hucreler = obsHucreler($satir, $sekmeli);
        $kucuk = array_map('obsKucukHarf', $hucreler);

        // Sütun başlığı: her "Ders Kodu" hücresi bir dönem bloğunun başı
        $baslar = array_keys($kucuk, 'ders kodu', true);
        if ($baslar) {
            $bloklar = [];
            foreach ($baslar as $sira => $sutun) {
                $bloklar[$sutun] = $bekleyenDonemler[$sira] ?? null;
            }
            if (count($bekleyenDonemler) !== count($baslar)) {
                $sonuc['uyarilar'][] = 'Bir tabloda dönem başlığı sayısı sütun sayısıyla uyuşmuyor; dönemleri kontrol edin.';
            }
            continue;
        }

        // Dönem başlığı satırı: "2024-2025 Güz   2024-2025 Bahar"
        if (preg_match_all('/(\d{4})\s*-\s*(\d{4})\s+(Güz|Bahar|Yaz)/iu', $satir, $m, PREG_SET_ORDER)) {
            $bekleyenDonemler = [];
            foreach ($m as $d) {
                $yariyil = mb_convert_case(obsKucukHarf($d[3]), MB_CASE_TITLE, 'UTF-8');
                $bekleyenDonemler[] = $d[1] . '-' . $d[2] . ' ' . $yariyil;
            }
            continue;
        }

        // Ders satırı: her bloğun başından itibaren kod, ad, kredi, AKTS, ort, harf
        foreach ($bloklar as $bas => $donem) {
            $kod = $hucreler[$bas] ?? '';
            if ($kod === '' || !preg_match('/^[\p{L}]{2,8}[\s-]?\d{0,4}[\p{L}\d-]*$/u', $kod) || !preg_match('/\d/', $kod)) {
                continue;
            }
            $ad   = $hucreler[$bas + 1] ?? '';
            $kredi = str_replace(',', '.', $hucreler[$bas + 2] ?? '');
            $akts = $hucreler[$bas + 3] ?? '';
            $ort  = $hucreler[$bas + 4] ?? '';
            $harf = mb_strtoupper(strtr($hucreler[$bas + 5] ?? '', ['i' => 'İ']), 'UTF-8');
            $kodN = obsKodNormalize($kod);
            if ($donem === null) {
                $sonuc['uyarilar'][] = $kodN . ': dersin dönemi bulunamadı, atlandı.';
                continue;
            }
            $ortDeger = ($ort === '' || $ort === '-' || $ort === '--') ? null : notDegeri($ort);
            if ($ortDeger === false) {
                $sonuc['uyarilar'][] = $kodN . ': başarı notu (' . $ort . ') 0-100 aralığında değil, alınmadı.';
                $ortDeger = null;
            }
            $sonuc['dersler'][] = [
                'kod'   => $kodN,
                'ad'    => $ad,
                'kredi' => (preg_match('/^\d{1,2}(\.\d)?$/', $kredi) && (float)$kredi <= 30) ? (float)$kredi : null,
                'akts'  => ctype_digit($akts) ? (int)$akts : null,
                'ort'   => $ortDeger,
                'harf'  => ($harf === '' || $harf === '-' || $harf === '--') ? null : $harf,
                'donem' => $donem,
            ];
        }
    }

    return $sonuc;
}
