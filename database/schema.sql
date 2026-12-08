-- B2B/B2C e-ticaret sitesi - MySQL 8 şeması
-- Karakter seti: utf8mb4 / utf8mb4_turkish_ci
-- "wolvox_*" alanları Wolvox 9 (Firebird) kayıtlarının BLKODU / kod karşılıklarıdır.

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ---------------------------------------------------------------
-- AYARLAR
-- ---------------------------------------------------------------
CREATE TABLE ayarlar (
  anahtar      VARCHAR(64)  NOT NULL PRIMARY KEY,
  deger        TEXT         NULL,
  guncellendi  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;
-- Örnek anahtarlar: site_modu (b2b|acik), tema, tema_renk, senkron_yontemi (ajan|dogrudan),
-- senkron_aralik_dk, ucretsiz_kargo_limiti, havale_iban, wolvox_siparis_turu ...

-- ---------------------------------------------------------------
-- YÖNETİCİLER
-- ---------------------------------------------------------------
CREATE TABLE yoneticiler (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ad_soyad      VARCHAR(100) NOT NULL,
  eposta        VARCHAR(150) NOT NULL UNIQUE,
  sifre_hash    VARCHAR(255) NOT NULL,
  rol           ENUM('yonetici','editor','depo') NOT NULL DEFAULT 'yonetici',
  aktif         TINYINT(1)   NOT NULL DEFAULT 1,
  son_giris     DATETIME     NULL,
  olusturuldu   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

-- ---------------------------------------------------------------
-- ÜYELİK TİPLERİ VE ÜYELER (Wolvox CARI ile eşleşir)
-- ---------------------------------------------------------------
CREATE TABLE uyelik_tipleri (
  id                INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ad                VARCHAR(50)  NOT NULL UNIQUE,          -- Son kullanıcı, Bayi, Bayi (özel)
  fiyat_no          SMALLINT     NOT NULL DEFAULT 1,       -- Wolvox STOK_FIYAT.FIYAT_NO
  varsayilan_iskonto DECIMAL(5,2) NOT NULL DEFAULT 0,
  onay_gerekli      TINYINT(1)   NOT NULL DEFAULT 0,
  odeme_yontemleri  SET('cari','kart','havale','kapida') NOT NULL DEFAULT 'kart,havale',
  wolvox_cari_grubu VARCHAR(35)  NULL                      -- yeni cari açılırken CARI.GRUBU
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

CREATE TABLE uyeler (
  id                 INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  uyelik_tipi_id     INT UNSIGNED NOT NULL,
  durum              ENUM('onay_bekliyor','aktif','pasif','reddedildi') NOT NULL DEFAULT 'onay_bekliyor',
  eposta             VARCHAR(150) NOT NULL UNIQUE,
  sifre_hash         VARCHAR(255) NOT NULL,
  ad                 VARCHAR(50)  NULL,
  soyad              VARCHAR(50)  NULL,
  ticari_unvan       VARCHAR(250) NULL,
  vergi_dairesi      VARCHAR(250) NULL,
  vergi_no           VARCHAR(20)  NULL,
  tc_kimlik_no       VARCHAR(11)  NULL,
  telefon            VARCHAR(20)  NULL,
  vergi_levhasi_yolu VARCHAR(255) NULL,
  -- Wolvox bağlantısı
  wolvox_blkodu      BIGINT       NULL UNIQUE,             -- CARI.BLKODU
  wolvox_carikodu    VARCHAR(30)  NULL,                    -- CARI.CARIKODU
  cari_acildi        DATETIME     NULL,
  -- Wolvox'tan gelen ticari koşullar
  fiyat_no           SMALLINT     NULL,                    -- CARI.STOK_FIYATI (boşsa üyelik tipinden)
  iskonto_orani      DECIMAL(5,2) NOT NULL DEFAULT 0,      -- CARI.ISKONTO_ORAN
  isk1 DECIMAL(5,2) NOT NULL DEFAULT 0, isk2 DECIMAL(5,2) NOT NULL DEFAULT 0, isk3 DECIMAL(5,2) NOT NULL DEFAULT 0,
  kredi_limiti       DECIMAL(15,2) NULL,                   -- CARI_DOVIZ.KREDI_LIMITI
  vade_gun           SMALLINT     NULL,                    -- CARI.VADE_GUN
  bakiye             DECIMAL(15,2) NOT NULL DEFAULT 0,     -- SUM(CARIHR.KPB_BTUT-KPB_ATUT)
  bakiye_guncellendi DATETIME     NULL,
  odeme_yontemleri   SET('cari','kart','havale','kapida') NULL, -- NULL: üyelik tipinden
  kvkk_onay          DATETIME     NULL,
  son_giris          DATETIME     NULL,
  olusturuldu        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  guncellendi        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY (wolvox_carikodu),
  CONSTRAINT fk_uye_tip FOREIGN KEY (uyelik_tipi_id) REFERENCES uyelik_tipleri(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

CREATE TABLE uye_adresleri (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  uye_id      INT UNSIGNED NOT NULL,
  tanim       VARCHAR(30)  NOT NULL,                       -- CARI_ADRES.TANIMI
  yetkili     VARCHAR(101) NULL,
  adres       VARCHAR(250) NOT NULL,
  il          VARCHAR(25)  NOT NULL,
  ilce        VARCHAR(25)  NOT NULL,
  posta_kodu  VARCHAR(10)  NULL,
  telefon     VARCHAR(20)  NULL,
  varsayilan  TINYINT(1)   NOT NULL DEFAULT 0,
  wolvox_blkodu BIGINT     NULL,                           -- CARI_ADRES.BLKODU
  CONSTRAINT fk_adres_uye FOREIGN KEY (uye_id) REFERENCES uyeler(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

-- Wolvox CARIHR'den okunan cari hareketleri (salt okunur kopya)
CREATE TABLE cari_hareketler (
  wolvox_blkodu  BIGINT       NOT NULL PRIMARY KEY,        -- CARIHR.BLKODU
  uye_id         INT UNSIGNED NOT NULL,
  tarih          DATETIME     NOT NULL,
  vade           DATETIME     NULL,
  evrak_no       VARCHAR(20)  NULL,
  islem_turu     SMALLINT     NULL,                        -- CARIHR.ISLEM_TURU
  aciklama       VARCHAR(100) NULL,
  borc           DECIMAL(15,2) NOT NULL DEFAULT 0,         -- KPB_BTUT
  alacak         DECIMAL(15,2) NOT NULL DEFAULT 0,         -- KPB_ATUT
  KEY (uye_id, tarih),
  CONSTRAINT fk_carihr_uye FOREIGN KEY (uye_id) REFERENCES uyeler(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

-- ---------------------------------------------------------------
-- KATALOG (Wolvox GRUP/GRUP_ARA/GRUP_ALT, MARKA, STOK)
-- ---------------------------------------------------------------
CREATE TABLE kategoriler (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ust_id       INT UNSIGNED NULL,
  ad           VARCHAR(100) NOT NULL,
  slug         VARCHAR(120) NOT NULL UNIQUE,
  seviye       TINYINT      NOT NULL DEFAULT 1,            -- 1 grup, 2 ara grup, 3 alt grup
  wolvox_tablo ENUM('GRUP','GRUP_ARA','GRUP_ALT') NULL,
  wolvox_blkodu BIGINT      NULL,
  sira         SMALLINT     NOT NULL DEFAULT 0,
  aktif        TINYINT(1)   NOT NULL DEFAULT 1,
  UNIQUE KEY (wolvox_tablo, wolvox_blkodu),
  CONSTRAINT fk_kat_ust FOREIGN KEY (ust_id) REFERENCES kategoriler(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

CREATE TABLE markalar (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ad            VARCHAR(50) NOT NULL UNIQUE,               -- MARKA.MARKASI
  logo_yolu     VARCHAR(255) NULL,
  wolvox_blkodu BIGINT NULL UNIQUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

CREATE TABLE urunler (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  kaynak          ENUM('wolvox','manuel') NOT NULL,
  wolvox_blkodu   BIGINT       NULL UNIQUE,                -- STOK.BLKODU
  stok_kodu       VARCHAR(30)  NOT NULL UNIQUE,            -- STOK.STOKKODU
  barkod          VARCHAR(100) NULL,                       -- STOK.BARKODU
  ad              VARCHAR(250) NOT NULL,                   -- STOK.STOK_ADI
  slug            VARCHAR(270) NOT NULL UNIQUE,
  kategori_id     INT UNSIGNED NULL,
  marka_id        INT UNSIGNED NULL,
  model           VARCHAR(50)  NULL,
  birim           VARCHAR(15)  NOT NULL DEFAULT 'ADET',    -- STOK.BIRIMI
  koli_ici        DECIMAL(12,3) NULL,
  kdv_orani       DECIMAL(5,2) NOT NULL DEFAULT 20,        -- STOK.KDV_ORANI
  doviz           VARCHAR(4)   NULL,                       -- STOK.DOVIZ_BIRIMI (DOVIZ_KULLAN=1 ise)
  stok_miktari    DECIMAL(15,3) NOT NULL DEFAULT 0,        -- SUM(STOKHR.KPB_GMIK-KPB_CMIK)
  min_siparis     DECIMAL(12,3) NOT NULL DEFAULT 1,
  aciklama        MEDIUMTEXT   NULL,                       -- site / STOK.ETICARET_ACIKLAMA
  yayinda         TINYINT(1)   NOT NULL DEFAULT 1,
  yeni            TINYINT(1)   NOT NULL DEFAULT 0,
  kampanyali      TINYINT(1)   NOT NULL DEFAULT 0,
  sadece_bayi     TINYINT(1)   NOT NULL DEFAULT 0,
  wolvox_aktif    TINYINT(1)   NOT NULL DEFAULT 1,         -- STOK.AKTIF
  wolvoxa_ac      TINYINT(1)   NOT NULL DEFAULT 0,         -- manuel ürün Wolvox'ta stok kartı olarak açılsın
  senkron_tarihi  DATETIME     NULL,
  olusturuldu     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  guncellendi     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FULLTEXT KEY ft_urun (ad, stok_kodu, barkod),
  CONSTRAINT fk_urun_kat   FOREIGN KEY (kategori_id) REFERENCES kategoriler(id) ON DELETE SET NULL,
  CONSTRAINT fk_urun_marka FOREIGN KEY (marka_id)    REFERENCES markalar(id)    ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

-- Wolvox stok kartları önbelleği: panelde "Wolvox'tan seç" ekranı buradan listelenir
CREATE TABLE wolvox_stoklar (
  wolvox_blkodu  BIGINT       NOT NULL PRIMARY KEY,
  stok_kodu      VARCHAR(30)  NOT NULL,
  ad             VARCHAR(250) NOT NULL,
  grubu          VARCHAR(35)  NULL,
  ara_grubu      VARCHAR(35)  NULL,
  alt_grubu      VARCHAR(35)  NULL,
  marka          VARCHAR(50)  NULL,
  birim          VARCHAR(15)  NULL,
  miktar         DECIMAL(15,3) NOT NULL DEFAULT 0,
  satis_fiyati_1 DECIMAL(15,4) NULL,
  webde_gorunsun TINYINT(1)   NOT NULL DEFAULT 0,          -- STOK.WEBDE_GORUNSUN
  aktif          TINYINT(1)   NOT NULL DEFAULT 1,
  guncellendi    DATETIME     NOT NULL,
  KEY (stok_kodu)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

CREATE TABLE urun_gorselleri (
  id        INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  urun_id   INT UNSIGNED NOT NULL,
  dosya     VARCHAR(255) NOT NULL,
  sira      SMALLINT     NOT NULL DEFAULT 0,
  CONSTRAINT fk_gorsel_urun FOREIGN KEY (urun_id) REFERENCES urunler(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

-- Fiyat listeleri (Wolvox STOK_FIYAT, satış fiyatları; manuel üründe sitede girilir)
CREATE TABLE urun_fiyatlari (
  urun_id     INT UNSIGNED NOT NULL,
  fiyat_no    SMALLINT     NOT NULL,                       -- STOK_FIYAT.FIYAT_NO
  birim       VARCHAR(15)  NOT NULL DEFAULT 'ADET',
  fiyat       DECIMAL(15,4) NOT NULL,                      -- STOK_FIYAT.FIYATI
  doviz       VARCHAR(4)   NULL,
  kdv_dahil   TINYINT(1)   NOT NULL DEFAULT 0,
  wolvox_blkodu BIGINT     NULL,
  PRIMARY KEY (urun_id, fiyat_no, birim),
  CONSTRAINT fk_fiyat_urun FOREIGN KEY (urun_id) REFERENCES urunler(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

-- Adet bazlı fiyat (kademe)
CREATE TABLE urun_kademe_fiyatlari (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  urun_id     INT UNSIGNED NOT NULL,
  uyelik_tipi_id INT UNSIGNED NULL,
  min_miktar  DECIMAL(12,3) NOT NULL,
  fiyat       DECIMAL(15,4) NOT NULL,
  CONSTRAINT fk_kademe_urun FOREIGN KEY (urun_id) REFERENCES urunler(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

-- İskonto kuralları (site + Wolvox STOK_ISKONTO / STOK_ISKONTO_DETAY)
CREATE TABLE iskonto_kurallari (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  kaynak          ENUM('site','wolvox') NOT NULL DEFAULT 'site',
  wolvox_blkodu   BIGINT       NULL,                       -- STOK_ISKONTO_DETAY.BLKODU
  kapsam          ENUM('uyelik_tipi','cari','kategori','marka','urun') NOT NULL,
  uyelik_tipi_id  INT UNSIGNED NULL,
  uye_id          INT UNSIGNED NULL,
  kategori_id     INT UNSIGNED NULL,
  marka_id        INT UNSIGNED NULL,
  urun_id         INT UNSIGNED NULL,
  iskonto1        DECIMAL(5,2) NOT NULL DEFAULT 0,
  iskonto2        DECIMAL(5,2) NOT NULL DEFAULT 0,
  iskonto3        DECIMAL(5,2) NOT NULL DEFAULT 0,
  min_miktar      DECIMAL(12,3) NULL,
  max_miktar      DECIMAL(12,3) NULL,
  baslangic       DATETIME     NULL,
  bitis           DATETIME     NULL,
  oncelik         SMALLINT     NOT NULL DEFAULT 0,         -- ürün > kategori > cari > üyelik tipi
  aktif           TINYINT(1)   NOT NULL DEFAULT 1,
  KEY (kapsam, aktif)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

-- ---------------------------------------------------------------
-- SEPET VE SİPARİŞ (Wolvox SIPARIS / SIPARISHR'ye yazılır)
-- ---------------------------------------------------------------
CREATE TABLE sepet (
  id         BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  uye_id     INT UNSIGNED NULL,
  oturum     VARCHAR(64)  NULL,
  urun_id    INT UNSIGNED NOT NULL,
  birim      VARCHAR(15)  NOT NULL DEFAULT 'ADET',
  miktar     DECIMAL(12,3) NOT NULL,
  eklendi    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY (uye_id), KEY (oturum),
  CONSTRAINT fk_sepet_urun FOREIGN KEY (urun_id) REFERENCES urunler(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

CREATE TABLE kargo_firmalari (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ad          VARCHAR(20)  NOT NULL,                       -- SIPARIS.KARGO_FIRMASI (20 karakter)
  takip_linki VARCHAR(255) NULL,                           -- {TAKIPNO} yer tutucusu
  ucret       DECIMAL(10,2) NOT NULL DEFAULT 0,
  aktif       TINYINT(1)   NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

CREATE TABLE siparisler (
  id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  siparis_no       VARCHAR(30)  NOT NULL UNIQUE,           -- site no (W1048); Wolvox SIPARIS_NO
  uye_id           INT UNSIGNED NULL,
  durum            ENUM('beklemede','onaylandi','hazirlaniyor','kargolandi','kargoda','teslim_edildi','iptal','iade') NOT NULL DEFAULT 'beklemede',
  odeme_yontemi    ENUM('cari','kart','havale','kapida') NOT NULL,
  odeme_durumu     ENUM('bekliyor','odendi','iade','basarisiz') NOT NULL DEFAULT 'bekliyor',
  odeme_ref        VARCHAR(100) NULL,
  taksit           TINYINT      NOT NULL DEFAULT 1,
  -- müşteri ve adres (sipariş anındaki kopya)
  ad_soyad         VARCHAR(101) NULL,
  ticari_unvan     VARCHAR(250) NULL,
  vergi_dairesi    VARCHAR(250) NULL,
  vergi_no         VARCHAR(20)  NULL,
  telefon          VARCHAR(20)  NULL,
  eposta           VARCHAR(150) NULL,
  teslimat_adres   VARCHAR(250) NOT NULL,
  teslimat_il      VARCHAR(25)  NOT NULL,
  teslimat_ilce    VARCHAR(25)  NOT NULL,
  fatura_adres     VARCHAR(250) NULL,
  fatura_il        VARCHAR(25)  NULL,
  fatura_ilce      VARCHAR(25)  NULL,
  -- tutarlar
  ara_toplam       DECIMAL(15,2) NOT NULL,
  iskonto_toplam   DECIMAL(15,2) NOT NULL DEFAULT 0,
  kargo_ucreti     DECIMAL(15,2) NOT NULL DEFAULT 0,
  kdv_toplam       DECIMAL(15,2) NOT NULL,
  genel_toplam     DECIMAL(15,2) NOT NULL,
  kupon_kodu       VARCHAR(30)  NULL,
  musteri_notu     VARCHAR(500) NULL,
  yonetici_notu    VARCHAR(500) NULL,
  -- kargo
  kargo_firma_id   INT UNSIGNED NULL,
  kargo_takip_no   VARCHAR(20)  NULL,                      -- SIPARIS.KARGO_NO
  kargo_tarihi     DATETIME     NULL,                      -- SIPARIS.KARGO_TARIHI
  fatura_no        VARCHAR(30)  NULL,
  teslim_tarihi    DATETIME     NULL,
  -- Wolvox
  wolvox_blkodu    BIGINT       NULL UNIQUE,               -- SIPARIS.BLKODU
  wolvox_aktarim   ENUM('bekliyor','aktarildi','hata','gerek_yok') NOT NULL DEFAULT 'bekliyor',
  wolvox_hata      VARCHAR(500) NULL,
  wolvox_aktarim_tarihi DATETIME NULL,
  olusturuldu      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  guncellendi      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY (durum), KEY (uye_id), KEY (wolvox_aktarim),
  CONSTRAINT fk_sip_uye   FOREIGN KEY (uye_id) REFERENCES uyeler(id) ON DELETE SET NULL,
  CONSTRAINT fk_sip_kargo FOREIGN KEY (kargo_firma_id) REFERENCES kargo_firmalari(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

CREATE TABLE siparis_kalemleri (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  siparis_id    INT UNSIGNED NOT NULL,
  urun_id       INT UNSIGNED NULL,
  stok_kodu     VARCHAR(30)  NOT NULL,                     -- SIPARISHR.STOKKODU
  urun_adi      VARCHAR(250) NOT NULL,                     -- SIPARISHR.STOK_ADI
  birim         VARCHAR(15)  NOT NULL,
  miktar        DECIMAL(12,3) NOT NULL,                    -- SIPARISHR.MIKTARI
  birim_fiyat   DECIMAL(15,4) NOT NULL,                    -- KDV hariç liste fiyatı
  iskonto1      DECIMAL(5,2) NOT NULL DEFAULT 0,           -- ISK_ORAN_1
  iskonto2      DECIMAL(5,2) NOT NULL DEFAULT 0,
  iskonto3      DECIMAL(5,2) NOT NULL DEFAULT 0,
  cari_iskonto  DECIMAL(5,2) NOT NULL DEFAULT 0,           -- ISK_ORAN_CARI
  kdv_orani     DECIMAL(5,2) NOT NULL,
  net_tutar     DECIMAL(15,2) NOT NULL,                    -- KDV hariç, iskontolu
  kdv_tutari    DECIMAL(15,2) NOT NULL,
  toplam        DECIMAL(15,2) NOT NULL,                    -- KDV dahil
  wolvox_blkodu BIGINT       NULL,                         -- SIPARISHR.BLKODU
  CONSTRAINT fk_kalem_sip  FOREIGN KEY (siparis_id) REFERENCES siparisler(id) ON DELETE CASCADE,
  CONSTRAINT fk_kalem_urun FOREIGN KEY (urun_id)    REFERENCES urunler(id)    ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

CREATE TABLE siparis_durum_gecmisi (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  siparis_id  INT UNSIGNED NOT NULL,
  durum       VARCHAR(20)  NOT NULL,
  not_metni   VARCHAR(500) NULL,
  musteriye_bildirildi TINYINT(1) NOT NULL DEFAULT 0,
  yonetici_id INT UNSIGNED NULL,                           -- NULL: sistem
  tarih       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_gecmis_sip FOREIGN KEY (siparis_id) REFERENCES siparisler(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

-- ---------------------------------------------------------------
-- İÇERİK
-- ---------------------------------------------------------------
CREATE TABLE bannerlar (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  konum      ENUM('ana_slayt','yan_kutu','kategori') NOT NULL DEFAULT 'ana_slayt',
  etiket     VARCHAR(40)  NULL,
  baslik     VARCHAR(150) NOT NULL,
  aciklama   VARCHAR(300) NULL,
  gorsel     VARCHAR(255) NULL,
  link       VARCHAR(255) NULL,
  renk       VARCHAR(7)   NULL,
  sira       SMALLINT     NOT NULL DEFAULT 0,
  baslangic  DATETIME     NULL,
  bitis      DATETIME     NULL,
  aktif      TINYINT(1)   NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

CREATE TABLE kuponlar (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  kod         VARCHAR(30)  NOT NULL UNIQUE,
  tip         ENUM('yuzde','tutar') NOT NULL,
  deger       DECIMAL(10,2) NOT NULL,
  min_tutar   DECIMAL(15,2) NULL,
  kullanim_limiti INT NULL,
  kullanildi  INT NOT NULL DEFAULT 0,
  baslangic   DATETIME NULL,
  bitis       DATETIME NULL,
  aktif       TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

CREATE TABLE favoriler (
  uye_id  INT UNSIGNED NOT NULL,
  urun_id INT UNSIGNED NOT NULL,
  eklendi DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (uye_id, urun_id),
  CONSTRAINT fk_fav_uye  FOREIGN KEY (uye_id)  REFERENCES uyeler(id)  ON DELETE CASCADE,
  CONSTRAINT fk_fav_urun FOREIGN KEY (urun_id) REFERENCES urunler(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

-- ---------------------------------------------------------------
-- SENKRON
-- ---------------------------------------------------------------
-- Siteden Wolvox'a yazılacak işler (ajan bu kuyruğu okur)
CREATE TABLE senkron_kuyrugu (
  id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  tip         ENUM('cari_ac','cari_guncelle','siparis_yaz','siparis_durum','stok_karti_ac') NOT NULL,
  kayit_id    INT UNSIGNED NOT NULL,                       -- uyeler.id / siparisler.id / urunler.id
  durum       ENUM('bekliyor','isleniyor','tamam','hata') NOT NULL DEFAULT 'bekliyor',
  deneme      TINYINT NOT NULL DEFAULT 0,
  hata        VARCHAR(1000) NULL,
  olusturuldu DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  islendi     DATETIME NULL,
  KEY (durum, tip)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

CREATE TABLE senkron_gunlugu (
  id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  yon         ENUM('wolvox_site','site_wolvox') NOT NULL,
  islem       VARCHAR(50)  NOT NULL,                       -- stok, fiyat, cari, cari_hareket, siparis...
  kayit_sayisi INT NOT NULL DEFAULT 0,
  sonuc       ENUM('basarili','uyari','hata') NOT NULL,
  mesaj       VARCHAR(1000) NULL,
  sure_ms     INT NULL,
  tarih       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY (tarih)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

-- Ajan kimlik doğrulaması (yalnızca ofis IP'sinden, imzalı istek)
CREATE TABLE senkron_ajanlari (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ad          VARCHAR(50) NOT NULL,
  api_anahtar_hash VARCHAR(255) NOT NULL,
  izinli_ip   VARCHAR(45) NOT NULL,
  son_gorulme DATETIME NULL,
  aktif       TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

SET FOREIGN_KEY_CHECKS = 1;

-- Başlangıç verileri
INSERT INTO uyelik_tipleri (ad, fiyat_no, onay_gerekli, odeme_yontemleri) VALUES
 ('Son kullanıcı', 1, 0, 'kart,havale,kapida'),
 ('Bayi',          2, 1, 'cari,kart,havale');
INSERT INTO ayarlar (anahtar, deger) VALUES
 ('site_modu','b2b'), ('tema','klasik'), ('tema_renk','0'),
 ('senkron_yontemi','ajan'), ('senkron_aralik_dk','5');
