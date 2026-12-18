<?php
require 'config.php';
yoneticiGerekli();
$kid = kullaniciId();

// Silinebilecek bir kullanıcıyı ve silinecek verilerinin sayısını getirir.
// Kendisi ve yöneticiler silinemez; silinemiyorsa hata metni döner.
function silinecekKullanici(PDO $db, $hedefId, $kid)
{
    if ($hedefId === $kid) {
        return 'Kendi hesabını buradan silemezsin, Profil sayfasını kullan.';
    }
    $s = $db->prepare('SELECT id, ad_soyad, ogrenci_no, rol FROM kullanicilar WHERE id = ?');
    $s->execute([$hedefId]);
    $k = $s->fetch();
    if (!$k) {
        return 'Kullanıcı bulunamadı.';
    }
    if ($k['rol'] === 'yonetici') {
        return 'Yöneticiler silinemez. Önce yöneticiliğini kaldır.';
    }
    $sayilar = [
        'ders kaydı'  => 'SELECT COUNT(*) FROM ogrenci_dersler WHERE kullanici_id = ?',
        'not'         => 'SELECT COUNT(*) FROM notlar n JOIN ogrenci_dersler od ON od.id = n.ogrenci_ders_id
                          WHERE od.kullanici_id = ? AND (n.vize IS NOT NULL OR n.odev IS NOT NULL OR n.final IS NOT NULL OR n.butunleme IS NOT NULL)',
        'ödev'        => 'SELECT COUNT(*) FROM odevler WHERE kullanici_id = ?',
        'sınav'       => 'SELECT COUNT(*) FROM sinavlar WHERE kullanici_id = ?',
        'çalışma planı' => 'SELECT COUNT(*) FROM calisma_planlari WHERE kullanici_id = ?',
    ];
    $k['veriler'] = [];
    foreach ($sayilar as $ad => $sql) {
        $s = $db->prepare($sql);
        $s->execute([$hedefId]);
        $k['veriler'][$ad] = (int)$s->fetchColumn();
    }
    return $k;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfKontrol();
    $islem = $_POST['islem'] ?? '';

    // Ortak havuzdaki dersin adını, AKTS'sini ve kredisini günceller (dersi alan herkesi etkiler)
    if ($islem === 'ders_guncelle') {
        $dersId = (int)($_POST['ders_id'] ?? 0);
        $ad     = trim($_POST['ders_adi'] ?? '');
        $akts   = (int)($_POST['akts'] ?? 0);
        $kredi  = krediDegeri($_POST['kredi'] ?? '');
        if ($ad === '' || $akts < 1 || $akts > 30 || $kredi === false) {
            mesaj('Ders adı boş olamaz, AKTS 1-30, kredi 0,5-30 arasında (ya da boş) olmalı.', 'hata');
        } else {
            $s = $db->prepare('UPDATE dersler SET ders_adi = ?, akts = ?, kredi = ? WHERE id = ?');
            $s->execute([$ad, $akts, $kredi, $dersId]);
            mesaj('Ders güncellendi.');
        }
        yonlendir('yonetim.php');
    }

    // Yalnızca hiçbir öğrencinin almadığı ders silinebilir
    if ($islem === 'ders_sil') {
        $dersId = (int)($_POST['ders_id'] ?? 0);
        $s = $db->prepare('SELECT COUNT(*) FROM ogrenci_dersler WHERE ders_id = ?');
        $s->execute([$dersId]);
        if ($s->fetchColumn() > 0) {
            mesaj('Bu dersi alan öğrenciler var, silinemez.', 'hata');
        } else {
            $db->prepare('DELETE FROM dersler WHERE id = ?')->execute([$dersId]);
            mesaj('Ders havuzdan silindi.');
        }
        yonlendir('yonetim.php');
    }

    // Başka bir kullanıcıyı yönetici yapar ya da yetkisini alır.
    // Yönetici kendi yetkisini alamaz; böylece sistem yöneticisiz kalmaz.
    if ($islem === 'rol_degistir') {
        $hedefId = (int)($_POST['kullanici_id'] ?? 0);
        $rol     = $_POST['rol'] ?? '';
        if ($hedefId === $kid) {
            mesaj('Kendi yetkini değiştiremezsin.', 'hata');
        } elseif (!in_array($rol, ['ogrenci', 'yonetici'], true)) {
            mesaj('Geçersiz rol.', 'hata');
        } else {
            $db->prepare('UPDATE kullanicilar SET rol = ? WHERE id = ?')->execute([$rol, $hedefId]);
            mesaj($rol === 'yonetici' ? 'Kullanıcı yönetici yapıldı.' : 'Kullanıcının yöneticiliği kaldırıldı.');
        }
        yonlendir('yonetim.php#kullanicilar');
    }

    // Kullanıcıyı tüm verileriyle siler (ON DELETE CASCADE).
    // Onay için kullanıcının öğrenci numarasının yazılması gerekir.
    if ($islem === 'kullanici_sil') {
        $hedefId = (int)($_POST['kullanici_id'] ?? 0);
        $hedef = silinecekKullanici($db, $hedefId, $kid);
        if (is_string($hedef)) {
            mesaj($hedef, 'hata');
            yonlendir('yonetim.php#kullanicilar');
        }
        if (trim($_POST['onay_no'] ?? '') !== $hedef['ogrenci_no']) {
            mesaj('Öğrenci numarası eşleşmedi, kullanıcı silinmedi.', 'hata');
            yonlendir('yonetim.php?sil=' . $hedefId . '#kullanici-sil');
        }
        $db->prepare('DELETE FROM kullanicilar WHERE id = ?')->execute([$hedefId]);
        mesaj($hedef['ad_soyad'] . ' (' . $hedef['ogrenci_no'] . ') ve tüm verileri silindi.');
        yonlendir('yonetim.php#kullanicilar');
    }
}

// Silme onay ekranı: ?sil=ID
$silinecek = null;
if (isset($_GET['sil'])) {
    $silinecek = silinecekKullanici($db, (int)$_GET['sil'], $kid);
    if (is_string($silinecek)) {
        mesaj($silinecek, 'hata');
        yonlendir('yonetim.php#kullanicilar');
    }
}

$dersler = $db->query(
    'SELECT d.id, d.ders_kodu, d.ders_adi, d.akts, d.kredi, COUNT(DISTINCT od.kullanici_id) AS ogrenci_sayisi
     FROM dersler d LEFT JOIN ogrenci_dersler od ON od.ders_id = d.id
     GROUP BY d.id, d.ders_kodu, d.ders_adi, d.akts, d.kredi
     ORDER BY d.ders_kodu'
)->fetchAll();

$kullanicilar = $db->query(
    'SELECT k.id, k.ad_soyad, k.ogrenci_no, k.rol, k.olusturma, COUNT(od.id) AS ders_sayisi
     FROM kullanicilar k LEFT JOIN ogrenci_dersler od ON od.kullanici_id = k.id
     GROUP BY k.id, k.ad_soyad, k.ogrenci_no, k.rol, k.olusturma
     ORDER BY k.ad_soyad, k.ogrenci_no'
)->fetchAll();

$sayfaBasligi = 'Yönetim';
require 'header.php';
?>
<h1>Yönetim</h1>

<section class="kart">
    <div class="kart-baslik">
        <h2>Ders havuzu</h2>
        <span class="rozet"><?= count($dersler) ?> ders</span>
    </div>
    <p class="ipucu" style="margin:0 0 1rem">Ders adı ve AKTS bu dersi alan tüm öğrenciler için ortaktır. Yalnızca hiçbir öğrencinin almadığı dersler silinebilir.</p>
    <?php if (!$dersler): ?>
        <p class="bos">Havuzda ders yok.</p>
    <?php else: ?>
        <div class="tablo-kap">
            <table class="tablo">
                <thead>
                <tr><th>Kod</th><th>Ders Adı</th><th>Kredi</th><th>AKTS</th><th>Öğrenci</th><th></th></tr>
                </thead>
                <tbody>
                <?php foreach ($dersler as $d): $f = 'ders-' . (int)$d['id']; ?>
                    <tr>
                        <td><strong><?= e($d['ders_kodu']) ?></strong></td>
                        <td><input type="text" name="ders_adi" value="<?= e($d['ders_adi']) ?>" required form="<?= $f ?>" aria-label="<?= e($d['ders_kodu']) ?> ders adı"></td>
                        <td><input type="text" inputmode="decimal" name="kredi" value="<?= $d['kredi'] === null ? '' : e(krediGoster($d['kredi'])) ?>" placeholder="?" form="<?= $f ?>" class="girdi-kisa" aria-label="<?= e($d['ders_kodu']) ?> kredi"></td>
                        <td><input type="number" name="akts" value="<?= (int)$d['akts'] ?>" min="1" max="30" required form="<?= $f ?>" class="girdi-kisa" aria-label="<?= e($d['ders_kodu']) ?> AKTS"></td>
                        <td><?= (int)$d['ogrenci_sayisi'] ?></td>
                        <td class="islemler">
                            <form method="post" id="<?= $f ?>">
                                <?= csrfAlan() ?>
                                <input type="hidden" name="islem" value="ders_guncelle">
                                <input type="hidden" name="ders_id" value="<?= (int)$d['id'] ?>">
                                <button type="submit" class="dugme dugme-kucuk dugme-ikincil">Kaydet</button>
                            </form>
                            <?php if ((int)$d['ogrenci_sayisi'] === 0): ?>
                                <form method="post" data-onay="<?= e($d['ders_kodu']) ?> dersi havuzdan silinsin mi?">
                                    <?= csrfAlan() ?>
                                    <input type="hidden" name="islem" value="ders_sil">
                                    <input type="hidden" name="ders_id" value="<?= (int)$d['id'] ?>">
                                    <button type="submit" class="dugme dugme-kucuk dugme-tehlike">Sil</button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<section class="kart" id="kullanicilar">
    <div class="kart-baslik">
        <h2>Kullanıcılar</h2>
        <span class="rozet"><?= count($kullanicilar) ?> kullanıcı</span>
    </div>
    <div class="tablo-kap">
        <table class="tablo">
            <thead>
            <tr><th>Ad Soyad</th><th>Öğrenci No</th><th>Ders</th><th>Kayıt</th><th>Rol</th><th></th></tr>
            </thead>
            <tbody>
            <?php foreach ($kullanicilar as $k): $yonetici = $k['rol'] === 'yonetici'; ?>
                <tr>
                    <td><?= e($k['ad_soyad']) ?><?= (int)$k['id'] === $kid ? ' <span class="soluk">(sen)</span>' : '' ?></td>
                    <td><?= e($k['ogrenci_no']) ?></td>
                    <td><?= (int)$k['ders_sayisi'] ?></td>
                    <td><?= $k['olusturma'] ? date('d.m.Y', strtotime($k['olusturma'])) : '–' ?></td>
                    <td><span class="rozet<?= $yonetici ? ' rozet-yonetici' : '' ?>"><?= $yonetici ? 'Yönetici' : 'Öğrenci' ?></span></td>
                    <td class="islemler">
                        <?php if ((int)$k['id'] !== $kid): ?>
                            <form method="post" data-onay="<?= e($k['ad_soyad']) ?> <?= $yonetici ? 'öğrenci yapılsın mı?' : 'yönetici yapılsın mı?' ?>">
                                <?= csrfAlan() ?>
                                <input type="hidden" name="islem" value="rol_degistir">
                                <input type="hidden" name="kullanici_id" value="<?= (int)$k['id'] ?>">
                                <input type="hidden" name="rol" value="<?= $yonetici ? 'ogrenci' : 'yonetici' ?>">
                                <button type="submit" class="dugme dugme-kucuk dugme-ikincil"><?= $yonetici ? 'Yöneticiliği Kaldır' : 'Yönetici Yap' ?></button>
                            </form>
                            <?php if (!$yonetici): ?>
                                <a href="yonetim.php?sil=<?= (int)$k['id'] ?>#kullanici-sil" class="dugme dugme-kucuk dugme-tehlike">Sil</a>
                            <?php endif; ?>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<?php if ($silinecek): ?>
<section class="kart kart-tehlike" id="kullanici-sil">
    <h2>Kullanıcıyı sil: <?= e($silinecek['ad_soyad']) ?> (<?= e($silinecek['ogrenci_no']) ?>)</h2>
    <p>Bu kullanıcının hesabı ve şu verileri <strong>kalıcı olarak</strong> silinecek. Bu işlem geri alınamaz.</p>
    <ul class="silinecekler">
        <?php foreach ($silinecek['veriler'] as $ad => $sayi): ?>
            <li><strong><?= $sayi ?></strong> <?= e($ad) ?></li>
        <?php endforeach; ?>
    </ul>
    <form method="post" class="form form-dar">
        <?= csrfAlan() ?>
        <input type="hidden" name="islem" value="kullanici_sil">
        <input type="hidden" name="kullanici_id" value="<?= (int)$silinecek['id'] ?>">
        <label>Onaylamak için öğrenci numarasını yaz: <?= e($silinecek['ogrenci_no']) ?>
            <input type="text" name="onay_no" required autocomplete="off" inputmode="numeric"
                   pattern="<?= e(preg_quote($silinecek['ogrenci_no'], '/')) ?>" title="Öğrenci numarasını aynen yazın">
        </label>
        <div class="islemler" style="justify-content:flex-start">
            <button type="submit" class="dugme dugme-tehlike">Kullanıcıyı Sil</button>
            <a href="yonetim.php#kullanicilar" class="dugme dugme-ikincil">Vazgeç</a>
        </div>
    </form>
</section>
<?php endif; ?>
<?php require 'footer.php'; ?>
