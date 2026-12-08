<?php
/**
 * Wolvox 9 ↔ B2B site senkron ajanı (ofis bilgisayarında, Görev Zamanlayıcı ile 5 dakikada bir çalışır).
 *
 *   php ajan.php              normal çalışma
 *   php ajan.php --kontrol    bağlantıları ve Wolvox sayaçlarını kontrol eder, hiçbir şey yazmaz
 *   php ajan.php --deneme     Wolvox'tan okur, gönderilecekleri özetler; siteye ve Wolvox'a yazmaz
 *   php ajan.php --ornek-siparis  son alınan siparişin ayar alanlarını gösterir (müşteri bilgisi olmadan)
 *   php ajan.php --tam        tüm stok ve hareketleri yeniden gönderir
 */
declare(strict_types=1);

use Ajan\SiteApi;
use Ajan\Wolvox;

require_once __DIR__ . '/lib/SiteApi.php';
if (!class_exists(Wolvox::class, false)) { // testlerde sahte Wolvox sınıfı önceden yüklenebilir
    require_once __DIR__ . '/lib/Wolvox.php';
}

define('VERI', getenv('AJAN_VERI') ?: __DIR__ . '/veri');

$secenek = array_flip(array_slice($argv, 1));
$ayarDosyasi = getenv('AJAN_AYAR') ?: __DIR__ . '/ayar.php';
if (!is_file($ayarDosyasi)) {
    fwrite(STDERR, "ayar.php bulunamadı. ayar.example.php dosyasını ayar.php olarak kopyalayıp doldurun.\n");
    exit(2);
}
$ayar = require $ayarDosyasi;
@mkdir(VERI, 0700, true);

function gunluk(string $mesaj): void
{
    $satir = date('Y-m-d H:i:s') . '  ' . $mesaj . PHP_EOL;
    echo $satir;
    $dosya = VERI . '/ajan.log';
    if (is_file($dosya) && filesize($dosya) > 5 * 1024 * 1024) {
        @rename($dosya, VERI . '/ajan.1.log');
    }
    file_put_contents($dosya, $satir, FILE_APPEND);
}

function durumOku(): array
{
    $d = @json_decode((string)@file_get_contents(VERI . '/durum.json'), true);
    return is_array($d) ? $d : ['hash' => [], 'son_tam' => 0];
}

function durumYaz(array $d): void
{
    file_put_contents(VERI . '/durum.json.tmp', json_encode($d));
    rename(VERI . '/durum.json.tmp', VERI . '/durum.json');
}

/** Değişmeyen kayıtları ayıklar; $anahtar => kayıt dizisinden yalnızca hash'i değişenleri döndürür. */
function degisenler(array $kayitlar, array $eski, array &$yeni): array
{
    $cikti = [];
    foreach ($kayitlar as $k => $kayit) {
        $h = md5(json_encode($kayit));
        $yeni[$k] = $h;
        if (($eski[$k] ?? null) !== $h) {
            $cikti[$k] = $kayit;
        }
    }
    return $cikti;
}

// Aynı anda iki kopya çalışmasın
$kilit = fopen(VERI . '/ajan.lock', 'c');
if (!$kilit || !flock($kilit, LOCK_EX | LOCK_NB)) {
    echo "Ajan zaten çalışıyor.\n";
    exit(0);
}

$deneme = isset($secenek['--deneme']);
$cikis = 0;
try {
    $wv = new Wolvox(Wolvox::baglan($ayar['wolvox']), $ayar);
    $site = new SiteApi($ayar['site']);
    $paket = (int)($ayar['paket_boyutu'] ?? 1000);

    // ------------------------------------------------------------ yalnızca bilgi veren modlar
    if (isset($secenek['--ornek-siparis'])) {
        echo json_encode($wv->ornekSiparis(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), PHP_EOL;
        exit(0);
    }
    if (isset($secenek['--kontrol'])) {
        echo "Wolvox bağlantısı: tamam\n";
        foreach ($wv->sayacKontrol() as $ad => $k) {
            printf("  %-8s sayaç %s = %d, son numara %d, sıradaki %s  %s\n", $ad, $k['sayac'], $k['sayac_degeri'],
                $k['son_numara'], $k['siradaki'], $k['uygun'] ? 'UYGUN' : 'UYGUN DEĞİL (sayaç geride, yazma açılmamalı)');
        }
        try {
            $d = $site->cagir('durum');
            echo "Site bağlantısı: tamam (bekleyen iş: {$d['bekleyen']}, siteye bağlı cari: " . count($d['uye_carileri']) . ")\n";
        } catch (\Throwable $e) {
            echo 'Site bağlantısı: HATA - ' . $e->getMessage() . PHP_EOL;
            $cikis = 1;
        }
        echo 'Wolvox\'a yazma: ' . (!empty($ayar['wolvox_yazma']) ? 'AÇIK' : 'kapalı') . PHP_EOL;
        exit($cikis);
    }

    $durum = durumOku();
    $tam = isset($secenek['--tam']) || (time() - (int)($durum['son_tam'] ?? 0)) > 3600 * (float)($ayar['tam_senkron_saat'] ?? 6);
    if ($tam) {
        $durum['hash'] = [];
    }

    // ------------------------------------------------------------ Wolvox -> Site
    $stoklar = $wv->stoklar();
    $kategoriler = $wv->kategoriler($stoklar);
    $markalar = $wv->markalar($stoklar);
    $fiyatlar = $wv->fiyatlar();
    $yeniStokHash = [];
    $degisenStok = degisenler($stoklar, $durum['hash']['stok'] ?? [], $yeniStokHash);

    if ($deneme) {
        gunluk(sprintf('[deneme] stok %d (değişen %d), kategori %d, marka %d, satış fiyatı %d',
            count($stoklar), count($degisenStok), count($kategoriler), count($markalar), count($fiyatlar)));
        $ornek = reset($stoklar);
        echo 'Örnek stok: ' . json_encode($ornek, JSON_UNESCAPED_UNICODE) . PHP_EOL;
        echo 'Sayaçlar: ' . json_encode($wv->sayacKontrol(), JSON_UNESCAPED_UNICODE) . PHP_EOL;
        exit(0);
    }

    $site->paketle('kategoriler', $kategoriler, $paket);
    $site->paketle('markalar', $markalar, $paket);
    $n = $site->paketle('stoklar', array_values($degisenStok), $paket);
    $durum['hash']['stok'] = $yeniStokHash;
    $site->paketle('fiyatlar', $fiyatlar, $paket);
    gunluk(sprintf('Gönderildi: stok %d/%d, fiyat %d, kategori %d, marka %d%s',
        $n, count($stoklar), count($fiyatlar), count($kategoriler), count($markalar), $tam ? ' (tam)' : ''));

    // Cariler: yalnızca sitede üyesi olanlar
    $siteDurum = $site->cagir('durum');
    $cariBl = array_values(array_unique(array_map('intval', $siteDurum['uye_carileri'] ?? [])));
    if ($cariBl) {
        $site->paketle('cariler', $wv->cariler($cariBl), $paket);
        $hareketler = $wv->cariHareketleri($cariBl);
        $yeniHrHash = [];
        $degisenHr = degisenler($hareketler, $durum['hash']['hareket'] ?? [], $yeniHrHash);
        // Bir carinin hareketleri tek istekte gider (tam_liste: listede olmayanlar sitede silinir)
        $grup = [];
        $sayi = 0;
        foreach ($degisenHr as $cbl => $liste) {
            if (count($liste) > $paket) {
                $liste = array_slice($liste, -$paket);
                gunluk("Uyarı: cari $cbl için son $paket hareket gönderildi");
            }
            if ($sayi + count($liste) > $paket && $grup) {
                $site->cagir('cari_hareketler', ['tam_liste' => true, 'kayitlar' => $grup]);
                $grup = [];
                $sayi = 0;
            }
            array_push($grup, ...$liste);
            $sayi += count($liste);
        }
        if ($grup) {
            $site->cagir('cari_hareketler', ['tam_liste' => true, 'kayitlar' => $grup]);
        }
        $durum['hash']['hareket'] = $yeniHrHash;
        gunluk(sprintf('Cariler: %d, hareketleri değişen cari: %d', count($cariBl), count($degisenHr)));
    }
    if ($tam) {
        $durum['son_tam'] = time();
    }
    durumYaz($durum);

    // ------------------------------------------------------------ Site -> Wolvox
    if (empty($ayar['wolvox_yazma'])) {
        if (($siteDurum['bekleyen'] ?? 0) > 0) {
            gunluk("Sitede {$siteDurum['bekleyen']} bekleyen iş var; Wolvox'a yazma kapalı (ayar.php: wolvox_yazma)");
        }
    } else {
        $sayac = $wv->sayacKontrol();
        $uygun = $sayac['cari']['uygun'] && ($ayar['siparis_no'] === 'site' || $sayac['siparis']['uygun']);
        if (!$uygun) {
            throw new \RuntimeException('Wolvox sayaçları son numaraların gerisinde; yazma durduruldu. --kontrol ile bakın.');
        }
        $isler = $site->cagir('kuyruk', ['limit' => 20])['isler'] ?? [];
        foreach ($isler as $is) {
            $sonuc = ['id' => $is['id'], 'basarili' => true];
            try {
                switch ($is['tip']) {
                    case 'cari_ac':
                        $r = $wv->cariAc($is['yuk']);
                        $sonuc += ['wolvox_blkodu' => $r['blkodu'], 'wolvox_kodu' => $r['kod']];
                        gunluk("Cari açıldı: {$r['kod']}");
                        break;
                    case 'siparis_yaz':
                        $r = $wv->siparisYaz($is['yuk']);
                        $sonuc += ['wolvox_blkodu' => $r['blkodu'], 'wolvox_kodu' => $r['no'], 'kalemler' => $r['kalemler']];
                        gunluk("Sipariş yazıldı: {$is['yuk']['siparis_no']} -> {$r['no']}");
                        break;
                    case 'siparis_durum':
                        $wv->siparisDurum($is['yuk']);
                        gunluk("Sipariş durumu güncellendi: {$is['yuk']['siparis_no']} ({$is['yuk']['durum']})");
                        break;
                    default:
                        throw new \RuntimeException('Ajan bu işi desteklemiyor: ' . $is['tip']);
                }
            } catch (\Throwable $e) {
                $sonuc = ['id' => $is['id'], 'basarili' => false, 'hata' => $e->getMessage()];
                gunluk("HATA ({$is['tip']} #{$is['id']}): " . $e->getMessage());
            }
            $site->cagir('kuyruk_sonuc', ['kayitlar' => [$sonuc]]);
        }
    }
} catch (\Throwable $e) {
    gunluk('HATA: ' . $e->getMessage());
    $cikis = 1;
}
flock($kilit, LOCK_UN);
exit($cikis);
