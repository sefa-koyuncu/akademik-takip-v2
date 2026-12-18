<?php
require 'config.php';
girisGerekli();
$kid = kullaniciId();

// Kullanıcıya ait bir ders kaydını getirir (başkasının kaydına erişimi engeller)
function kayitBul(PDO $db, $kayitId, $kid)
{
    $s = $db->prepare(
        'SELECT od.id, od.donem, d.id AS ders_id, d.ders_kodu, d.ders_adi, d.akts, d.kredi
         FROM ogrenci_dersler od JOIN dersler d ON d.id = od.ders_id
         WHERE od.id = ? AND od.kullanici_id = ?'
    );
    $s->execute([$kayitId, $kid]);
    return $s->fetch();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfKontrol();
    $islem = $_POST['islem'] ?? '';

    if ($islem === 'ekle' || $islem === 'guncelle') {
        $kod   = strtoupper(preg_replace('/\s+/', '', $_POST['ders_kodu'] ?? ''));
        $ad    = trim($_POST['ders_adi'] ?? '');
        $akts  = (int)($_POST['akts'] ?? 0);
        $kredi = krediDegeri($_POST['kredi'] ?? ''); // isteğe bağlı; boşsa null
        $donem = $_POST['donem'] ?? '';

        // Ortak havuzdaki ders adı ve AKTS'yi güncellemede yalnızca yönetici değiştirebilir;
        // öğrenci kendi kaydının sadece dönemini değiştirir.
        $dersBilgisiGerekli = ($islem === 'ekle' || yoneticiMi());

        if (($dersBilgisiGerekli && ($ad === '' || $akts < 1 || $akts > 30))
            || $kredi === false
            || !in_array($donem, donemSecenekleri(), true)
            || ($islem === 'ekle' && !preg_match('/^[A-Z0-9]{2,20}$/', $kod))) {
            mesaj('Lütfen ders kodu, ders adı, AKTS (1-30), kredi (0,5-30 ya da boş) ve dönem bilgilerini doğru girin.', 'hata');
            yonlendir('dersler.php');
        }

        if ($islem === 'ekle') {
            $db->beginTransaction();
            // Ders havuzda varsa onu kullan, yoksa ekle
            $s = $db->prepare('SELECT id FROM dersler WHERE ders_kodu = ?');
            $s->execute([$kod]);
            $dersId = $s->fetchColumn();
            if (!$dersId) {
                $db->prepare('INSERT INTO dersler (ders_kodu, ders_adi, akts, kredi) VALUES (?, ?, ?, ?)')
                   ->execute([$kod, $ad, $akts, $kredi]);
                $dersId = $db->lastInsertId();
            } elseif ($kredi !== null) {
                // Havuzdaki dersin kredisi bilinmiyorsa girilen yazılır (bilineni değiştirmez)
                $db->prepare('UPDATE dersler SET kredi = ? WHERE id = ? AND kredi IS NULL')->execute([$kredi, $dersId]);
            }
            $s = $db->prepare('SELECT COUNT(*) FROM ogrenci_dersler WHERE kullanici_id = ? AND ders_id = ? AND donem = ?');
            $s->execute([$kid, $dersId, $donem]);
            if ($s->fetchColumn() > 0) {
                $db->rollBack();
                mesaj('Bu dersi bu dönem için zaten eklemişsiniz.', 'hata');
                yonlendir('dersler.php?donem=' . urlencode($donem));
            }
            $db->prepare('INSERT INTO ogrenci_dersler (kullanici_id, ders_id, donem) VALUES (?, ?, ?)')
               ->execute([$kid, $dersId, $donem]);
            $db->prepare('INSERT INTO notlar (ogrenci_ders_id) VALUES (?)')->execute([$db->lastInsertId()]);
            $db->commit();
            mesaj($kod . ' dersi eklendi.');
        } else {
            $kayit = kayitBul($db, (int)($_POST['kayit_id'] ?? 0), $kid);
            if (!$kayit) {
                mesaj('Ders kaydı bulunamadı.', 'hata');
                yonlendir('dersler.php');
            }
            if (yoneticiMi()) {
                $db->prepare('UPDATE dersler SET ders_adi = ?, akts = ?, kredi = ? WHERE id = ?')
                   ->execute([$ad, $akts, $kredi, $kayit['ders_id']]);
            } elseif ($kredi !== null) {
                // Öğrenci yalnızca bilinmeyen krediyi doldurabilir
                $db->prepare('UPDATE dersler SET kredi = ? WHERE id = ? AND kredi IS NULL')->execute([$kredi, $kayit['ders_id']]);
            }
            try {
                $db->prepare('UPDATE ogrenci_dersler SET donem = ? WHERE id = ?')->execute([$donem, $kayit['id']]);
            } catch (PDOException $e) {
                mesaj('Bu ders o dönem için zaten kayıtlı.', 'hata');
                yonlendir('dersler.php');
            }
            mesaj($kayit['ders_kodu'] . ' dersi güncellendi.');
        }
        yonlendir('dersler.php?donem=' . urlencode($donem));
    }

    if ($islem === 'sil') {
        $kayit = kayitBul($db, (int)($_POST['kayit_id'] ?? 0), $kid);
        if (!$kayit) {
            mesaj('Ders kaydı bulunamadı.', 'hata');
            yonlendir('dersler.php');
        }
        $db->beginTransaction();
        $db->prepare('DELETE FROM ogrenci_dersler WHERE id = ? AND kullanici_id = ?')->execute([$kayit['id'], $kid]);

        // Ders başka bir dönemde de alınmıyorsa, o derse ait sınav ve ödevler de silinir;
        // çalışma planları silinmez, "Genel" olarak kalır.
        $s = $db->prepare('SELECT COUNT(*) FROM ogrenci_dersler WHERE kullanici_id = ? AND ders_id = ?');
        $s->execute([$kid, $kayit['ders_id']]);
        if ($s->fetchColumn() == 0) {
            $db->prepare('DELETE FROM sinavlar WHERE kullanici_id = ? AND ders_id = ?')->execute([$kid, $kayit['ders_id']]);
            $db->prepare('DELETE FROM odevler WHERE kullanici_id = ? AND ders_id = ?')->execute([$kid, $kayit['ders_id']]);
            $db->prepare('UPDATE calisma_planlari SET ders_id = NULL WHERE kullanici_id = ? AND ders_id = ?')->execute([$kid, $kayit['ders_id']]);
        }
        $db->commit();
        mesaj($kayit['ders_kodu'] . ' dersi; notları, sınavları ve ödevleriyle birlikte silindi.');
        yonlendir('dersler.php');
    }
}

$duzenlenen = isset($_GET['duzenle']) ? kayitBul($db, (int)$_GET['duzenle'], $kid) : null;

$kayitlar = kayitlariGetir($db, $kid);
$donemler = array_unique(array_column($kayitlar, 'donem'));
usort($donemler, function ($a, $b) { return donemAnahtari($b) - donemAnahtari($a); });
$seciliDonem = $_GET['donem'] ?? ($donemler[0] ?? varsayilanDonem());
$listelenen = array_filter($kayitlar, function ($k) use ($seciliDonem) {
    return $seciliDonem === 'tumu' || $k['donem'] === $seciliDonem;
});

$form = $duzenlenen ?: ['ders_kodu' => '', 'ders_adi' => '', 'akts' => '', 'kredi' => null, 'donem' => $seciliDonem === 'tumu' ? varsayilanDonem() : $seciliDonem];

$sayfaBasligi = 'Dersler';
require 'header.php';
?>
<h1>Dersler</h1>

<section class="kart">
    <h2><?= $duzenlenen ? e($duzenlenen['ders_kodu']) . ' dersini düzenle' : 'Ders ekle' ?></h2>
    <form method="post" class="form form-satir">
        <?= csrfAlan() ?>
        <input type="hidden" name="islem" value="<?= $duzenlenen ? 'guncelle' : 'ekle' ?>">
        <?php if ($duzenlenen): ?>
            <input type="hidden" name="kayit_id" value="<?= (int)$duzenlenen['id'] ?>">
        <?php endif; ?>
        <label>Ders Kodu
            <input type="text" name="ders_kodu" value="<?= e($form['ders_kodu']) ?>" placeholder="BIL203"
                   <?= $duzenlenen ? 'disabled' : 'required' ?>>
        </label>
        <?php $dersBilgisiKilitli = $duzenlenen && !yoneticiMi(); ?>
        <label class="genis">Ders Adı
            <input type="text" name="ders_adi" value="<?= e($form['ders_adi']) ?>" placeholder="Web Programlama"
                   <?= $dersBilgisiKilitli ? 'disabled' : 'required' ?>>
        </label>
        <label>AKTS
            <input type="number" name="akts" value="<?= e($form['akts']) ?>" min="1" max="30"
                   <?= $dersBilgisiKilitli ? 'disabled' : 'required' ?>>
        </label>
        <?php $krediKilitli = $dersBilgisiKilitli && $form['kredi'] !== null; ?>
        <label>Kredi
            <input type="text" inputmode="decimal" name="kredi" value="<?= $form['kredi'] === null ? '' : e(krediGoster($form['kredi'])) ?>"
                   placeholder="ör. 3" class="girdi-kisa" <?= $krediKilitli ? 'disabled' : '' ?>>
        </label>
        <label>Dönem
            <select name="donem">
                <?php foreach (donemSecenekleri() as $d): ?>
                    <option <?= $d === $form['donem'] ? 'selected' : '' ?>><?= e($d) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <button type="submit" class="dugme"><?= $duzenlenen ? 'Kaydet' : 'Ekle' ?></button>
        <?php if ($duzenlenen): ?>
            <a href="dersler.php" class="dugme dugme-ikincil">Vazgeç</a>
        <?php endif; ?>
    </form>
    <?php if ($dersBilgisiKilitli): ?>
        <p class="ipucu">Ders adı, AKTS ve kredi tüm öğrenciler için ortaktır, yalnızca yönetici değiştirebilir. Burada dersin dönemini değiştirebilir<?= $krediKilitli ? '' : ', kredisi bilinmiyorsa girebilir' ?>sin.</p>
    <?php elseif ($duzenlenen): ?>
        <p class="ipucu">Yönetici olarak ders adını ve AKTS'yi değiştirirsen bu dersi alan tüm öğrenciler etkilenir.</p>
    <?php endif; ?>
    <?php if (!$duzenlenen): ?>
        <p class="ipucu">Aynı ders kodu daha önce sisteme eklenmişse mevcut ders bilgileri kullanılır. Kredi isteğe bağlıdır; OBS ortalaması krediyle hesaplandığı için girmen önerilir (transkriptte yazar).</p>
    <?php endif; ?>
</section>

<section class="kart">
    <div class="kart-baslik">
        <h2>Kayıtlı dersler</h2>
        <form method="get" class="donem-sec">
            <select name="donem" data-otomatik-gonder>
                <option value="tumu" <?= $seciliDonem === 'tumu' ? 'selected' : '' ?>>Tüm dönemler</option>
                <?php foreach ($donemler as $d): ?>
                    <option <?= $d === $seciliDonem ? 'selected' : '' ?>><?= e($d) ?></option>
                <?php endforeach; ?>
            </select>
        </form>
    </div>
    <?php if (!$listelenen): ?>
        <p class="bos">Bu dönem için kayıtlı ders yok. Yukarıdaki formdan ders ekleyebilirsiniz.</p>
    <?php else: ?>
        <div class="tablo-kap">
            <table class="tablo">
                <thead>
                <tr><th>Kod</th><th>Ders Adı</th><th>Kredi</th><th>AKTS</th><th>Dönem</th><th>Harf</th><th></th></tr>
                </thead>
                <tbody>
                <?php foreach ($listelenen as $k): ?>
                    <tr>
                        <td><strong><?= e($k['ders_kodu']) ?></strong><?php if (!empty($k['tekrar_kaynak_id'])): ?> <span class="rozet" title="Kalındığı için otomatik eklendi">Tekrar</span><?php endif; ?></td>
                        <td><?= e($k['ders_adi']) ?></td>
                        <td><?= e(krediGoster($k['kredi'])) ?></td>
                        <td><?= (int)$k['akts'] ?></td>
                        <td><?= e($k['donem']) ?></td>
                        <td><?= $k['harf'] ? '<span class="harf harf-' . e($k['harf']) . '">' . e($k['harf']) . '</span>' : '–' ?></td>
                        <td class="islemler">
                            <a href="notlar.php?donem=<?= urlencode($k['donem']) ?>" class="dugme dugme-kucuk dugme-ikincil">Notlar</a>
                            <a href="dersler.php?duzenle=<?= (int)$k['kayit_id'] ?>" class="dugme dugme-kucuk dugme-ikincil">Düzenle</a>
                            <form method="post" data-onay="<?= e($k['ders_kodu']) ?> dersi silinsin mi? Bu dersin notları, sınavları ve ödevleri de silinecek.">
                                <?= csrfAlan() ?>
                                <input type="hidden" name="islem" value="sil">
                                <input type="hidden" name="kayit_id" value="<?= (int)$k['kayit_id'] ?>">
                                <button type="submit" class="dugme dugme-kucuk dugme-tehlike">Sil</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php require 'footer.php'; ?>
