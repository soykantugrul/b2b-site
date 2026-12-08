<?php
declare(strict_types=1);

spl_autoload_register(static function (string $sinif): void {
    if (str_starts_with($sinif, 'App\\')) {
        $yol = __DIR__ . '/' . str_replace('\\', '/', substr($sinif, 4)) . '.php';
        if (is_file($yol)) {
            require $yol;
        }
    }
});

function config(): array
{
    static $cfg = null;
    if ($cfg === null) {
        $yerel = dirname(__DIR__) . '/config/config.local.php';
        $cfg = require (is_file($yerel) ? $yerel : dirname(__DIR__) . '/config/config.example.php');
    }
    return $cfg;
}
