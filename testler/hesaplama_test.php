<?php
// hesaplama.php testleri. testler/calistir.php ile çalıştırılır.
if (!function_exists('esit')) {
    exit;
}

grup('Harf notu sınırları');
// Başarı notu tam sayıya yuvarlanır: ,5 ve üstü yukarı (54,5 -> 55 -> DC), altı aşağı (54,49 -> 54 -> DD)
foreach ([[100, 'AA'], [90, 'AA'], [89.5, 'AA'], [89.49, 'BA'], [85, 'BA'], [84.5, 'BA'], [84.49, 'BB'], [75, 'BB'],
          [74.5, 'BB'], [74.49, 'CB'], [70, 'CB'], [69.5, 'CB'], [69.49, 'CC'], [60, 'CC'], [59.5, 'CC'], [59.49, 'DC'],
          [55, 'DC'], [54.5, 'DC'], [54.49, 'DD'], [50, 'DD'], [49.5, 'DD'], [49.49, 'FD'], [40, 'FD'], [39.5, 'FD'],
          [39.49, 'FF'], [0, 'FF']] as list($puan, $harf)) {
    esit(harfNotu($puan)['harf'], $harf, "$puan puan");
}
esit(harfNotu(77)['katsayi'], 3.0, 'BB katsayısı');
esit(harfNotu(56)['katsayi'], 1.5, 'DC katsayısı');

grup('Başarı notu');
esit(basariNotu(70.0, 80.0, 60.0, null), 66.25, 'varsayılan oran (37,5 / 12,5 / 50)');
esit(basariNotu(70.0, 80.0, 60.0, null, VARSAYILAN_AGIRLIK), 66.25, 'varsayılan oran açıkça verilince');
esit(basariNotu(70.0, 80.0, 30.0, 80.0), 76.25, 'bütünleme finalin yerine geçer (26,25 + 10 + 40)');
esit(basariNotu(70.0, 80.0, null, 80.0), 76.25, 'yalnız bütünleme girilmişse');
esit(basariNotu(70.0, 80.0, 60.0, null, ['vize' => 25, 'odev' => 25, 'final' => 50]), 67.5, '25 / 25 / 50');
esit(basariNotu(50.0, null, 70.0, null, ['vize' => 40, 'odev' => 0, 'final' => 60]), 62.0, 'ödevsiz ders: ödev gerekmez');
esit(basariNotu(null, 90.0, 70.0, null, ['vize' => 0, 'odev' => 30, 'final' => 70]), 76.0, 'vizesiz ders: vize gerekmez');
esit(basariNotu(50.0, null, 70.0, null), null, 'ödev oranı varken ödev eksik');
esit(basariNotu(null, 50.0, 70.0, null), null, 'vize eksik');
esit(basariNotu(50.0, 50.0, null, null), null, 'final ve bütünleme eksik');
esit(basariNotu(100.0, 100.0, 100.0, null), 100.0, 'tam puan');
esit(basariNotu(0.0, 0.0, 0.0, null), 0.0, 'sıfır');
esit(basariNotu(33.33, 0.0, 0.0, null), 12.5, 'iki haneye yuvarlama (12,49875 -> 12,5)');
esit(basariNotu(33.0, 67.0, 51.0, null), 46.25, 'karışık notlar (12,375 + 8,375 + 25,5)');

grup('Finalden gereken not');
$g = gerekenFinaller(70.0, 80.0);
esit(array_keys($g), ['AA', 'BA', 'BB', 'CB', 'CC', 'DC'], 'hedef harfler (DD ve altı yok)');
esit($g['AA'], null, 'AA imkânsız (107 gerekir)');
esit($g['BA'], 97, 'BA için 84,5 yeter: 96,5 -> 97');
esit($g['BB'], 77, 'BB için 74,5 yeter: 76,5 -> 77');
esit($g['CC'], 47, 'CC için 59,5 yeter: 46,5 -> 47');
esit(gerekenFinaller(60.0, 80.0)['CC'], 54, 'tam 54 çıkınca 55 olmamalı (kayan nokta)');
esit(gerekenFinaller(70.0, 80.0, ['vize' => 25, 'odev' => 25, 'final' => 50])['BB'], 74, '25 / 25 / 50 ile BB');
esit(gerekenFinaller(40.0, null, ['vize' => 40, 'odev' => 0, 'final' => 60])['CC'], 73, 'ödevsiz ders CC (72,5 -> 73)');

// Gereken not her durumda tam yeterli olmalı: o notla harfe ulaşılır, bir eksiğiyle ulaşılamaz
$sira = array_column(HARF_TABLOSU, 1);
$hatali = 0;
foreach ([[37.5, 12.5, 50], [25, 25, 50], [40, 0, 60], [30, 20, 50], [33.33, 16.67, 50]] as list($av, $ao, $af)) {
    $agirlik = ['vize' => $av, 'odev' => $ao, 'final' => $af];
    for ($vize = 0; $vize <= 100; $vize += 7) {
        for ($odev = 0; $odev <= 100; $odev += 9) {
            foreach (gerekenFinaller((float)$vize, (float)$odev, $agirlik) as $harf => $gereken) {
                if ($gereken === null) {
                    $ulasilir = array_search(harfNotu(basariNotu((float)$vize, (float)$odev, 100.0, null, $agirlik))['harf'], $sira) <= array_search($harf, $sira);
                    $hatali += $ulasilir ? 1 : 0;
                    continue;
                }
                $yeter = array_search(harfNotu(basariNotu((float)$vize, (float)$odev, (float)$gereken, null, $agirlik))['harf'], $sira) <= array_search($harf, $sira);
                $eksik = $gereken > 0 && array_search(harfNotu(basariNotu((float)$vize, (float)$odev, (float)$gereken - 1, null, $agirlik))['harf'], $sira) <= array_search($harf, $sira);
                $hatali += (!$yeter || $eksik) ? 1 : 0;
            }
        }
    }
}
esit($hatali, 0, 'gereken final tam yeterli, bir eksiği yetmez (5 oran × 180 vize/ödev çifti)');
esit(gerekenFinaller(100.0, 100.0, ['vize' => 50, 'odev' => 10, 'final' => 40])['DC'], 0, 'zaten geçiyorsa 0');
esit(gerekenFinaller(100.0, 100.0, ['vize' => 50, 'odev' => 10, 'final' => 40])['CC'], 0, 'tam sınırda 0');
esit(gerekenFinaller(0.0, 0.0)['DC'], null, 'DC bile imkânsız (110 gerekir)');
esit(gerekenFinaller(50.0, null), null, 'ödev eksikken hesaplanmaz');

grup('Oran kuralları');
esit(agirlikHatasi(37.5, 12.5, 50.0), null, 'varsayılan geçerli');
esit(agirlikHatasi(40.0, 0.0, 60.0), null, 'ödev 0 geçerli');
esit(agirlikHatasi(33.33, 33.33, 33.34), null, 'ondalıklı toplam 100');
esit(agirlikHatasi(30.0, 30.0, 30.0), 'Oranların toplamı 100 olmalı (şu an 90).', 'toplam 90');
esit(agirlikHatasi(50.0, 50.0, 0.0), 'Final oranı 0 olamaz.', 'final 0');
esit(agirlikHatasi(false, 50.0, 50.0), 'Her oran 0 ile 100 arasında bir sayı olmalı.', 'geçersiz sayı');
esit(agirlikHatasi(null, 50.0, 50.0), 'Her oran 0 ile 100 arasında bir sayı olmalı.', 'boş');
esit(varsayilanAgirlikMi(VARSAYILAN_AGIRLIK), true, 'varsayılan tanınır');
esit(varsayilanAgirlikMi(['vize' => 25, 'odev' => 25, 'final' => 50]), false, 'özel oran tanınır');
esit(agirlikGoster(VARSAYILAN_AGIRLIK), '37,5 / 12,5 / 50', 'oran gösterimi');
foreach (HAZIR_AGIRLIKLAR as $ad => $h) {
    esit(agirlikHatasi((float)$h[0], (float)$h[1], (float)$h[2]), null, "hazır seçenek geçerli: $ad");
}

grup('Not girişi (notDegeri)');
foreach ([['70', 70.0], ['65,5', 65.5], [' 80 ', 80.0], ['0', 0.0], ['100', 100.0], ['12.345', 12.35],
          ['', null], ['   ', null], ['abc', false], ['-1', false], ['100.01', false], ['1e2', 100.0], ['70a', false]] as list($girdi, $beklenen)) {
    esit(notDegeri($girdi), $beklenen, "'$girdi'");
}

grup('Ders durumu');
esit(dersDurumu('CC', null), 'Geçti', 'CC geçer');
esit(dersDurumu('DC', null), 'Şartlı', 'DC, ortalama belli değilken şartlı');
esit(dersDurumu('DC', 2.50), 'Geçti (DC)', 'DC, ANO 2,50');
esit(dersDurumu('DC', 2.49), 'Kaldı (DC)', 'DC, ANO 2,49');
esit(dersDurumu('DD', 3.00), 'Kaldı', 'DD kalır');

grup('Ortalamalar (ANO, AGNO, grafik)');
esit(agirlikliOrtalama([['akts' => 5, 'katsayi' => 4.0], ['akts' => 5, 'katsayi' => 3.0]]), 3.5, 'eşit AKTS');
esit(agirlikliOrtalama([['akts' => 4, 'katsayi' => 4.0], ['akts' => 5, 'katsayi' => 3.0]]), 3.44, 'farklı AKTS (31 / 9)');
esit(agirlikliOrtalama([]), null, 'ders yoksa ortalama yok');
// Ders 1 önce FF, sonra tekrar alınıp BB; ders 2 AA; ders 3'ün notu kesinleşmedi
$kayitlar = [
    ['ders_id' => 1, 'donem' => '2026-2027 Güz', 'akts' => 5, 'katsayi' => 3.0],
    ['ders_id' => 1, 'donem' => '2025-2026 Güz', 'akts' => 5, 'katsayi' => 0.0],
    ['ders_id' => 2, 'donem' => '2025-2026 Güz', 'akts' => 4, 'katsayi' => 4.0],
    ['ders_id' => 3, 'donem' => '2026-2027 Güz', 'akts' => 6, 'katsayi' => null],
];
esit(donemOrtalamasi($kayitlar, '2025-2026 Güz'), 1.78, 'eski dönem ANO (16 / 9)');
esit(donemOrtalamasi($kayitlar, '2026-2027 Güz'), 3.0, 'kesinleşmemiş ders ANO\'ya girmez');
esit(donemOrtalamasi($kayitlar, '2024-2025 Bahar'), null, 'kaydı olmayan dönem');
esit(genelOrtalama($kayitlar), 3.44, 'AGNO: tekrar alınan derste son not');
esit(donemGecmisi($kayitlar), [
    ['donem' => '2025-2026 Güz', 'ano' => 1.78, 'agno' => 1.78],
    ['donem' => '2026-2027 Güz', 'ano' => 3.0, 'agno' => 3.44],
], 'grafik verisi eskiden yeniye');

grup('Dönemler ve gösterim');
esit(donemAnahtari('2025-2026 Güz') < donemAnahtari('2025-2026 Bahar'), true, 'Güz, Bahar\'dan önce');
esit(donemAnahtari('2025-2026 Bahar') < donemAnahtari('2025-2026 Yaz'), true, 'Bahar, Yaz\'dan önce');
esit(donemAnahtari('2025-2026 Yaz') < donemAnahtari('2026-2027 Güz'), true, 'Yaz, sonraki Güz\'den önce');
esit(in_array(varsayilanDonem(), donemSecenekleri(), true), true, 'varsayılan dönem listede');
esit(count(array_filter(donemSecenekleri(), function ($d) {
    return !preg_match('/^\d{4}-\d{4} (Güz|Bahar|Yaz)$/u', $d);
})), 0, 'bütün dönem adları doğru biçimde');
esit(notGoster(66.25), '66,25', 'not gösterimi');
esit(notGoster(70.0), '70', 'tam sayı not');
esit(notGoster(65.5), '65,5', 'tek ondalık');
esit(notGoster(null), '–', 'boş not');
esit(ortalamaGoster(3.5), '3,50', 'ortalama iki hane');
esit(ortalamaGoster(null), '–', 'boş ortalama');

grup('Kredi ile ortalama');
esit(krediDegeri(''), null, 'boş kredi null');
esit(krediDegeri('3'), 3.0, 'tam sayı kredi');
esit(krediDegeri('2,5'), 2.5, 'virgüllü kredi');
esit(krediDegeri('0'), false, '0 kredi geçersiz');
esit(krediDegeri('31'), false, '30 üstü geçersiz');
esit(krediDegeri('2,55'), false, 'iki ondalık geçersiz');
esit(krediDegeri('abc'), false, 'yazı geçersiz');
esit(krediGoster(2.0), '2', 'kredi gösterimi');
esit(krediGoster(2.5), '2,5', 'ondalıklı kredi gösterimi');
esit(krediGoster(null), '?', 'bilinmeyen kredi');
esit(carpanBul(['kredi' => 4.0, 'akts' => 6], 'kredi'), [4.0, false], 'kredi seçiliyse kredi');
esit(carpanBul(['kredi' => 4.0, 'akts' => 6], 'akts'), [6.0, false], 'AKTS seçiliyse AKTS');
esit(carpanBul(['kredi' => null, 'akts' => 6], 'kredi'), [6.0, true], 'kredi bilinmiyorsa AKTS, eksik işaretli');
esit(carpanBul(['kredi' => null, 'akts' => 6], 'akts'), [6.0, false], 'AKTS seçiliyken kredi eksikliği önemsiz');
// Kredi ve AKTS'si farklı dersler: ortalama seçime göre değişir (uydurma örnek)
$ornek = [['kredi' => 5.0, 'akts' => 6, 'katsayi' => 2.5], ['kredi' => 4.0, 'akts' => 6, 'katsayi' => 0.0],
          ['kredi' => 2.0, 'akts' => 2, 'katsayi' => 3.0], ['kredi' => 3.0, 'akts' => 5, 'katsayi' => 0.5]];
$ileTur = function ($tur) use ($ornek) {
    return array_map(function ($d) use ($tur) { $d['carpan'] = carpanBul($d, $tur)[0]; return $d; }, $ornek);
};
esit(agirlikliOrtalama($ileTur('kredi')), 1.43, 'krediyle: (12,5 + 0 + 6 + 1,5) / 14 = 1,43');
esit(agirlikliOrtalama($ileTur('akts')), 1.24, 'AKTS ile: (15 + 0 + 6 + 2,5) / 19 = 1,24');
esit(agirlikliOrtalama([['akts' => 5, 'katsayi' => 3.0]]), 3.0, 'çarpan yoksa AKTS kullanılır (eski çağrılar)');
