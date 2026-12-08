<?php
declare(strict_types=1);

namespace Ajan;

/** Sitenin /api/senkron.php uç noktasıyla konuşur. */
final class SiteApi
{
    public function __construct(private array $ayar)
    {
    }

    public function cagir(string $islem, array $govde = []): array
    {
        $ch = curl_init($this->ayar['api_url'] . '?islem=' . rawurlencode($islem));
        $secenek = [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($govde, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json', 'X-Api-Key: ' . $this->ayar['api_anahtar']],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => (int)($this->ayar['zaman_asimi'] ?? 60),
            CURLOPT_CONNECTTIMEOUT => 15,
        ];
        if (!empty($this->ayar['cainfo']) && is_file($this->ayar['cainfo'])) {
            $secenek[CURLOPT_CAINFO] = $this->ayar['cainfo'];
        }
        curl_setopt_array($ch, $secenek);
        $yanit = curl_exec($ch);
        $kod = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $hata = curl_error($ch);
        curl_close($ch);
        if ($yanit === false) {
            throw new \RuntimeException("Siteye bağlanılamadı ($islem): $hata");
        }
        $veri = json_decode((string)$yanit, true);
        if (!is_array($veri) || $kod !== 200 || empty($veri['ok'])) {
            $mesaj = is_array($veri) ? ($veri['hata'] ?? 'bilinmeyen') : mb_substr((string)$yanit, 0, 200);
            throw new \RuntimeException("Site hatası ($islem, HTTP $kod): $mesaj");
        }
        return $veri;
    }

    /** Kayıtları paketler hâlinde gönderir. */
    public function paketle(string $islem, array $kayitlar, int $boyut, array $ek = []): int
    {
        $n = 0;
        foreach (array_chunk($kayitlar, max(1, $boyut)) as $paket) {
            $this->cagir($islem, $ek + ['kayitlar' => $paket]);
            $n += count($paket);
        }
        return $n;
    }
}
