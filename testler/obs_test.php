<?php
// obs.php testleri. testler/calistir.php ile çalıştırılır.
// ornek_obs.txt: OBS "Özet Not Durumu" sayfasından kopyalanmış biçimde, notları uydurma bir örnek.
if (!function_exists('esit')) {
    exit;
}

// Dersleri koda göre "vize/ödev/final/büt" özetine çevirir
function obsOzet(array $sonuc)
{
    $ozet = [];
    foreach ($sonuc['dersler'] as $d) {
        $ozet[$d['kod']] = implode('/', array_map(function ($v) { return $v === null ? '-' : notGoster($v); },
            [$d['vize'], $d['odev'], $d['final'], $d['butunleme']]));
    }
    return $ozet;
}

grup('OBS aktarma: örnek sayfa');
$ornek = file_get_contents(__DIR__ . '/ornek_obs.txt');
$s = obsAyristir($ornek);
esit($s['donem'], '2026-2027 Güz', 'dönem bulunur');
esit(obsOzet($s), [
    'BIL119' => '64/-/-/-', 'BIL201' => '47/-/-/-', 'BIL203' => '73/-/-/-', 'BIL205' => '58/-/-/-',
    'BIL217' => '66/85/-/-', 'BIL301' => '39/-/-/-', 'BIL303' => '-/-/-/-', 'BIL305' => '81/70/-/-',
    'BIL329' => '92/-/-/-', 'BIL331' => '57/78/-/-',
], '10 ders ve notları; "--" boş, Kısa Snv -> Ödev, tarih ve sınıf ortalaması alınmaz');
esit($s['dersler'][0]['ad'], 'BİLGİSAYAR MÜHENDİSLİĞİNE GİRİŞ', 'ders adı, şube ve "| Ort..." kısmı olmadan');
esit($s['dersler'][8]['ad'], 'MOBİL PROGRAMLAMA (5YY TSD)', 'parantezli ders adı korunur');
esit($s['dersler'][4]['notlar'], ['Kısa Snv notu Ödev alanına yazıldı.'], 'Kısa Snv için açıklama');
esit($s['uyarilar'], [], 'uyarı yok');
esit(obsOzet(obsAyristir(str_replace("\t", '    ', $ornek))), obsOzet($s), 'sekme yerine boşluklarla kopyalanmış metin');
esit(obsOzet(obsAyristir(str_replace("\t", ' ', $ornek))), obsOzet($s), 'tek boşlukla kopyalanmış metin');
esit(obsOzet(obsAyristir(str_replace("\n", "\r\n", $ornek))), obsOzet($s), 'Windows satır sonları');
esit(obsOzet(obsAyristir(str_replace("\t", "\xC2\xA0\xC2\xA0", $ornek))), obsOzet($s), 'bölünmez boşluk (NBSP)');

grup('OBS aktarma: özel durumlar');
$s = obsAyristir("2025-2026 Bahar\nMAT101(2) - MATEMATİK I | Ort: 72 Not: CC\nAra Sınav 50 10.04.2026 40\n"
    . "Ödev 80 -- --\nKısa Sınav 60 -- --\nFinal 90 01.06.2026 55\n"
    . "tür102 - TÜRK DİLİ\nVize  -  --  --\nLab  75  --  --\nFinal  120  --  --\nBütünleme  65,5  --  --\n");
esit($s['donem'], '2025-2026 Bahar', 'Bahar dönemi');
esit(obsOzet($s), ['MAT101' => '50/70/90/-', 'TUR102' => '-/-/-/65,5'], 'ara sınav, final, bütünleme ve ödev ortalaması');
esit($s['dersler'][0]['notlar'], ['Dönem içi notların ortalaması alındı (Ödev 80, Kısa Sınav 60).'], 'ortalama açıklaması');
esit($s['uyarilar'], ['TUR102: "Lab" türü tanınmadı, atlandı.', 'TUR102: Final notu (120) 0-100 aralığında değil, atlandı.'],
    'tanınmayan tür ve aralık dışı not uyarısı');
esit(obsAyristir("Proje 80 -- --\nVize 50"), ['donem' => null, 'dersler' => [], 'uyarilar' => []], 'ders başlığından önceki satırlar yok sayılır');
esit(obsAyristir(''), ['donem' => null, 'dersler' => [], 'uyarilar' => []], 'boş metin');
esit(obsAyristir("merhaba dünya\n123"), ['donem' => null, 'dersler' => [], 'uyarilar' => []], 'alakasız metin');
esit(obsOzet(obsAyristir("BIL101 - DERS\nVize 40\nVize 60")), ['BIL101' => '60/-/-/-'], 'aynı tür iki kez: sonuncusu');
esit(obsAyristir("BIL101 - DERS\nVize 40\nVize 60")['uyarilar'], ['BIL101: birden fazla Vize notu var, sonuncusu alındı.'], 'iki kez uyarısı');

grup('OBS aktarma: ders kodu');
esit(obsKodNormalize('bil 119'), 'BIL119', 'küçük harf ve boşluk');
esit(obsKodNormalize('TÜR102'), 'TUR102', 'Türkçe harfler');
esit(obsKodNormalize('çğış12'), 'CGIS12', 'küçük Türkçe harfler');
