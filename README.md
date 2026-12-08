# B2B / B2C e-ticaret sitesi (Akınsoft Wolvox 9 bağlı)

PHP 8.3 + MySQL ile çalışan, yönetici panelli e-ticaret sitesi. Yayın adresi: b2b.erpbilisim.com.tr (Plesk).

## Mimari

- Site kendi **MySQL** veritabanında çalışır.
- Ofisteki sabit IP'li bilgisayarda çalışan **senkron servisi**, Wolvox 9 (Firebird) ile siteyi HTTPS API üzerinden eşitler. Firebird portu internete açılmaz.
- Alternatif yöntem: site, ofisin sabit IP'si üzerinden Firebird'e doğrudan bağlanır (Ayarlar'dan seçilir).

### Senkron yönleri
| Yön | Veri |
|---|---|
| Wolvox → Site | Stok kartları, fiyatlar, stok miktarları, cari bakiye ve cari hareketleri |
| Site → Wolvox | Onaylanan siparişler (sipariş fişi), onaylanan yeni üyeler (cari kart) |

## Özellikler
- Üyelik tipleri: son kullanıcı, bayi (cariye özel fiyat listesi ve iskonto)
- Site modu: **B2B** (giriş zorunlu) veya **açık mağaza**, panelden seçilir
- Ürünler: Wolvox'tan seçme + manuel ürün ekleme
- Siparişler: Beklemede, Onaylandı, Hazırlanıyor, Kargolandı, Kargoda, Teslim edildi, İptal, İade; kargo firması ve takip no
- Hesabım: bakiye, cari hareketleri, ekstre, sipariş takibi
- Tema: 5 tema × 5 renk seçeneği

## Plan
1. MySQL şeması ve Wolvox 9 iki yönlü senkron
2. Yönetici paneli
3. Mağaza
4. Plesk'e kurulum ve test

## Tasarımlar
`docs/tasarim/` klasöründe 10 ekranın tasarım dosyaları var. Canlı tasarım tuvali Claude üzerinde tutuluyor.
