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
    return strtoupper(preg_replace('/\s+/', '', $kod));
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

    if (preg_match('/(\d{4})\s*-\s*(\d{4})\s+(Güz|Bahar|Yaz)/u', $metin, $m)) {
        $sonuc['donem'] = $m[1] . '-' . $m[2] . ' ' . $m[3];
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
