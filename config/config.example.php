<?php
// Bu dosyayı config/config.local.php olarak kopyalayıp doldurun. config.local.php git'e eklenmez.
return [
    'db' => [
        'dsn'  => 'mysql:host=localhost;dbname=b2b_site;charset=utf8mb4',
        'user' => 'b2b_user',
        'pass' => 'DEGISTIRIN',
    ],
    'site_url' => 'https://b2b.erpbilisim.com.tr',
    // Senkron API: ajan istekleri bu anahtarla ve izinli IP'den gelmeli (senkron_ajanlari tablosu).
    'senkron' => [
        'maks_kayit' => 2000,        // tek istekte en fazla kayıt
        'ip_kontrol' => true,        // false sadece yerel testte
    ],
];
