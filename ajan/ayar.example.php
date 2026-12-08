<?php
// Senkron ajanı ayarları. Bu dosyayı ayar.php adıyla kopyalayıp doldurun (ayar.php git'e eklenmez).
return [
    'wolvox' => [
        // Firebird bağlantısı. Yol Wolvox'un yıllık veritabanıdır: yıl değişince 2027 klasörüyle güncelleyin.
        'dsn'       => 'firebird:dbname=127.0.0.1/3050:C:\\AKINSOFT\\Wolvox9\\Database_FB\\SYKN\\2026\\WOLVOX.FDB;charset=UTF8',
        'kullanici' => 'SYSDBA',
        'sifre'     => 'DEGISTIRIN',
    ],
    'site' => [
        'api_url'   => 'https://b2b.erpbilisim.com.tr/api/senkron.php',
        'api_anahtar' => 'DEGISTIRIN',          // site panelinde ajan için üretilen anahtar
        'cainfo'    => __DIR__ . '/cacert.pem', // Windows PHP'de HTTPS için (curl.se/ca/cacert.pem)
        'zaman_asimi' => 60,
    ],

    // Wolvox'a yazma (yeni cari, sipariş). Kontroller bitmeden açmayın: php ajan.php --kontrol
    'wolvox_yazma' => false,

    // Yeni cariler: Wolvox'ta örnek alınacak cari kartı (grup, muhasebe kodu, vade gibi ayarları buradan kopyalanır).
    // Boş bırakılırsa güvenli varsayılanlar kullanılır.
    'sablon_cari_kodu' => '',
    'cari_onek'        => 'CRS',               // CRS00349
    'cari_sayac'       => 'SAYAC_CR_1_GEN',

    // Siparişler
    'siparis_no'       => 'wolvox',            // wolvox: ASP00026 gibi Wolvox numarası, site: sitedeki sipariş no
    'siparis_onek'     => 'ASP',
    'siparis_sayac'    => 'SAYAC_ASP_34_GEN',
    'depo_adi'         => '',                  // boşsa son alınan siparişteki depo kullanılır
    'misafir_cari_kodu' => '',                 // üye olmadan verilen siparişler bu cariye yazılır (örn. WEB PERAKENDE)
    'kaydeden'         => 'WEB',

    // Her N saatte bir tüm stoklar ve hareketler yeniden gönderilir (aradaki çalışmalarda yalnızca değişenler)
    'tam_senkron_saat' => 6,
    'paket_boyutu'     => 1000,
];
