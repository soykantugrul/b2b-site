# Senkron ajanı kurulumu (ofis bilgisayarı)

Ajan, Wolvox'un çalıştığı bilgisayarda Firebird'e yerelden bağlanır ve siteyle yalnızca HTTPS üzerinden konuşur. Firebird portunu dışarı açmak gerekmez.

## 1. PHP
1. windows.php.net/download adresinden **PHP 8.3, x86 (32-bit), Non Thread Safe** zip'ini indirin. Wolvox'un Firebird 2.5'i 32-bit olduğu için PHP de 32-bit olmalı.
2. Zip'i `ajan\php\` klasörüne açın. `php.ini-production` dosyasını `php.ini` olarak kopyalayın ve şu satırları açın:
   ```
   extension_dir = "ext"
   extension=curl
   extension=mbstring
   extension=pdo_firebird
   date.timezone = Europe/Istanbul
   ```
3. `C:\Program Files (x86)\Firebird\Firebird_2_5\bin\fbclient.dll` dosyasını `ajan\php\` klasörüne kopyalayın.
4. curl.se/ca/cacert.pem dosyasını `ajan\cacert.pem` olarak kaydedin (HTTPS doğrulaması için).

## 2. Ayarlar
`ayar.example.php` → `ayar.php` olarak kopyalayın:
- `wolvox.dsn`: veritabanı yolu (yıllık veritabanı: yıl değişince klasörü güncelleyin), `sifre`: SYSDBA şifresi.
- `site.api_anahtar`: site panelinde bu ajan için üretilen anahtar. Sitede ajan kaydı ofisin sabit IP'siyle yapılır.
- `wolvox_yazma`: **kontroller bitene kadar `false`** kalır.

## 3. Kontrol (hiçbir şey yazmaz)
```
php\php.exe ajan.php --kontrol          bağlantılar + CRS / ASP sayaçları
php\php.exe ajan.php --deneme           Wolvox'tan okur, sayıları gösterir
php\php.exe ajan.php --ornek-siparis    son alınan siparişin ayar alanları
```
Sayaç satırları "UYGUN" olmalı. Örnek sipariş çıktısı KDV durumu, depo ve tutar alanlarının nasıl doldurulduğunu gösterir; ajanın yazdığı siparişler bu alanları son siparişten kopyalar.

## 4. Çalıştırma
- Önce `wolvox_yazma = false` ile Görev Zamanlayıcı'ya ekleyin: `calistir.bat`, 5 dakikada bir, "kullanıcı oturum açmamış olsa da çalıştır".
- Wolvox'un **kopya** veritabanında bir test üyesi ve test siparişiyle `wolvox_yazma = true` deneyin; Wolvox'ta cari kartı ve siparişi kontrol edin. Sonra gerçek veritabanına geçin.
- Günlük: `ajan\veri\ajan.log`.

## Ajan ne yapar
| Yön | İçerik |
|---|---|
| Wolvox → Site | stok kartları ve miktarları (yalnız değişenler, 6 saatte bir tamamı), satış fiyatları 1–4, kategoriler, markalar, sitede üyesi olan carilerin bakiye ve hareketleri |
| Site → Wolvox | yeni üye → cari (CRS sayacı), sipariş → alınan sipariş (ASP sayacı, `SOURCE_APP = WEB`, `EKBILGI_1 = WEB:<site no>`), durum ve kargo bilgisi |

Notlar:
- Aynı iş iki kez gelirse ajan Wolvox'ta önce arar (cari: e-posta, sipariş: `EKBILGI_1`), çift kayıt açmaz.
- Üyenin carisi açılmadan siparişi yazılmaz; misafir siparişleri `misafir_cari_kodu` carisine yazılır.
- Muhasebeleşmiş/arşivlenmiş Wolvox siparişinin durumu değiştirilmez, yalnızca kargo bilgisi güncellenir.
- Kargo ücreti ve kupon şimdilik sipariş açıklamasına yazılır.
- Wolvox'ta adres tablosunun ayrı sayacı olmadığından üyenin ilk iki adresi cari kartının adres alanlarına yazılır.
