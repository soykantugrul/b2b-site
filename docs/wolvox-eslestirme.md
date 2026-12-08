# Wolvox 9 ↔ Site eşleştirmesi

Kaynak: `WOLVOX.FDB` şema çıktısı (Firebird 2.5.6, ODS 11, WIN1254, dialect 3). 389 tablo, 144 generator, 74 prosedür.
Wolvox tablolarında birincil anahtar her zaman `BLKODU` (BIGINT) ve her tablonun bir generator'ı var (`STOK_GEN`, `CARI_GEN`, `SIPARIS_GEN`, `SIPARISHR_GEN` ...).

> ⚠ "Doğrulanacak" işaretli maddeler gerçek veriyle (birkaç örnek kayıt) kontrol edilmeden yazma işlemi açılmayacak.

## 1. Wolvox → Site (okuma)

### Stok kartları → `wolvox_stoklar`, `urunler`
| Site | Wolvox |
|---|---|
| wolvox_blkodu | `STOK.BLKODU` |
| stok_kodu | `STOK.STOKKODU` (unique) |
| ad | `STOK.STOK_ADI` |
| barkod | `STOK.BARKODU` (ek barkodlar: `STOK_BARKOD`) |
| birim | `STOK.BIRIMI` (ikinci birim `BIRIMI_2`) |
| kdv_orani | `STOK.KDV_ORANI` |
| kategori | `STOK.GRUBU` / `ARA_GRUBU` / `ALT_GRUBU` → `GRUP`, `GRUP_ARA`, `GRUP_ALT` |
| marka / model | `STOK.MARKASI`, `STOK.MODELI` → `MARKA` |
| aciklama | `STOK.ETICARET_ACIKLAMA` (BLOB) |
| görünürlük | `STOK.WEBDE_GORUNSUN`, `STOK.AKTIF` |
| döviz | `STOK.DOVIZ_KULLAN`, `STOK.DOVIZ_BIRIMI` |

Değişen kayıtlar `STOK.DEGISTIRME_TARIHI > son_senkron` ile alınır.

### Stok miktarı → `urunler.stok_miktari`
```sql
SELECT BLSTKODU, SUM(COALESCE(KPB_GMIK,0) - COALESCE(KPB_CMIK,0)) AS MIKTAR
FROM STOKHR WHERE COALESCE(SILINDI,0) = 0
GROUP BY BLSTKODU
```
Depo bazında gerekirse `DEPO_ADI` ile gruplanır. *Doğrulanacak:* GMIK/CMIK = giriş/çıkış miktarı; sipariş blokesi (`STOK_BLOKE`) düşülecek mi.

### Fiyatlar → `urun_fiyatlari`
`STOK_FIYAT (BLSTKODU, FIYAT_NO, BIRIMI, FIYATI, ALIS_SATIS, HESAP)` — satış fiyatları `ALIS_SATIS` ile ayrılır, liste adları `STOK_FIYAT_TANIM`.
*Doğrulanacak:* `ALIS_SATIS` değerlerinin anlamı (1/2), fiyatların KDV dahil/hariç bilgisi.
Alternatif: Wolvox'un kendi hesabı `P_SATIS_FIYATI_BUL(BLSTKODU, BLCRKODU, BIRIMI, ...)` prosedürü cariye geçerli fiyatı döndürür; ajan yöntemi bunu kullanabilir.

### Cari kartlar → `uyeler`
| Site | Wolvox |
|---|---|
| wolvox_blkodu / wolvox_carikodu | `CARI.BLKODU` / `CARI.CARIKODU` |
| ticari_unvan, ad, soyad | `TICARI_UNVANI`, `ADI`, `SOYADI` |
| vergi_dairesi, vergi_no, tc | `VERGI_DAIRESI`, `VERGI_NO`, `TC_KIMLIK_NO` |
| telefon, eposta | `CEP_TEL` / `TEL1`, `E_MAIL` |
| fiyat_no | `CARI.STOK_FIYATI` (cariye bağlı fiyat listesi) |
| iskonto_orani, isk1-3 | `ISKONTO_ORAN`, `ISK1_ORAN`..`ISK3_ORAN` (`*_KULLAN` = 1 ise) |
| vade_gun | `VADE_GUN` |
| kredi_limiti | `CARI_DOVIZ.KREDI_LIMITI` (`BLCRKODU` ile) |
| adresler | `CARI_ADRES (BLMASKODU = CARI.BLKODU)` + `ADRESI_1/ILI_1/ILCESI_1`, `ADRESI_FATURA` |
| aktiflik | `CARI.AKTIF`, `CARI.SILINDI` |

Wolvox'ta zaten `WEB_USER_NAME` / `WEB_USER_PASSW` alanları var; site kendi şifre hash'ini tutar, bu alanlara yazmaz.

### Bakiye ve cari hareketler → `uyeler.bakiye`, `cari_hareketler`
```sql
SELECT BLKODU, BLCRKODU, TARIHI, VADESI, EVRAK_NO, ISLEM_TURU, ACIKLAMA, KPB_BTUT, KPB_ATUT
FROM CARIHR WHERE BLCRKODU = ? AND COALESCE(SILINDI,0) = 0
```
Bakiye = `SUM(KPB_BTUT) - SUM(KPB_ATUT)` (borç − alacak). *Doğrulanacak:* `ISLEM_TURU` kodlarının adları (Fatura, Tahsilat, İade ...).

### İskontolar → `iskonto_kurallari` (kaynak = wolvox)
`STOK_ISKONTO` (cari / cari grubu / il bazında başlık, tarih aralığı, `AKTIF`) + `STOK_ISKONTO_DETAY` (stok, grup, marka, model bazında `ISKONTO_1..3`, `MIKTAR_BSL/BTS` adet aralığı).

### Sipariş durumları
`SIPARIS_DURUM_TANIM (KODU, TANIMI)` — Wolvox'taki durum kodları burada; site durumları bu kodlara eşlenecek (panelden ayarlanır).

## 2. Site → Wolvox (yazma)

### Yeni üye → `CARI`
1. `BLKODU = GEN_ID(CARI_GEN, 1)`
2. `CARIKODU`: Wolvox sayaç ayarına göre (`FATURAFISSAYAC` / `SAYAC_CR_1_GEN`) — *doğrulanacak*; alternatif sabit önek `WEB-000123`.
3. Alanlar: `TICARI_UNVANI, ADI, SOYADI, VERGI_DAIRESI, VERGI_NO, TC_KIMLIK_NO, CEP_TEL, E_MAIL, ADRESI_1, ILI_1, ILCESI_1, GRUBU (üyelik tipinin cari grubu), STOK_FIYATI, AKTIF=1, KAYIT_TARIHI, KAYDEDEN='WEB', SOURCE_APP='WEB'`
4. Ek adresler `CARI_ADRES`.

### Onaylanan sipariş → `SIPARIS` + `SIPARISHR` (+ `SIPARIS_KDV`)
- `SIPARIS.BLKODU = GEN_ID(SIPARIS_GEN,1)`, `SIPARIS_NO` = site sipariş no, `SIPARIS_TURU` = alınan sipariş (*doğrulanacak değer*), `BLCRKODU`, `CARIKODU`, `TICARI_UNVANI`, adres/sevk alanları, `TARIHI`, toplamlar (`TOPLAM_ARA_KPB`, `TOPLAM_KDV_KPB`, `TOPLAM_GENEL_KPB`, `TOPLAM_ISK_KPB`), `SIPARIS_DURUMU`, `KARGO_FIRMASI`, `KARGO_NO`, `KARGO_TARIHI`, `E_MAIL`, `CEP_TEL`, `SOURCE_APP='WEB'`.
- Her kalem: `SIPARISHR.BLKODU = GEN_ID(SIPARISHR_GEN,1)`, `BLMASKODU = SIPARIS.BLKODU`, `BLSTKODU`, `STOKKODU`, `STOK_ADI`, `BIRIMI`, `MIKTARI`, `KPB_FIYATI`, `ISK_ORAN_CARI`, `ISK_ORAN_1..3`, `KDV_ORANI`, `KDV_TUTARI`, `KPB_TOPLAM_TUTAR`, `KPB_KDVLI_TUTAR`, `MIKTARI_KALAN = MIKTARI`, `DEPO_ADI`, `SIRA_NO`.
- KDV özeti: `SIPARIS_KDV` (oran başına matrah ve tutar).
- Tek transaction içinde yazılır; başarılıysa sitede `wolvox_blkodu` ve `wolvox_aktarim='aktarildi'`.

### Kargo bilgisi
Panelde girilen kargo firması / takip no `SIPARIS.KARGO_FIRMASI` (20 kr.), `KARGO_NO` (20 kr.), `KARGO_TARIHI` alanlarına güncellenir.

## 3. Senkron yöntemi
- **Ajan (önerilen):** ofis PC'sinde çalışan servis Firebird'e yerelden bağlanır, değişiklikleri sitenin `/api/senkron/*` uçlarına HTTPS ile gönderir, `senkron_kuyrugu`ndaki işleri çekip Wolvox'a yazar. İstekler API anahtarı + ofis sabit IP kontrolü ile kabul edilir.
- **Doğrudan:** site, ofis sabit IP'si üzerinden Firebird 3050 portuna bağlanır. Hostingde PHP `pdo_firebird` eklentisi ve modem/güvenlik duvarında yalnızca hosting IP'sine açık port gerekir.

## 4. Doğrulanacaklar (gerçek veriyle)
1. `STOK_FIYAT.ALIS_SATIS` ve `FIYAT_NO` değerleri, fiyatlarda KDV durumu
2. `STOKHR.KPB_GMIK/KPB_CMIK` ile stok miktarının Wolvox ekranıyla aynı çıkması
3. `CARIHR.ISLEM_TURU` kod listesi
4. `SIPARIS.SIPARIS_TURU` (alınan/verilen) değeri ve `SIPARIS_DURUM_TANIM` kayıtları
5. Cari kodu ve sipariş no sayaç kuralı
