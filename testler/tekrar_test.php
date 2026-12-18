<?php
// Kalınan derslerin otomatik tekrarı testleri. testler/calistir.php ile çalıştırılır.
// Dönemler bugünün tarihine göre kurulur; testler hangi yıl çalıştırılırsa çalıştırılsın geçerli kalır.
if (!function_exists('esit')) {
    exit;
}

$y = (int)substr(varsayilanDonem(), 0, 4);          // içinde bulunulan akademik yılın başı
$donem = function ($yilFarki, $yariyil) use ($y) {   // ör. (-1, 'Güz') -> geçen yılın Güz dönemi
    return ($y + $yilFarki) . '-' . ($y + $yilFarki + 1) . ' ' . $yariyil;
};
$simdiki = varsayilanDonem();
$yariyil = mb_substr($simdiki, 10);                  // Güz, Bahar ya da Yaz

// Test kaydı: [id, ders, dönem, vize, ödev, final] + isteğe bağlı alanlar
$kayit = function ($id, $ders, $donem, $vize, $odev, $final, array $ek = []) {
    return notSonucu(array_merge([
        'kayit_id' => (string)$id, 'ders_id' => (string)$ders, 'ders_kodu' => 'D' . $ders, 'donem' => $donem,
        'akts' => 5, 'vize' => $vize, 'odev' => $odev, 'final' => $final, 'butunleme' => null,
        'agirlik' => VARSAYILAN_AGIRLIK, 'transkript_ort' => null, 'transkript_harf' => null,
        'tekrar_islendi' => '0', 'tekrar_kaynak_id' => null,
    ], $ek));
};
$ozet = function (array $plan) {
    return [
        'ekle' => array_map(function ($e) { return $e['kaynak']['ders_kodu'] . ' -> ' . $e['donem']; }, $plan['ekle']),
        'isaretle' => $plan['isaretle'],
        'cikar' => array_map(function ($c) { return $c['kayit']['ders_kodu'] . ' ' . $c['kayit']['donem']; }, $plan['cikar']),
    ];
};

grup('Tekrar: kalınan ders');
$gecenGuz = $donem(-1, 'Güz');
$k = [$kayit(1, 1, $gecenGuz, 20.0, 20.0, 20.0), $kayit(2, 2, $gecenGuz, 90.0, 90.0, 90.0)];
esit(kaldiMi($k[0], $k), true, 'FF kalır');
esit(kaldiMi($k[1], $k), false, 'AA geçer');
esit(kaldiMi($kayit(3, 3, $gecenGuz, 50.0, 50.0, null), []), false, 'notu kesinleşmemiş ders kalmış sayılmaz');
esit(kaldiMi($kayit(3, 3, $gecenGuz, 50.0, 50.0, 50.0), []), true, 'DD kalır');
$dc = [$kayit(1, 1, $gecenGuz, 56.0, 56.0, 56.0), $kayit(2, 2, $gecenGuz, 62.0, 62.0, 62.0)];   // DC + CC -> ANO 1,75
esit(kaldiMi($dc[0], $dc), true, 'DC, ANO 2,50 altındaysa kalır');
$dc = [$kayit(1, 1, $gecenGuz, 56.0, 56.0, 56.0), $kayit(2, 2, $gecenGuz, 95.0, 95.0, 95.0)];   // DC + AA -> ANO 2,75
esit(kaldiMi($dc[0], $dc), false, 'DC, ANO 2,50 ve üstündeyse geçer');
$dc[] = $kayit(4, 4, $gecenGuz, 10.0, 10.0, null);
esit(kaldiMi($dc[0], $dc), false, 'DC, dönem tamamlanmadan kalmış sayılmaz');
esit(kaldiMi($kayit(5, 5, $gecenGuz, null, null, null, ['transkript_ort' => '20', 'transkript_harf' => 'DZ']), []), true, 'transkriptten DZ kalır');

grup('Tekrar: hedef dönem');
esit(tekrarDonemi($donem(-1, 'Güz'), $donem(0, 'Güz')), $donem(0, 'Güz'), 'geçen yılın Güz\'ü -> bu yılın Güz\'ü');
esit(tekrarDonemi($donem(0, 'Güz'), $donem(0, 'Güz')), $donem(1, 'Güz'), 'bu yılın Güz\'ü -> gelecek yılın Güz\'ü');
esit(tekrarDonemi($donem(-1, 'Bahar'), $donem(0, 'Güz')), $donem(0, 'Bahar'), 'Bahar -> sonraki yılın Bahar\'ı');
esit(tekrarDonemi($donem(-3, 'Güz'), $donem(0, 'Güz')), $donem(0, 'Güz'), 'eski dönem geçmişe değil, gelecek ilk Güz\'e');
esit(tekrarDonemi($donem(-1, 'Yaz'), $donem(0, 'Güz')), null, 'Yaz okulu eklenmez');
esit(tekrarDonemi($donem(1, 'Güz'), $donem(0, 'Güz')), null, 'seçilebilir dönemlerin dışı eklenmez');

grup('Tekrar: plan');
$hedefGuz = tekrarDonemi($gecenGuz, $simdiki);
$k = [$kayit(1, 1, $gecenGuz, 20.0, 20.0, 20.0), $kayit(2, 2, $gecenGuz, 90.0, 90.0, 90.0)];
esit($ozet(tekrarPlani($k, $simdiki)), ['ekle' => ['D1 -> ' . $hedefGuz], 'isaretle' => [], 'cikar' => []], 'kalınan ders eklenir, geçilen eklenmez');

$k[0] = $kayit(1, 1, $gecenGuz, 20.0, 20.0, 20.0, ['tekrar_islendi' => '1']);
esit($ozet(tekrarPlani($k, $simdiki)), ['ekle' => [], 'isaretle' => [], 'cikar' => []], 'işlenmiş (öğrencinin çıkardığı) ders tekrar eklenmez');

$k = [$kayit(1, 1, $donem(-2, 'Güz'), 20.0, 20.0, 20.0), $kayit(2, 1, $donem(-2, 'Bahar'), null, null, null)];
esit($ozet(tekrarPlani($k, $simdiki)), ['ekle' => [], 'isaretle' => ['1'], 'cikar' => []], 'sonradan zaten alınmışsa eklenmez, yalnız işaretlenir');

$k = [$kayit(1, 1, $gecenGuz, 20.0, 20.0, 20.0), $kayit(2, 1, $hedefGuz, 20.0, 20.0, 20.0, ['tekrar_kaynak_id' => '1'])];
esit($ozet(tekrarPlani($k, $simdiki))['isaretle'], ['1'], 'iki kez kalınca ilk kayıt işaretlenir');
esit(count(tekrarPlani($k, $simdiki)['ekle']), $hedefGuz === tekrarDonemi($hedefGuz, $simdiki) ? 0 : 1,
    'ikinci kalış da bir sonraki yıla eklenir (seçilebilir dönemdeyse)');

grup('Tekrar: sonradan geçilince');
$gecti = $kayit(1, 1, $gecenGuz, 60.0, 60.0, 20.0, ['butunleme' => 90.0, 'tekrar_islendi' => '1']);   // 22,5 + 7,5 + 45 = 75 -> BB
$eklenen = $kayit(2, 1, $hedefGuz, null, null, null, ['tekrar_kaynak_id' => '1']);
esit($ozet(tekrarPlani([$gecti, $eklenen], $simdiki)), ['ekle' => [], 'isaretle' => [], 'cikar' => ['D1 ' . $hedefGuz]],
    'bütünlemeyle geçince notsuz eklenen ders çıkarılır');
$eklenen = $kayit(2, 1, $hedefGuz, 60.0, null, null, ['tekrar_kaynak_id' => '1']);
esit(tekrarPlani([$gecti, $eklenen], $simdiki)['cikar'], [], 'eklenen derse not girildiyse çıkarılmaz');
$kalan = $kayit(1, 1, $gecenGuz, 20.0, 20.0, 20.0, ['tekrar_islendi' => '1']);
$eklenen = $kayit(2, 1, $hedefGuz, null, null, null, ['tekrar_kaynak_id' => '1']);
esit(tekrarPlani([$kalan, $eklenen], $simdiki)['cikar'], [], 'hâlâ kalınmışsa çıkarılmaz');

grup('Tekrar: arada geçilen ders');
// Kalınan ders otomatik eklendi, sonra aradaki dönem (ör. transkript sonradan aktarılınca) geçilmiş göründü
$ilk = $donem(-2, 'Güz'); $ara = $donem(-1, 'Güz'); $hedef = tekrarDonemi($ilk, $simdiki);
$kalinan = $kayit(1, 1, $ilk, 20.0, 20.0, 20.0, ['tekrar_islendi' => '1']);
$gecilen = $kayit(2, 1, $ara, 70.0, 70.0, 70.0);
$eklenen = $kayit(3, 1, $hedef, null, null, null, ['tekrar_kaynak_id' => '1']);
$plan = tekrarPlani([$kalinan, $gecilen, $eklenen], $simdiki);
esit($ozet($plan), ['ekle' => [], 'isaretle' => [], 'cikar' => ['D1 ' . $hedef]], 'arada geçilmişse notsuz eklenen ders çıkarılır');
esit($plan['cikar'][0]['gecilen']['donem'], $ara, 'çıkarma sebebi aradaki geçilen dönem');
$eklenenNotlu = $kayit(3, 1, $hedef, 50.0, null, null, ['tekrar_kaynak_id' => '1']);
esit(tekrarPlani([$kalinan, $gecilen, $eklenenNotlu], $simdiki)['cikar'], [], 'not girildiyse çıkarılmaz');
$aradaKalinan = $kayit(2, 1, $ara, 20.0, 20.0, 20.0, ['tekrar_islendi' => '1']);
esit(tekrarPlani([$kalinan, $aradaKalinan, $eklenen], $simdiki)['cikar'], [], 'arada yine kalındıysa çıkarılmaz');
