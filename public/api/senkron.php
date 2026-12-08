<?php
/**
 * Senkron ajanı uç noktası.
 * POST /api/senkron.php?islem=stoklar   (X-Api-Key başlığı, JSON gövde)
 */
declare(strict_types=1);

use App\Db;
use App\Senkron\Api;
use App\Senkron\YetkiHatasi;

require __DIR__ . '/../../src/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function yanit(int $kod, array $veri): never
{
    http_response_code($kod);
    echo json_encode($veri, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    yanit(405, ['ok' => false, 'hata' => 'Yalnızca POST']);
}

$islem = (string)($_GET['islem'] ?? '');
if (!preg_match('/^[a-z_]{2,40}$/', $islem)) {
    yanit(400, ['ok' => false, 'hata' => 'Geçersiz islem']);
}

$ham = file_get_contents('php://input') ?: '';
if (strlen($ham) > 20 * 1024 * 1024) {
    yanit(413, ['ok' => false, 'hata' => 'Gövde çok büyük']);
}
$govde = $ham === '' ? [] : json_decode($ham, true);
if (!is_array($govde)) {
    yanit(400, ['ok' => false, 'hata' => 'Geçersiz JSON']);
}

try {
    $cfg = config();
    $api = new Api(Db::baglan($cfg['db']), $cfg['senkron']);
    $api->dogrula((string)($_SERVER['HTTP_X_API_KEY'] ?? ''), (string)($_SERVER['REMOTE_ADDR'] ?? ''));
    yanit(200, ['ok' => true] + $api->calistir($islem, $govde));
} catch (YetkiHatasi $e) {
    yanit(401, ['ok' => false, 'hata' => $e->getMessage()]);
} catch (\InvalidArgumentException $e) {
    yanit(400, ['ok' => false, 'hata' => $e->getMessage()]);
} catch (\Throwable $e) {
    error_log('[senkron] ' . $e);
    yanit(500, ['ok' => false, 'hata' => 'Sunucu hatası']);
}
