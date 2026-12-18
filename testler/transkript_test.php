<?php
// Transkript aktarma ve transkript notlu hesaplama testleri. testler/calistir.php ile çalıştırılır.
// ornek_transkript.txt: OBS transkript sayfası biçiminde, notları ve harfleri uydurma bir örnek.
if (!function_exists('esit')) {
    exit;
}

// Dersleri "KOD dönem" => "akts/ort/harf" özetine çevirir
function transkriptOzet(array $sonuc)
{
    $ozet = [];
    foreach ($sonuc['dersler'] as $d) {
        $ozet[$d['kod'] . ' ' . $d['donem']] = ($d['akts'] ?? '-') . '/' . ($d['ort'] === null ? '-' : notGoster($d['ort']))
            . '/' . ($d['harf'] ?? '-');
    }
    return $ozet;
}

// Sayfadaki gibi 4 boşluğu sekmeye çevirir (OBS'den kopyalanan metin sekmeli gelir)
function sekmeli($metin)
{
    return preg_replace_callback('/ {2,}/', function ($m) {
        return str_repeat("\t", max(1, (int)round(strlen($m[0]) / 4)));
    }, $metin);
}

grup('Transkript: sayfa türü');
$ornek = file_get_contents(__DIR__ . '/ornek_transkript.txt');
esit(obsTranskriptMi($ornek), true, 'transkript tanınır');
esit(obsTranskriptMi(file_get_contents(__DIR__ . '/ornek_obs.txt')), false, 'Özet Not Durumu transkript sanılmaz');
esit(obsTranskriptMi("merhaba\nders kodu"), false, 'yalnız "ders kodu" yetmez');

grup('Transkript: örnek sayfa');
$beklenen = [
    'AIT101 2024-2025 Güz' => '2/91/AA', 'AIT102 2024-2025 Bahar' => '2/72/CB',
    'AYD101 2024-2025 Güz' => '2/60/CC', 'BIL102 2024-2025 Bahar' => '6/85/BA',
    'BIL101 2024-2025 Güz' => '6/93/AA', 'BIL104 2024-2025 Bahar' => '4/64/CC',
    'BIL103 2024-2025 Güz' => '5/85/BA', 'BIL112 2024-2025 Bahar' => '5/83/BB',
    'BIL113 2024-2025 Güz' => '6/80/BB', 'BIL114 2024-2025 Bahar' => '5/76/BB',
    'BIL119 2024-2025 Güz' => '3/86/BA', 'ISGGUV2 2024-2025 Bahar' => '2/57/DC',
    'ISGGUV1 2024-2025 Güz' => '2/86/BA', 'KRP102 2024-2025 Bahar' => '2/71/CB',
    'TDL101 2024-2025 Güz' => '2/70/CB', 'TDL102 2024-2025 Bahar' => '2/91/AA',
    'YBD101 2024-2025 Güz' => '2/70/CB', 'YBD102 2024-2025 Bahar' => '2/87/BA',
];
$s = obsTranskriptAyristir($ornek);
esit(transkriptOzet($s), $beklenen, '18 ders, yan yana iki dönem doğru ayrılır (boşluklu metin)');
esit($s['uyarilar'], [], 'uyarı yok');
esit(transkriptOzet(obsTranskriptAyristir(sekmeli($ornek))), $beklenen, 'sekmeli metin aynı sonucu verir');
esit(transkriptOzet(obsTranskriptAyristir(str_replace("\n", "\r\n", $ornek))), $beklenen, 'Windows satır sonları');
esit($s['dersler'][0]['ad'], 'ATATÜRK İLKELERİ VE İNKILAP TARİHİ-1', 'ders adı korunur');

grup('Transkript: düzensiz tablolar');
$b = "Ders Kodu\tDers Adı\tKredi\tAKTS\tOrt\tHarf\tZ";
$metin = "2025-2026 Güz\t2025-2026 Bahar\n$b\t\t\t$b\n"
    . "MAT101\tMATEMATİK\t4\t6\t55\tdc\tZ\t\t\tMAT102\tMATEMATİK-2\t4\t6\t--\t--\tZ\n"
    . "\t\t\t\t\t\t\t\t\tFIZ102\tFİZİK-2\t3\t5\t20\tDZ\tZ\n"
    . "\t\t\t\t\t\t\t\t\tSEC110\tSEÇMELİ\t2\t3\t\tMU\tS\n"
    . "2026-2027 GÜZ\n$b\n"
    . "MAT101\tMATEMATİK\t4\t6\t72\tCB\tZ\n";
$s = obsTranskriptAyristir($metin);
esit(transkriptOzet($s), [
    'MAT101 2025-2026 Güz' => '6/55/DC', 'MAT102 2025-2026 Bahar' => '6/-/-',
    'FIZ102 2025-2026 Bahar' => '5/20/DZ', 'SEC110 2025-2026 Bahar' => '3/-/MU',
    'MAT101 2026-2027 Güz' => '6/72/CB',
], 'sol tarafı boş satırlar sağ döneme, tek dönemli tablo kendi dönemine; küçük harf ve büyük harfli dönem');
esit(transkriptOzet(obsTranskriptAyristir(str_replace("\t", '    ', $metin))), transkriptOzet($s), 'aynı tablo boşluklu');
$s = obsTranskriptAyristir("$b\nMAT101\tMATEMATİK\t4\t6\t70\tCB\tZ\n");
esit([count($s['dersler']), $s['uyarilar']], [0, ['Bir tabloda dönem başlığı sayısı sütun sayısıyla uyuşmuyor; dönemleri kontrol edin.',
    'MAT101: dersin dönemi bulunamadı, atlandı.']], 'dönem başlığı yoksa uyarı verilir ve ders atlanır');
$s = obsTranskriptAyristir("2025-2026 Güz\n$b\nMAT101\tMATEMATİK\t4\t6\t150\tAA\tZ\n");
esit([transkriptOzet($s), $s['uyarilar']], [['MAT101 2025-2026 Güz' => '6/-/AA'],
    ['MAT101: başarı notu (150) 0-100 aralığında değil, alınmadı.']], 'aralık dışı ort alınmaz');
esit(obsTranskriptAyristir('')['dersler'], [], 'boş metin');

grup('Transkript: ders kodu');
esit(obsKodNormalize('İSGGÜV-1'), 'ISGGUV1', 'tire atılır');
esit(obsKodNormalize('AİT101'), 'AIT101', 'büyük İ');
esit(obsKodNormalize('bil 119'), 'BIL119', 'eski davranış korunur');

grup('Transkript notu ile hesaplama');
esit(transkriptKatsayisi('BB'), 3.0, 'BB katsayısı');
esit(transkriptKatsayisi('DZ'), 0.0, 'DZ katsayısı 0');
esit(transkriptKatsayisi('MU'), null, 'MU ortalamaya girmez');
esit(transkriptKatsayisi('XX'), null, 'tanınmayan harf');

$kayit = function ($donem, $dersId, $akts, $not, $tOrt = null, $tHarf = null) {
    return ['donem' => $donem, 'ders_id' => $dersId, 'akts' => $akts,
            'vize' => $not[0], 'odev' => $not[1], 'final' => $not[2], 'butunleme' => null,
            'agirlik' => VARSAYILAN_AGIRLIK, 'transkript_ort' => $tOrt, 'transkript_harf' => $tHarf];
};
$k = notSonucu($kayit('2025-2026 Güz', 1, 6, [null, null, null], '82.00', 'BB'));
esit([$k['transkript'], $k['basari'], $k['harf'], $k['katsayi']], [true, 82.0, 'BB', 3.0], 'transkript notu kullanılır');
$k = notSonucu($kayit('2025-2026 Güz', 1, 6, [100, 100, 100], '40', 'FD'));
esit([$k['harf'], $k['basari']], ['FD', 40.0], 'vize/final girilmiş olsa da transkript geçerli');
$k = notSonucu($kayit('2025-2026 Güz', 1, 6, [70, 80, 60], null, 'MU'));
esit([$k['transkript'], $k['harf'], $k['basari']], [false, 'CC', 66.25], 'ortalamaya girmeyen harf varsa hesaplanan not kullanılır');
$k = notSonucu($kayit('2025-2026 Güz', 1, 6, [null, null, null], null, 'AA'));
esit([$k['basari'], $k['harf']], [null, 'AA'], 'ortsuz transkript harfi');
esit(finalBekliyor(notSonucu($kayit('2025-2026 Güz', 1, 6, [70, 80, null], '70', 'CB'))), false, 'transkriptli ders final beklemez');
esit(finalBekliyor(notSonucu($kayit('2025-2026 Güz', 1, 6, [70, 80, null]))), true, 'finalsiz ders final bekler');

$kayitlar = array_map('notSonucu', [
    $kayit('2024-2025 Güz', 1, 6, [null, null, null], '30', 'FF'),   // kaldı
    $kayit('2024-2025 Güz', 2, 4, [null, null, null], '90', 'AA'),
    $kayit('2025-2026 Güz', 1, 6, [null, null, null], '76', 'BB'),   // tekrar, geçti
    $kayit('2025-2026 Güz', 3, 2, [50, 50, 50]),                      // sitede hesaplanan: DD
    $kayit('2025-2026 Güz', 4, 3, [70, 80, null]),                    // finali bekliyor
]);
esit(donemOrtalamasi($kayitlar, '2024-2025 Güz'), 1.6, 'ANO: (6×0 + 4×4) / 10');
esit(donemOrtalamasi($kayitlar, '2025-2026 Güz'), 2.5, 'ANO: transkript ve hesaplanan not birlikte, finalsiz ders hariç');
esit(genelOrtalama($kayitlar), 3.0, 'AGNO: tekrar edilen derste son (transkript) not');

grup('Transkript: kredi');
$s = obsTranskriptAyristir($ornek);
$krediler = [];
foreach ($s['dersler'] as $d) {
    $krediler[$d['kod']] = $d['kredi'];
}
esit([$krediler['BIL101'], $krediler['BIL113'], $krediler['KRP102'], $krediler['AIT101']], [5.0, 4.0, 1.0, 2.0],
    'kredi sütunu okunur (AKTS ile karıştırılmaz)');
esit(count(array_filter($krediler, 'is_null')), 0, 'örnekteki her dersin kredisi var');
$tek = "2026-2027 Güz\nDers Kodu\tDers Adı\tKredi\tAKTS\tOrt\tHarf\tZ\nZZZ101\tDENEME\t2,5\t4\t70\tCB\tZ\nZZZ102\tDENEME 2\t--\t3\t70\tCB\tZ\n";
$s = obsTranskriptAyristir($tek);
esit(array_column($s['dersler'], 'kredi'), [2.5, null], 'virgüllü kredi okunur, "--" boş sayılır');
