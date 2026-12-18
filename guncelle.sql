-- Öğrenci Akademik Planlama ve Takip Sistemi
-- Veritabanı güncelleme dosyası (MySQL 8)
--
-- Eski bir kurulumu güncel database.sql şemasına getirir.
-- Eksik olan sütunları ve tabloları ekler, var olanlara dokunmaz,
-- hiçbir veriyi silmez. Kaç kez çalıştırılırsa çalıştırılsın sonuç aynıdır.
--
-- Kullanım: Önce güncellenecek veritabanını seçin, sonra dosyayı çalıştırın.
--   phpMyAdmin : soldan veritabanını seçin, İçe aktar sekmesinden bu dosyayı yükleyin.
--   Komut satırı: mysql -u root -p VERITABANI_ADI < guncelle.sql
--
-- Yeni kurulumda bu dosyaya gerek yoktur; database.sql zaten güncel şemayı kurar.

-- Bir sütun yoksa ekleyen komutu hazırlar, varsa hiçbir şey yapmaz (DO 0).
-- MySQL 8 "ADD COLUMN IF NOT EXISTS" desteklemediği için bu yol kullanılıyor.

-- 1) Yönetici rolü
SET @komut = (SELECT IF(COUNT(*) = 0,
  'ALTER TABLE kullanicilar ADD COLUMN rol ENUM(''ogrenci'',''yonetici'') NOT NULL DEFAULT ''ogrenci'' AFTER sifre_hash',
  'DO 0')
  FROM information_schema.columns
  WHERE table_schema = DATABASE() AND table_name = 'kullanicilar' AND column_name = 'rol');
PREPARE adim FROM @komut; EXECUTE adim; DEALLOCATE PREPARE adim;

-- 2) Ders başına not oranları (mevcut kayıtlar varsayılan 37,5 / 12,5 / 50 olur)
SET @komut = (SELECT IF(COUNT(*) = 0,
  'ALTER TABLE ogrenci_dersler ADD COLUMN agirlik_vize DECIMAL(5,2) NOT NULL DEFAULT 37.50 AFTER donem',
  'DO 0')
  FROM information_schema.columns
  WHERE table_schema = DATABASE() AND table_name = 'ogrenci_dersler' AND column_name = 'agirlik_vize');
PREPARE adim FROM @komut; EXECUTE adim; DEALLOCATE PREPARE adim;

SET @komut = (SELECT IF(COUNT(*) = 0,
  'ALTER TABLE ogrenci_dersler ADD COLUMN agirlik_odev DECIMAL(5,2) NOT NULL DEFAULT 12.50 AFTER agirlik_vize',
  'DO 0')
  FROM information_schema.columns
  WHERE table_schema = DATABASE() AND table_name = 'ogrenci_dersler' AND column_name = 'agirlik_odev');
PREPARE adim FROM @komut; EXECUTE adim; DEALLOCATE PREPARE adim;

SET @komut = (SELECT IF(COUNT(*) = 0,
  'ALTER TABLE ogrenci_dersler ADD COLUMN agirlik_final DECIMAL(5,2) NOT NULL DEFAULT 50.00 AFTER agirlik_odev',
  'DO 0')
  FROM information_schema.columns
  WHERE table_schema = DATABASE() AND table_name = 'ogrenci_dersler' AND column_name = 'agirlik_final');
PREPARE adim FROM @komut; EXECUTE adim; DEALLOCATE PREPARE adim;

-- 3) Transkriptten aktarılan kesin notlar
SET @komut = (SELECT IF(COUNT(*) = 0,
  'ALTER TABLE notlar ADD COLUMN transkript_ort DECIMAL(5,2) NULL AFTER butunleme',
  'DO 0')
  FROM information_schema.columns
  WHERE table_schema = DATABASE() AND table_name = 'notlar' AND column_name = 'transkript_ort');
PREPARE adim FROM @komut; EXECUTE adim; DEALLOCATE PREPARE adim;

SET @komut = (SELECT IF(COUNT(*) = 0,
  'ALTER TABLE notlar ADD COLUMN transkript_harf VARCHAR(2) NULL AFTER transkript_ort',
  'DO 0')
  FROM information_schema.columns
  WHERE table_schema = DATABASE() AND table_name = 'notlar' AND column_name = 'transkript_harf');
PREPARE adim FROM @komut; EXECUTE adim; DEALLOCATE PREPARE adim;

-- 4) Kalınan derslerin otomatik tekrarı
SET @komut = (SELECT IF(COUNT(*) = 0,
  'ALTER TABLE ogrenci_dersler ADD COLUMN tekrar_islendi TINYINT(1) NOT NULL DEFAULT 0 AFTER agirlik_final',
  'DO 0')
  FROM information_schema.columns
  WHERE table_schema = DATABASE() AND table_name = 'ogrenci_dersler' AND column_name = 'tekrar_islendi');
PREPARE adim FROM @komut; EXECUTE adim; DEALLOCATE PREPARE adim;

SET @komut = (SELECT IF(COUNT(*) = 0,
  'ALTER TABLE ogrenci_dersler ADD COLUMN tekrar_kaynak_id INT NULL AFTER tekrar_islendi',
  'DO 0')
  FROM information_schema.columns
  WHERE table_schema = DATABASE() AND table_name = 'ogrenci_dersler' AND column_name = 'tekrar_kaynak_id');
PREPARE adim FROM @komut; EXECUTE adim; DEALLOCATE PREPARE adim;

SET @komut = (SELECT IF(COUNT(*) = 0,
  'ALTER TABLE ogrenci_dersler ADD CONSTRAINT fk_tekrar_kaynak FOREIGN KEY (tekrar_kaynak_id) REFERENCES ogrenci_dersler(id) ON DELETE SET NULL',
  'DO 0')
  FROM information_schema.table_constraints
  WHERE table_schema = DATABASE() AND table_name = 'ogrenci_dersler' AND constraint_name = 'fk_tekrar_kaynak');
PREPARE adim FROM @komut; EXECUTE adim; DEALLOCATE PREPARE adim;

-- 5) Şifre sıfırlama bağlantıları
CREATE TABLE IF NOT EXISTS sifre_sifirlama (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  kullanici_id  INT NOT NULL,
  anahtar_hash  CHAR(64) NOT NULL UNIQUE,
  son_kullanma  DATETIME NOT NULL,
  olusturma     DATETIME DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (kullanici_id) REFERENCES kullanicilar(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 6) Not senaryoları
CREATE TABLE IF NOT EXISTS senaryolar (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  kullanici_id  INT NOT NULL,
  donem         VARCHAR(20) NOT NULL,
  ad            VARCHAR(60) NOT NULL,
  olusturma     DATETIME DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uk_senaryo (kullanici_id, donem, ad),
  FOREIGN KEY (kullanici_id) REFERENCES kullanicilar(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS senaryo_notlari (
  senaryo_id      INT NOT NULL,
  ogrenci_ders_id INT NOT NULL,
  final           DECIMAL(5,2) NOT NULL,
  PRIMARY KEY (senaryo_id, ogrenci_ders_id),
  FOREIGN KEY (senaryo_id)      REFERENCES senaryolar(id)      ON DELETE CASCADE,
  FOREIGN KEY (ogrenci_ders_id) REFERENCES ogrenci_dersler(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 7) Ortalama krediyle ya da AKTS ile (derslerin kredisi ve kullanıcının seçimi; varsayılan kredi)
SET @komut = (SELECT IF(COUNT(*) = 0,
  'ALTER TABLE dersler ADD COLUMN kredi DECIMAL(4,1) NULL AFTER akts',
  'DO 0')
  FROM information_schema.columns
  WHERE table_schema = DATABASE() AND table_name = 'dersler' AND column_name = 'kredi');
PREPARE adim FROM @komut; EXECUTE adim; DEALLOCATE PREPARE adim;

SET @komut = (SELECT IF(COUNT(*) = 0,
  'ALTER TABLE kullanicilar ADD COLUMN ortalama_turu ENUM(''kredi'',''akts'') NOT NULL DEFAULT ''kredi'' AFTER rol',
  'DO 0')
  FROM information_schema.columns
  WHERE table_schema = DATABASE() AND table_name = 'kullanicilar' AND column_name = 'ortalama_turu');
PREPARE adim FROM @komut; EXECUTE adim; DEALLOCATE PREPARE adim;
