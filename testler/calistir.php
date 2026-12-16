<?php
// Otomatik testler. Veritabanı gerektirmez.
// Çalıştırmak için web klasöründe:   php testler/calistir.php
//
// testler/ içindeki her *_test.php dosyası çalıştırılır. Node.js kuruluysa
// js/app.js içindeki not hesabının PHP ile aynı sonucu verdiği de denetlenir.

if (PHP_SAPI !== 'cli') { // Tarayıcıdan açılamaz
    http_response_code(404);
    exit;
}

require __DIR__ . '/../hesaplama.php';
require __DIR__ . '/../obs.php';

$GLOBALS['sonuc'] = ['gecen' => 0, 'kalan' => 0];

function grup($ad)
{
    echo "\n$ad\n";
}

// Sayılar küçük kayan nokta farkıyla, diğer değerler birebir karşılaştırılır
function esit($gercek, $beklenen, $aciklama)
{
    $ayni = (is_float($gercek) || is_int($gercek)) && (is_float($beklenen) || is_int($beklenen))
        ? abs($gercek - $beklenen) < 1e-9
        : $gercek === $beklenen;
    if ($ayni) {
        $GLOBALS['sonuc']['gecen']++;
        return;
    }
    $GLOBALS['sonuc']['kalan']++;
    echo "  HATA  $aciklama\n        beklenen: " . var_export($beklenen, true) . "\n        gelen:    " . var_export($gercek, true) . "\n";
}

foreach (glob(__DIR__ . '/*_test.php') as $dosya) {
    require $dosya;
}

// JavaScript ile PHP aynı hesabı mı yapıyor?
grup('JavaScript (js/app.js) ile PHP karşılaştırması');
$node = trim((string)shell_exec(stripos(PHP_OS, 'WIN') === 0 ? 'where node 2>NUL' : 'command -v node 2>/dev/null'));
if ($node === '') {
    echo "  ATLANDI  Node.js bulunamadı.\n";
} else {
    $vakalar = [];
    $oranlar = [VARSAYILAN_AGIRLIK, ['vize' => 25, 'odev' => 25, 'final' => 50], ['vize' => 40, 'odev' => 0, 'final' => 60],
                ['vize' => 0, 'odev' => 30, 'final' => 70], ['vize' => 33.33, 'odev' => 33.33, 'final' => 33.34]];
    $notlar = [null, 0.0, 37.5, 49.99, 50.0, 64.5, 77.0, 100.0];
    foreach ($oranlar as $a) {
        foreach ($notlar as $v) {
            foreach ($notlar as $o) {
                foreach ([null, 0.0, 55.0, 85.5, 100.0] as $f) {
                    $b = basariNotu($v, $o, $f, null, $a);
                    $g = gerekenFinaller($v, $o, $a);
                    $vakalar[] = [
                        'oran' => agirlikOranlari($a), 'vize' => $v, 'odev' => $o, 'final' => $f,
                        'basari' => $b, 'harf' => $b === null ? null : harfNotu($b)['harf'],
                        'gereken' => $g === null ? null : array_map(null, array_keys($g), array_values($g)),
                    ];
                }
            }
        }
    }
    $json = tempnam(sys_get_temp_dir(), 'nothesap');
    file_put_contents($json, json_encode(['harfler' => HARF_TABLOSU, 'vakalar' => $vakalar]));
    exec(escapeshellarg($node) . ' ' . escapeshellarg(__DIR__ . '/js_karsilastir.js') . ' '
        . escapeshellarg(__DIR__ . '/../js/app.js') . ' ' . escapeshellarg($json), $cikti, $kod);
    unlink($json);
    $satirlar = array_filter($cikti, 'strlen');
    $ozet = array_pop($satirlar); // son satır: "gecen kalan"
    foreach ($satirlar as $s) {
        echo "  $s\n";
    }
    list($g, $k) = array_map('intval', explode(' ', (string)$ozet) + [0, 1]);
    $GLOBALS['sonuc']['gecen'] += $g;
    $GLOBALS['sonuc']['kalan'] += ($kod === 0 || $k) ? $k : 1;
    echo '  ' . count($vakalar) . " vaka denendi.\n";
}

$s = $GLOBALS['sonuc'];
echo "\n" . ($s['kalan'] ? "BAŞARISIZ: {$s['kalan']} hata, {$s['gecen']} başarılı" : "TAMAM: {$s['gecen']} kontrolün hepsi başarılı") . "\n";
exit($s['kalan'] ? 1 : 0);
