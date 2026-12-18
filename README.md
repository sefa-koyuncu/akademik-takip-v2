# Öğrenci Akademik Planlama ve Takip Sistemi

2026-2027 Güz Dönemi Web Programlama dersi dönem projesi.

Üniversite öğrencilerinin derslerini, notlarını, ödevlerini, sınavlarını ve çalışma planlarını tek yerden takip edebildiği web tabanlı bir sistem. HTML, CSS, JavaScript, PHP ve MySQL ile geliştirilmiştir.

## Özellikler

- **Kullanıcı kaydı ve girişi:** Session tabanlı oturum yönetimi. Şifreler `password_hash` ile saklanır. Şifre en az 8 karakter olmalı, en az bir harf ve bir rakam içermelidir.
- **Şifremi unuttum:** Öğrenci numarası ya da e-postayla, 60 dakika geçerli tek kullanımlık sıfırlama bağlantısı istenir. Bağlantıdaki anahtar veritabanında SHA-256 özeti olarak tutulur. Hesabın kayıtlı olup olmadığı belli edilmez. Yerel geliştirmede e-postalar gönderilmez, proje klasörünün bir üstündeki `eposta_kutusu` klasörüne dosya olarak kaydedilir.
- **Profil:** Ad soyad ve e-posta güncellenir. Şifre, mevcut şifre doğrulanarak değiştirilir. Hesap, şifre ve onayla tüm verileriyle birlikte silinebilir.
- **Dersler:** Ders ekleme, güncelleme ve silme. Dersler ortak bir havuzda tutulur, öğrenciler dönem bazında derslere kaydolur. Öğrenci kendi kaydının dönemini değiştirebilir; ortak ders adı ve AKTS'yi yalnızca yönetici değiştirebilir.
- **Yönetim (yalnızca yönetici):** Ders havuzunu düzenleme, hiçbir öğrencinin almadığı dersleri silme, kullanıcıları listeleme, yönetici yetkisi verip alma ve öğrenci hesaplarını silme. Silmeden önce silinecek veriler gösterilir, onay için öğrenci numarası yazılır. Yönetici kendi yetkisini alamaz, kendini ya da başka bir yöneticiyi buradan silemez; tek yönetici hesabını silemez.
- **Notlar:** Vize, ödev, final ve bütünleme notları girilir. Başarı notu, harf notu ve ders durumu otomatik hesaplanır.
- **Not senaryoları:** Finali girilmemiş dersler için "Beklenen" final notları denenir: tek tıkla hepsini 50-90 yapma, hedef ANO/AGNO için her dersten en az kaç alınması gerektiğini bulma ve senaryoları adıyla kaydedip yükleme (dönem başına en fazla 10). Senaryolar gerçek notları değiştirmez.
- **OBS'den aktarma:** OBS'deki "Özet Not Durumu" tablosu kopyalanıp yapıştırılır; dönem, dersler ve notlar ayrıştırılıp önizleme tablosunda gösterilir, öğrenci kontrol edip kaydeder. Ödev, Kısa Sınav ve Proje notları Ödev alanına yazılır (birden fazlaysa ortalaması alınır). Boş bırakılan not mevcut değeri silmez; bir satırda hata varsa hiçbir şey kaydedilmez. Metin hiçbir yere gönderilmez.
- **Transkript aktarma:** Aynı kutuya OBS transkripti de yapıştırılabilir; site sayfa türünü kendisi tanır. Yan yana duran dönemler ayrılır, her ders kendi dönemine, transkriptteki AKTS ile eklenir. Harfi olan derslerin notu *transkript notu* olarak saklanır ve ortalamaya girer (resmi kayıt olduğu için sitedeki vize/final hesabının yerine geçer). Notu kesinleşmemiş dersler notsuz eklenir; ortalamaya girmeyen harfler (ör. MU) varsayılan olarak seçilmez.
- **Kalınan derslerin tekrarı:** Kalınan ders (DD, FD, FF, DZ; dönem ortalaması 2,50 altındaysa DC) bir sonraki yılın aynı dönemine (Güz → Güz, Bahar → Bahar) otomatik eklenir ve Dersler sayfasında *Tekrar* olarak işaretlenir. Öğrenci istemezse çıkarabilir, ders bir daha eklenmez. Ders sonradan geçilirse (ör. bütünleme) ve eklenen derse henüz not girilmemişse eklenen ders geri çıkarılır. Yaz okulu dersleri otomatik eklenmez.
- **Finalden kaç almalıyım?** Vize ve ödev notuna göre her harf notu için finalden alınması gereken en düşük not gösterilir.
- **Tahmini ortalama:** Beklenen final notları girilerek dönem ortalamasının (ANO) ve genel ortalamanın (AGNO) nasıl değişeceği görülür.
- **DC uyarısı:** Dönem ortalaması 2,50'nin altındaysa DC alınan dersin tekrar edileceği konusunda uyarı verilir.
- **Akademik performans grafiği:** Panelde dönemlere göre ANO ve AGNO değişimi. Üzerine gelince değerler görünür, tablo olarak da açılabilir.
- **Ödevler:** Teslim tarihli ödev ve görev takibi, yüksek/normal/düşük öncelik, kalan ve geciken gün sayısı, tamamlandı işaretleme.
- **Açık / koyu tema:** Üst menüden değiştirilebilir, tercih hatırlanır.
- **Sınav takvimi:** Yaklaşan sınavlar ve geri sayım.
- **Çalışma planı:** Haftalık görünümde kişisel çalışma planı.

## Not hesaplama kuralları

Necmettin Erbakan Üniversitesi Ön Lisans ve Lisans Eğitim-Öğretim ve Sınav Yönetmeliği esas alınmıştır.

**Başarı notu** = Vize × %37,5 + Ödev × %12,5 + Final × %50
(Bütünleme notu girilmişse finalin yerine geçer.)

Oranları farklı olan dersler için öğrenci, Notlar sayfasında dersin altındaki **Oran** bağlantısından kendi ders kaydına özel oran girebilir (hazır seçenekler: 25/25/50, 30/20/50, 40/0/60 ya da özel). Oranların toplamı 100 olmalı, final oranı 0 olamaz; oranı 0 olan not hesaba katılmaz. Oranlar yalnızca o öğrencinin kaydını etkiler. Başarı notu, harf notu, finalden gereken not ve tahmini ortalamalar her dersin kendi oranıyla hesaplanır.

| Puan | Harf | Katsayı | Durum |
|---|---|---|---|
| 90–100 | AA | 4,00 | Geçer |
| 85–89 | BA | 3,50 | Geçer |
| 75–84 | BB | 3,00 | Geçer |
| 70–74 | CB | 2,50 | Geçer |
| 60–69 | CC | 2,00 | Geçer |
| 55–59 | DC | 1,50 | Dönem ortalaması ≥ 2,50 ise geçer |
| 50–54 | DD | 1,00 | Başarısız |
| 40–49 | FD | 0,50 | Başarısız |
| 0–39 | FF | 0,00 | Başarısız |

Puan aralıkları tam sayı olduğundan başarı notu harfe çevrilmeden önce tam sayıya yuvarlanır: ,5 ve üstü yukarı (54,5 → 55 → DC), altı aşağı (54,49 → 54 → DD). "Finalden gereken" not da bu yuvarlamaya göre hesaplanır.

**Ortalama** = Σ(çarpan × katsayı) / Σçarpan, virgülden sonra iki haneye yuvarlanır. Çarpan varsayılan olarak dersin **kredisidir** (OBS ortalamaları krediyle hesaplıyor); Profil sayfasından AKTS seçilebilir (17.08.2026 sonrası yönetmelik AKTS kullanır). Kredisi bilinmeyen derslerde AKTS kullanılır ve uyarı gösterilir. Kredi transkript aktarılırken otomatik alınır ya da ders eklerken girilir. Genel ortalamada tekrar edilen derslerin son notu dikkate alınır.

## Veritabanı

| Tablo | Açıklama |
|---|---|
| `kullanicilar` | Öğrenci hesapları (`rol`: ogrenci / yonetici) |
| `dersler` | Ortak ders havuzu (ders kodu, adı, AKTS) |
| `ogrenci_dersler` | Öğrenci-ders kayıtları (dönem bazında) |
| `notlar` | Vize, ödev, final ve bütünleme notları |
| `odevler` | Ödev ve görevler |
| `sinavlar` | Sınav takvimi |
| `calisma_planlari` | Kişisel çalışma planı |
| `sifre_sifirlama` | Şifre sıfırlama bağlantıları (tek kullanımlık, süreli) |

## Kurulum

Gereksinimler: PHP 7.3 veya üzeri (`pdo_mysql` eklentisi açık), MySQL 8.

1. Veritabanını oluşturun:
   ```
   mysql -u root -p < database.sql
   ```
2. `db_ayar.ornek.php` dosyasını `db_ayar.php` adıyla kopyalayın ve MySQL bilgilerinizi yazın.
3. Proje klasöründe sunucuyu başlatın:
   ```
   php -S localhost:8000
   ```
4. Tarayıcıda http://localhost:8000 adresini açın, kayıt olun ve giriş yapın.
5. İlk yöneticiyi veritabanından atayın (sonrakiler Yönetim sayfasından atanabilir):
   ```sql
   UPDATE kullanicilar SET rol = 'yonetici' WHERE ogrenci_no = 'ÖĞRENCİ_NUMARASI';
   ```

**Eski bir kurulumu güncellemek için** veritabanını seçip `guncelle.sql` dosyasını bir kez çalıştırın
(phpMyAdmin'de İçe aktar sekmesinden ya da `mysql -u root -p VERITABANI_ADI < guncelle.sql`).
Eksik sütun ve tabloları ekler; var olanlara ve verilere dokunmaz, birden fazla çalıştırmak zarar vermez.

Site yayına alınacaksa `db_ayar.php` içinde `SITE_ADRESI` tanımlayın (bkz. `db_ayar.ornek.php`); sıfırlama bağlantıları bu adresle oluşturulur.

## Dosya yapısı

```
config.php          Veritabanı bağlantısı, oturum ve yardımcı fonksiyonlar
hesaplama.php       Not ve ortalama hesaplama kuralları
header.php          Ortak üst kısım ve menü
footer.php          Ortak alt kısım
giris.php / kayit.php / cikis.php
sifremi_unuttum.php Şifre sıfırlama bağlantısı isteme
sifre_sifirla.php   Bağlantıyla yeni şifre belirleme
profil.php          Profil bilgileri, şifre değiştirme ve hesap silme
yonetim.php         Ders havuzu ve kullanıcı yönetimi (yalnızca yönetici)
panel.php           Özet ekranı
dersler.php         Ders yönetimi
notlar.php          Not girişi ve hesaplamalar
notlar_aktar.php    OBS Özet Not Durumu ve transkriptini önizleyip aktarma
obs.php             OBS metnini ayrıştıran fonksiyonlar
odevler.php         Ödev takibi
sinavlar.php        Sınav takvimi
plan.php            Haftalık çalışma planı
css/style.css       Stil dosyası
js/app.js           Canlı not hesaplama ve arayüz etkileşimleri
database.sql        Veritabanı şeması (yeni kurulum)
guncelle.sql        Eski kurulumu güncel şemaya getirir
testler/            Otomatik testler (aşağıya bakın)
```

## Testler

Not hesabı, ortalamalar, oranlar, OBS ve transkript aktarma için otomatik testler vardır; veritabanı gerektirmez.
`web` klasöründe şunu çalıştırın:

```
php testler/calistir.php
```

Node.js kuruluysa `js/app.js` içindeki canlı hesaplamanın PHP ile aynı sonucu verdiği de yüzlerce örnek notla karşılaştırılır.
Bir şey bozulursa hangi kontrolün başarısız olduğu yazılır ve komut hata koduyla biter. Not hesabında bir değişiklik yaptıktan sonra çalıştırın.
Test dosyaları tarayıcıdan açılamaz.

## Geliştirici

Sefa Koyuncu · 24100011023
