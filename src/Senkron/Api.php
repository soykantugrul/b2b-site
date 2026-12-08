<?php
declare(strict_types=1);

namespace App\Senkron;

use PDO;
use RuntimeException;

/**
 * Ofis bilgisayarındaki senkron ajanının konuştuğu API.
 *
 * Wolvox -> Site: stoklar, fiyatlar, kategoriler, cariler, cari hareketleri (toplu upsert)
 * Site -> Wolvox: kuyruk (cari_ac, siparis_yaz, siparis_durum) ajan tarafından çekilir, sonucu geri bildirilir.
 */
final class Api
{
    public function __construct(private PDO $db, private array $cfg)
    {
    }

    /** Ajanı doğrular, ajan satırını döndürür. */
    public function dogrula(string $anahtar, string $ip): array
    {
        if ($anahtar === '') {
            throw new YetkiHatasi('API anahtarı yok');
        }
        $satirlar = $this->db->query('SELECT * FROM senkron_ajanlari WHERE aktif = 1')->fetchAll();
        foreach ($satirlar as $ajan) {
            if (password_verify($anahtar, $ajan['api_anahtar_hash'])) {
                if (($this->cfg['ip_kontrol'] ?? true) && $ajan['izinli_ip'] !== $ip) {
                    throw new YetkiHatasi('Bu IP adresine izin yok: ' . $ip);
                }
                $this->db->prepare('UPDATE senkron_ajanlari SET son_gorulme = NOW() WHERE id = ?')->execute([$ajan['id']]);
                return $ajan;
            }
        }
        throw new YetkiHatasi('Geçersiz API anahtarı');
    }

    public function calistir(string $islem, array $govde): array
    {
        $kayitlar = $govde['kayitlar'] ?? [];
        if (!is_array($kayitlar)) {
            throw new \InvalidArgumentException('kayitlar bir dizi olmalı');
        }
        if (count($kayitlar) > ($this->cfg['maks_kayit'] ?? 2000)) {
            throw new \InvalidArgumentException('Tek istekte çok fazla kayıt');
        }
        $bas = microtime(true);
        $sonuc = match ($islem) {
            'kategoriler'     => $this->kategoriler($kayitlar),
            'markalar'        => $this->markalar($kayitlar),
            'stoklar'         => $this->stoklar($kayitlar),
            'fiyatlar'        => $this->fiyatlar($kayitlar),
            'cariler'         => $this->cariler($kayitlar),
            'cari_hareketler' => $this->cariHareketler($kayitlar, (bool)($govde['tam_liste'] ?? false)),
            'kuyruk'          => $this->kuyruk((int)($govde['limit'] ?? 20)),
            'kuyruk_sonuc'    => $this->kuyrukSonuc($kayitlar),
            'durum'           => $this->durum(),
            default           => throw new \InvalidArgumentException('Bilinmeyen işlem: ' . $islem),
        };
        if (!in_array($islem, ['kuyruk', 'kuyruk_sonuc', 'durum'], true)) {
            $this->gunluk('wolvox_site', $islem, count($kayitlar), 'basarili', null, (int)((microtime(true) - $bas) * 1000));
        }
        return $sonuc;
    }

    // ------------------------------------------------------------------ Wolvox -> Site

    /** kayitlar: [{tablo: GRUP|GRUP_ARA|GRUP_ALT, blkodu, ad, ust_ad?, ust_ad2?, sira?}] */
    private function kategoriler(array $kayitlar): array
    {
        $seviye = ['GRUP' => 1, 'GRUP_ARA' => 2, 'GRUP_ALT' => 3];
        usort($kayitlar, static fn($a, $b) => ($seviye[$a['tablo']] ?? 9) <=> ($seviye[$b['tablo']] ?? 9));
        $ekle = $this->db->prepare(
            'INSERT INTO kategoriler (ust_id, ad, slug, seviye, wolvox_tablo, wolvox_blkodu, sira)
             VALUES (:ust, :ad, :slug, :sev, :tablo, :bl, :sira)
             ON DUPLICATE KEY UPDATE ust_id = VALUES(ust_id), ad = VALUES(ad), sira = VALUES(sira)'
        );
        $bul = $this->db->prepare('SELECT id FROM kategoriler WHERE ad = ? AND seviye = ? LIMIT 1');
        $n = 0;
        foreach ($kayitlar as $k) {
            $sev = $seviye[$k['tablo']] ?? null;
            if ($sev === null || trim((string)$k['ad']) === '') {
                continue;
            }
            $ust = null;
            if ($sev > 1 && !empty($k['ust_ad'])) {
                $bul->execute([$k['ust_ad'], $sev - 1]);
                $ust = $bul->fetchColumn() ?: null;
            }
            $ekle->execute([
                'ust' => $ust, 'ad' => $k['ad'], 'slug' => Metin::slug($k['ad']) . '-' . $sev . '-' . $k['blkodu'],
                'sev' => $sev, 'tablo' => $k['tablo'], 'bl' => (int)$k['blkodu'], 'sira' => (int)($k['sira'] ?? 0),
            ]);
            $n++;
        }
        return ['islenen' => $n];
    }

    /** kayitlar: [{blkodu, ad}] */
    private function markalar(array $kayitlar): array
    {
        $st = $this->db->prepare(
            'INSERT INTO markalar (ad, wolvox_blkodu) VALUES (?, ?)
             ON DUPLICATE KEY UPDATE wolvox_blkodu = VALUES(wolvox_blkodu)'
        );
        foreach ($kayitlar as $k) {
            $st->execute([$k['ad'], (int)$k['blkodu']]);
        }
        return ['islenen' => count($kayitlar)];
    }

    /**
     * kayitlar: [{blkodu, stok_kodu, ad, barkod, birim, kdv_orani, grubu, ara_grubu, alt_grubu,
     *             marka, model, doviz, miktar, aktif, eticaret_aciklama, satis_fiyati_1}]
     */
    private function stoklar(array $kayitlar): array
    {
        $onbellek = $this->db->prepare(
            'INSERT INTO wolvox_stoklar (wolvox_blkodu, stok_kodu, ad, grubu, ara_grubu, alt_grubu, marka, birim, miktar, satis_fiyati_1, aktif, guncellendi)
             VALUES (:bl, :kod, :ad, :g, :ag, :alt, :marka, :birim, :mik, :fiyat, :aktif, NOW())
             ON DUPLICATE KEY UPDATE stok_kodu = VALUES(stok_kodu), ad = VALUES(ad), grubu = VALUES(grubu),
               ara_grubu = VALUES(ara_grubu), alt_grubu = VALUES(alt_grubu), marka = VALUES(marka), birim = VALUES(birim),
               miktar = VALUES(miktar), satis_fiyati_1 = VALUES(satis_fiyati_1), aktif = VALUES(aktif), guncellendi = NOW()'
        );
        // Siteye eklenmiş ürünlerde Wolvox'tan gelen alanları güncelle (açıklama/görsel sitede kalır)
        $urun = $this->db->prepare(
            'UPDATE urunler SET stok_kodu = :kod, ad = :ad, barkod = :barkod, birim = :birim, kdv_orani = :kdv,
               doviz = :doviz, stok_miktari = :mik, wolvox_aktif = :aktif, model = :model, senkron_tarihi = NOW(),
               aciklama = COALESCE(aciklama, :aciklama)
             WHERE wolvox_blkodu = :bl'
        );
        $this->db->beginTransaction();
        try {
            foreach ($kayitlar as $k) {
                $bl = (int)$k['blkodu'];
                $mik = (float)($k['miktar'] ?? 0);
                $onbellek->execute([
                    'bl' => $bl, 'kod' => $k['stok_kodu'], 'ad' => $k['ad'], 'g' => $k['grubu'] ?? null,
                    'ag' => $k['ara_grubu'] ?? null, 'alt' => $k['alt_grubu'] ?? null, 'marka' => $k['marka'] ?? null,
                    'birim' => $k['birim'] ?? null, 'mik' => $mik,
                    'fiyat' => isset($k['satis_fiyati_1']) ? (float)$k['satis_fiyati_1'] : null,
                    'aktif' => (int)($k['aktif'] ?? 1),
                ]);
                $urun->execute([
                    'bl' => $bl, 'kod' => $k['stok_kodu'], 'ad' => $k['ad'], 'barkod' => $k['barkod'] ?? null,
                    'birim' => ($k['birim'] ?? '') ?: 'ADET', 'kdv' => (float)($k['kdv_orani'] ?? 20),
                    'doviz' => $k['doviz'] ?? null, 'mik' => $mik, 'aktif' => (int)($k['aktif'] ?? 1),
                    'model' => $k['model'] ?? null, 'aciklama' => $k['eticaret_aciklama'] ?? null,
                ]);
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
        return ['islenen' => count($kayitlar)];
    }

    /** kayitlar: [{blkodu, stok_blkodu, fiyat_no, birim, fiyat, doviz}] — yalnızca SATIŞ fiyatları (ALIS_SATIS=2) */
    private function fiyatlar(array $kayitlar): array
    {
        $urunId = $this->db->prepare('SELECT id FROM urunler WHERE wolvox_blkodu = ?');
        $st = $this->db->prepare(
            'INSERT INTO urun_fiyatlari (urun_id, fiyat_no, birim, fiyat, doviz, wolvox_blkodu)
             VALUES (?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE fiyat = VALUES(fiyat), doviz = VALUES(doviz), wolvox_blkodu = VALUES(wolvox_blkodu)'
        );
        $n = 0;
        foreach ($kayitlar as $k) {
            $urunId->execute([(int)$k['stok_blkodu']]);
            $id = $urunId->fetchColumn();
            if (!$id) {
                continue; // ürün sitede yok; fiyatı wolvox_stoklar.satis_fiyati_1 ile önbellekte
            }
            $doviz = ($k['doviz'] ?? 'TL') === 'TL' ? null : $k['doviz'];
            $st->execute([$id, (int)$k['fiyat_no'], ($k['birim'] ?? '') ?: 'ADET', (float)$k['fiyat'], $doviz, (int)$k['blkodu']]);
            $n++;
        }
        return ['islenen' => $n];
    }

    /** kayitlar: [{blkodu, cari_kodu, fiyat_no, iskonto_orani, isk1, isk2, isk3, vade_gun, bakiye, aktif}] */
    private function cariler(array $kayitlar): array
    {
        $st = $this->db->prepare(
            'UPDATE uyeler SET wolvox_carikodu = :kod, fiyat_no = :fno, vade_gun = :vade, bakiye = :bakiye,
               bakiye_guncellendi = NOW(),
               durum = IF(:aktif = 0 AND durum = \'aktif\', \'pasif\', durum)
             WHERE wolvox_blkodu = :bl'
        );
        $n = 0;
        foreach ($kayitlar as $k) {
            $st->execute([
                'bl' => (int)$k['blkodu'], 'kod' => $k['cari_kodu'],
                'fno' => isset($k['fiyat_no']) ? (int)$k['fiyat_no'] : null,
                'vade' => isset($k['vade_gun']) ? (int)$k['vade_gun'] : null,
                'bakiye' => round((float)($k['bakiye'] ?? 0), 2), 'aktif' => (int)($k['aktif'] ?? 1),
            ]);
            $n += $st->rowCount();
        }
        return ['guncellenen' => $n];
    }

    /**
     * kayitlar: [{blkodu, cari_blkodu, tarih, vade, evrak_no, islem_turu, aciklama, borc, alacak, silindi}]
     * tam_liste=true ise gönderilen carilerin listede olmayan hareketleri silinir.
     */
    private function cariHareketler(array $kayitlar, bool $tamListe): array
    {
        $uye = $this->db->prepare('SELECT id FROM uyeler WHERE wolvox_blkodu = ?');
        $ekle = $this->db->prepare(
            'INSERT INTO cari_hareketler (wolvox_blkodu, uye_id, tarih, vade, evrak_no, islem_turu, aciklama, borc, alacak)
             VALUES (:bl, :uye, :tarih, :vade, :evrak, :tur, :acik, :borc, :alacak)
             ON DUPLICATE KEY UPDATE tarih = VALUES(tarih), vade = VALUES(vade), evrak_no = VALUES(evrak_no),
               islem_turu = VALUES(islem_turu), aciklama = VALUES(aciklama), borc = VALUES(borc), alacak = VALUES(alacak)'
        );
        $sil = $this->db->prepare('DELETE FROM cari_hareketler WHERE wolvox_blkodu = ?');
        $uyeOnbellek = [];
        $gorulen = [];
        $n = 0;
        $this->db->beginTransaction();
        try {
            foreach ($kayitlar as $k) {
                $cbl = (int)$k['cari_blkodu'];
                if (!array_key_exists($cbl, $uyeOnbellek)) {
                    $uye->execute([$cbl]);
                    $uyeOnbellek[$cbl] = $uye->fetchColumn() ?: null;
                }
                $uyeId = $uyeOnbellek[$cbl];
                if ($uyeId === null) {
                    continue; // sitede üyesi olmayan cari
                }
                if (!empty($k['silindi'])) {
                    $sil->execute([(int)$k['blkodu']]);
                    continue;
                }
                $ekle->execute([
                    'bl' => (int)$k['blkodu'], 'uye' => $uyeId, 'tarih' => $k['tarih'], 'vade' => $k['vade'] ?? null,
                    'evrak' => $k['evrak_no'] ?? null, 'tur' => isset($k['islem_turu']) ? (int)$k['islem_turu'] : null,
                    'acik' => $k['aciklama'] ?? null, 'borc' => (float)($k['borc'] ?? 0), 'alacak' => (float)($k['alacak'] ?? 0),
                ]);
                $gorulen[$uyeId][] = (int)$k['blkodu'];
                $n++;
            }
            if ($tamListe) {
                foreach ($gorulen as $uyeId => $bllar) {
                    $yer = implode(',', array_fill(0, count($bllar), '?'));
                    $this->db->prepare("DELETE FROM cari_hareketler WHERE uye_id = ? AND wolvox_blkodu NOT IN ($yer)")
                        ->execute([$uyeId, ...$bllar]);
                }
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
        return ['islenen' => $n];
    }

    // ------------------------------------------------------------------ Site -> Wolvox

    /** Bekleyen işleri yükleriyle birlikte verir ve "isleniyor" olarak işaretler. */
    private function kuyruk(int $limit): array
    {
        $limit = max(1, min($limit, 100));
        // 15 dakikadan uzun süre "isleniyor"da kalan işler yeniden denenir
        $this->db->exec("UPDATE senkron_kuyrugu SET durum = 'bekliyor'
                         WHERE durum = 'isleniyor' AND islendi < NOW() - INTERVAL 15 MINUTE");
        $isler = $this->db->query(
            "SELECT * FROM senkron_kuyrugu WHERE durum = 'bekliyor' AND deneme < 5 ORDER BY id LIMIT $limit"
        )->fetchAll();
        $isaretle = $this->db->prepare("UPDATE senkron_kuyrugu SET durum = 'isleniyor', islendi = NOW(), deneme = deneme + 1 WHERE id = ?");
        $cikti = [];
        foreach ($isler as $is) {
            $yuk = match ($is['tip']) {
                'cari_ac', 'cari_guncelle' => $this->cariYuku((int)$is['kayit_id']),
                'siparis_yaz', 'siparis_durum' => $this->siparisYuku((int)$is['kayit_id']),
                default => null,
            };
            // Üyenin carisi Wolvox'ta henüz açılmadıysa siparişi beklet (cari_ac işi önce tamamlanmalı)
            if ($yuk !== null && $is['tip'] === 'siparis_yaz' && $yuk['uye_id'] !== null && $yuk['cari_blkodu'] === null) {
                continue;
            }
            if ($yuk === null) {
                $this->db->prepare("UPDATE senkron_kuyrugu SET durum = 'hata', hata = 'Kayıt bulunamadı' WHERE id = ?")
                    ->execute([$is['id']]);
                continue;
            }
            $isaretle->execute([$is['id']]);
            $cikti[] = ['id' => (int)$is['id'], 'tip' => $is['tip'], 'yuk' => $yuk];
        }
        return ['isler' => $cikti];
    }

    private function cariYuku(int $uyeId): ?array
    {
        $st = $this->db->prepare(
            'SELECT u.*, t.ad AS uyelik_tipi, t.wolvox_cari_grubu, t.fiyat_no AS tip_fiyat_no
             FROM uyeler u JOIN uyelik_tipleri t ON t.id = u.uyelik_tipi_id WHERE u.id = ?'
        );
        $st->execute([$uyeId]);
        $u = $st->fetch();
        if (!$u) {
            return null;
        }
        $adr = $this->db->prepare('SELECT * FROM uye_adresleri WHERE uye_id = ? ORDER BY varsayilan DESC, id');
        $adr->execute([$uyeId]);
        unset($u['sifre_hash']);
        $u['fiyat_no'] = $u['fiyat_no'] ?? $u['tip_fiyat_no'];
        $u['adresler'] = $adr->fetchAll();
        return $u;
    }

    private function siparisYuku(int $siparisId): ?array
    {
        $st = $this->db->prepare(
            'SELECT s.*, u.wolvox_blkodu AS cari_blkodu, u.wolvox_carikodu AS cari_kodu, k.ad AS kargo_firmasi
             FROM siparisler s LEFT JOIN uyeler u ON u.id = s.uye_id
             LEFT JOIN kargo_firmalari k ON k.id = s.kargo_firma_id WHERE s.id = ?'
        );
        $st->execute([$siparisId]);
        $s = $st->fetch();
        if (!$s) {
            return null;
        }
        $kal = $this->db->prepare(
            'SELECT k.*, u.wolvox_blkodu AS stok_blkodu FROM siparis_kalemleri k
             LEFT JOIN urunler u ON u.id = k.urun_id WHERE k.siparis_id = ? ORDER BY k.id'
        );
        $kal->execute([$siparisId]);
        $s['kalemler'] = $kal->fetchAll();
        return $s;
    }

    /** kayitlar: [{id, basarili: bool, hata?, wolvox_blkodu?, wolvox_kodu?, kalemler?: [{id, wolvox_blkodu}]}] */
    private function kuyrukSonuc(array $kayitlar): array
    {
        $isSt = $this->db->prepare('SELECT * FROM senkron_kuyrugu WHERE id = ?');
        foreach ($kayitlar as $k) {
            $isSt->execute([(int)$k['id']]);
            $is = $isSt->fetch();
            if (!$is) {
                continue;
            }
            if (empty($k['basarili'])) {
                $this->db->prepare("UPDATE senkron_kuyrugu SET durum = IF(deneme >= 5, 'hata', 'bekliyor'), hata = ? WHERE id = ?")
                    ->execute([mb_substr((string)($k['hata'] ?? 'Bilinmeyen hata'), 0, 1000), $is['id']]);
                if (in_array($is['tip'], ['siparis_yaz'], true)) {
                    $this->db->prepare("UPDATE siparisler SET wolvox_aktarim = 'hata', wolvox_hata = ? WHERE id = ?")
                        ->execute([mb_substr((string)($k['hata'] ?? ''), 0, 500), $is['kayit_id']]);
                }
                $this->gunluk('site_wolvox', $is['tip'], 1, 'hata', (string)($k['hata'] ?? ''), null);
                continue;
            }
            $this->db->beginTransaction();
            try {
                switch ($is['tip']) {
                    case 'cari_ac':
                        $this->db->prepare('UPDATE uyeler SET wolvox_blkodu = ?, wolvox_carikodu = ?, cari_acildi = NOW() WHERE id = ?')
                            ->execute([(int)$k['wolvox_blkodu'], $k['wolvox_kodu'], $is['kayit_id']]);
                        break;
                    case 'siparis_yaz':
                        $this->db->prepare("UPDATE siparisler SET wolvox_blkodu = ?, wolvox_aktarim = 'aktarildi',
                                            wolvox_hata = NULL, wolvox_aktarim_tarihi = NOW() WHERE id = ?")
                            ->execute([(int)$k['wolvox_blkodu'], $is['kayit_id']]);
                        $kal = $this->db->prepare('UPDATE siparis_kalemleri SET wolvox_blkodu = ? WHERE id = ? AND siparis_id = ?');
                        foreach ($k['kalemler'] ?? [] as $kalem) {
                            $kal->execute([(int)$kalem['wolvox_blkodu'], (int)$kalem['id'], $is['kayit_id']]);
                        }
                        break;
                }
                $this->db->prepare("UPDATE senkron_kuyrugu SET durum = 'tamam', hata = NULL, islendi = NOW() WHERE id = ?")
                    ->execute([$is['id']]);
                $this->db->commit();
            } catch (\Throwable $e) {
                $this->db->rollBack();
                throw $e;
            }
            $this->gunluk('site_wolvox', $is['tip'], 1, 'basarili', $k['wolvox_kodu'] ?? null, null);
        }
        return ['islenen' => count($kayitlar)];
    }

    private function durum(): array
    {
        return [
            'zaman'   => date('c'),
            'bekleyen' => (int)$this->db->query("SELECT COUNT(*) FROM senkron_kuyrugu WHERE durum = 'bekliyor'")->fetchColumn(),
            // Ajanın sadece sitede yayınlanan / bağlı kayıtları göndermesi için
            'uye_carileri' => array_map('intval', $this->db->query('SELECT wolvox_blkodu FROM uyeler WHERE wolvox_blkodu IS NOT NULL')->fetchAll(PDO::FETCH_COLUMN)),
        ];
    }

    public function gunluk(string $yon, string $islem, int $sayi, string $sonuc, ?string $mesaj, ?int $sure): void
    {
        $this->db->prepare('INSERT INTO senkron_gunlugu (yon, islem, kayit_sayisi, sonuc, mesaj, sure_ms) VALUES (?,?,?,?,?,?)')
            ->execute([$yon, $islem, $sayi, $sonuc, $mesaj !== null ? mb_substr($mesaj, 0, 1000) : null, $sure]);
    }

    // ------------------------------------------------------------------ Kuyruğa ekleme (site tarafı kullanır)

    public static function kuyrugaEkle(PDO $db, string $tip, int $kayitId): void
    {
        $var = $db->prepare("SELECT id FROM senkron_kuyrugu WHERE tip = ? AND kayit_id = ? AND durum IN ('bekliyor','isleniyor')");
        $var->execute([$tip, $kayitId]);
        if (!$var->fetchColumn()) {
            $db->prepare('INSERT INTO senkron_kuyrugu (tip, kayit_id) VALUES (?, ?)')->execute([$tip, $kayitId]);
        }
    }
}
