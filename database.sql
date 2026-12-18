-- Öğrenci Akademik Planlama ve Takip Sistemi
-- Web Programlama Dersi Dönem Projesi (2026-2027 Güz) · Proje No: 51
-- Geliştirici: Sefa Koyuncu · 24100011023
--
-- Veritabanı şeması (MySQL 8)

CREATE DATABASE IF NOT EXISTS akademik_takip
  CHARACTER SET utf8mb4 COLLATE utf8mb4_turkish_ci;
USE akademik_takip;

-- Kullanıcılar (öğrenciler)
CREATE TABLE kullanicilar (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  ad_soyad      VARCHAR(100) NOT NULL,
  ogrenci_no    VARCHAR(20)  NOT NULL UNIQUE,
  email         VARCHAR(150) NOT NULL UNIQUE,
  sifre_hash    VARCHAR(255) NOT NULL,
  rol           ENUM('ogrenci','yonetici') NOT NULL DEFAULT 'ogrenci', -- yönetici ortak ders havuzunu düzenler
  ortalama_turu ENUM('kredi','akts') NOT NULL DEFAULT 'kredi', -- ANO/AGNO krediyle mi AKTS ile mi hesaplanır
  olusturma     DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Ortak ders havuzu (aynı ders kodu bir kez tutulur)
CREATE TABLE dersler (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  ders_kodu  VARCHAR(20)  NOT NULL UNIQUE,
  ders_adi   VARCHAR(150) NOT NULL,
  akts       TINYINT UNSIGNED NOT NULL,
  kredi      DECIMAL(4,1) NULL           -- yerel kredi; transkriptten gelir, bilinmiyorsa boş
) ENGINE=InnoDB;

-- Öğrenci-ders kayıtları (hangi öğrenci hangi dersi hangi dönem aldı)
CREATE TABLE ogrenci_dersler (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  kullanici_id  INT NOT NULL,
  ders_id       INT NOT NULL,
  donem         VARCHAR(20) NOT NULL,          -- ör. 2026-2027 Güz
  -- Not oranları (yüzde); öğrenci kendi kaydı için değiştirebilir
  agirlik_vize  DECIMAL(5,2) NOT NULL DEFAULT 37.50,
  agirlik_odev  DECIMAL(5,2) NOT NULL DEFAULT 12.50,
  agirlik_final DECIMAL(5,2) NOT NULL DEFAULT 50.00,
  -- Kalınan ders bir sonraki yılın aynı dönemine otomatik eklenir:
  -- tekrar_islendi kalınan kayıtta (bir kez eklenir, öğrenci çıkarırsa tekrar eklenmez),
  -- tekrar_kaynak_id otomatik eklenen kayıtta (hangi kayıttan kalındığı)
  tekrar_islendi   TINYINT(1) NOT NULL DEFAULT 0,
  tekrar_kaynak_id INT NULL,
  UNIQUE KEY uk_kayit (kullanici_id, ders_id, donem),
  FOREIGN KEY (kullanici_id) REFERENCES kullanicilar(id) ON DELETE CASCADE,
  FOREIGN KEY (ders_id)      REFERENCES dersler(id)      ON DELETE CASCADE,
  CONSTRAINT fk_tekrar_kaynak FOREIGN KEY (tekrar_kaynak_id) REFERENCES ogrenci_dersler(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Notlar (her kayda bir not satırı)
-- Başarı notu = vize*0.375 + odev*0.125 + (but varsa but, yoksa final)*0.50
CREATE TABLE notlar (
  id                INT AUTO_INCREMENT PRIMARY KEY,
  ogrenci_ders_id   INT NOT NULL UNIQUE,
  vize              DECIMAL(5,2) NULL,
  odev              DECIMAL(5,2) NULL,
  final             DECIMAL(5,2) NULL,
  butunleme         DECIMAL(5,2) NULL,
  -- OBS transkriptinden aktarılan kesin not; doluysa harf buradan alınır
  transkript_ort    DECIMAL(5,2) NULL,
  transkript_harf   VARCHAR(2)   NULL,
  FOREIGN KEY (ogrenci_ders_id) REFERENCES ogrenci_dersler(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Ödev ve görevler
CREATE TABLE odevler (
  id             INT AUTO_INCREMENT PRIMARY KEY,
  kullanici_id   INT NOT NULL,
  ders_id        INT NULL,
  tur            VARCHAR(20) NOT NULL DEFAULT 'Ödev',  -- Ödev, Proje, Rapor, Sunum, Diğer
  baslik         VARCHAR(150) NULL,                    -- boşsa ders ve türden ad üretilir
  aciklama       TEXT NULL,
  teslim_tarihi  DATE NOT NULL,
  oncelik        TINYINT NOT NULL DEFAULT 2,     -- 1: Yüksek, 2: Normal, 3: Düşük
  tamamlandi     TINYINT(1) NOT NULL DEFAULT 0,
  FOREIGN KEY (kullanici_id) REFERENCES kullanicilar(id) ON DELETE CASCADE,
  FOREIGN KEY (ders_id)      REFERENCES dersler(id)      ON DELETE SET NULL
) ENGINE=InnoDB;

-- Sınav takvimi
CREATE TABLE sinavlar (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  kullanici_id  INT NOT NULL,
  ders_id       INT NOT NULL,
  tur           ENUM('Vize','Final','Bütünleme','Quiz') NOT NULL,
  tarih         DATE NOT NULL,
  saat          TIME NULL,
  yer           VARCHAR(100) NULL,
  FOREIGN KEY (kullanici_id) REFERENCES kullanicilar(id) ON DELETE CASCADE,
  FOREIGN KEY (ders_id)      REFERENCES dersler(id)      ON DELETE CASCADE
) ENGINE=InnoDB;

-- Kişisel çalışma planı
CREATE TABLE calisma_planlari (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  kullanici_id  INT NOT NULL,
  ders_id       INT NULL,
  tarih         DATE NOT NULL,
  baslangic     TIME NOT NULL,
  bitis         TIME NOT NULL,
  konu          VARCHAR(200) NOT NULL,
  tamamlandi    TINYINT(1) NOT NULL DEFAULT 0,
  FOREIGN KEY (kullanici_id) REFERENCES kullanicilar(id) ON DELETE CASCADE,
  FOREIGN KEY (ders_id)      REFERENCES dersler(id)      ON DELETE SET NULL
) ENGINE=InnoDB;

-- Şifre sıfırlama bağlantıları (tek kullanımlık, süreli).
-- Bağlantıdaki anahtar açık saklanmaz, SHA-256 özeti tutulur.
CREATE TABLE sifre_sifirlama (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  kullanici_id  INT NOT NULL,
  anahtar_hash  CHAR(64) NOT NULL UNIQUE,
  son_kullanma  DATETIME NOT NULL,
  olusturma     DATETIME DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (kullanici_id) REFERENCES kullanicilar(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Not senaryoları: finali girilmemiş dersler için kaydedilen "beklenen final" takımları
CREATE TABLE senaryolar (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  kullanici_id  INT NOT NULL,
  donem         VARCHAR(20) NOT NULL,
  ad            VARCHAR(60) NOT NULL,
  olusturma     DATETIME DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uk_senaryo (kullanici_id, donem, ad),
  FOREIGN KEY (kullanici_id) REFERENCES kullanicilar(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE senaryo_notlari (
  senaryo_id      INT NOT NULL,
  ogrenci_ders_id INT NOT NULL,
  final           DECIMAL(5,2) NOT NULL,
  PRIMARY KEY (senaryo_id, ogrenci_ders_id),
  FOREIGN KEY (senaryo_id)      REFERENCES senaryolar(id)      ON DELETE CASCADE,
  FOREIGN KEY (ogrenci_ders_id) REFERENCES ogrenci_dersler(id) ON DELETE CASCADE
) ENGINE=InnoDB;
