<?php
declare(strict_types=1);

namespace Ajan;

use PDO;

/**
 * Wolvox 9 (Firebird 2.5) okuma/yazma.
 * Bağlantı karakter seti UTF8: Firebird WIN1254 alanları kendisi dönüştürür.
 */
final class Wolvox
{
    /** Şablon cariden kopyalanabilecek (kişisel olmayan) alanlar */
    private const CARI_SABLON_ALANLARI = [
        'GRUBU', 'ARA_GRUBU', 'ALT_GRUBU', 'OZEL_KODU1', 'OZEL_KODU2', 'OZEL_KODU3', 'DOVIZ_KULLAN', 'DOVIZ_BIRIMI',
        'KREDI_LIMIT_UYARI', 'KREDI_LIMITI_CEKSENET', 'VADE_KULLAN', 'VADE_GUN', 'VADE_AY', 'VADE_ORANI', 'PAZARLAMA_KULLAN',
        'MUHKODU_ALIS', 'MUHKODU_SATIS', 'STOK_FIYATI', 'YASLANDIRMA_GRUBU', 'RISKLI_MUSTERI', 'ISKONTO', 'ISKONTO_ORAN',
        'ISK1_KULLAN', 'ISK1_ORAN', 'ISK2_KULLAN', 'ISK2_ORAN', 'ISK3_KULLAN', 'ISK3_ORAN', 'SUBE_KODU', 'EFATURA_KULLAN',
        'EFATURA_SENARYO', 'ALICI_GRUBU', 'ROTA_GRUBU', 'TAKSITLI_MUSTERI',
    ];
    private const CARI_VARSAYILAN = [
        'DOVIZ_KULLAN' => 0, 'KREDI_LIMIT_UYARI' => 0, 'VADE_KULLAN' => 0, 'PAZARLAMA_KULLAN' => 0, 'RISKLI_MUSTERI' => 0,
        'ISKONTO' => 0, 'ISK1_KULLAN' => 0, 'ISK2_KULLAN' => 0, 'ISK3_KULLAN' => 0, 'STOK_FIYATI' => 1,
    ];
    /** Son alınan siparişten kopyalanan bayrak alanları (müşteri bilgisi içermez) */
    private const SIPARIS_SABLON_ALANLARI = [
        'KDV_DURUMU', 'DOVIZ_KULLAN', 'DOVIZ_BIRIMI', 'KPBDVZ', 'VADE_DURUMU', 'STOK_BLOKE', 'SUBE_KODU', 'PAZ_DURUMU',
        'YUVARLAMA_KULLAN', 'ISK_KUL_CARI', 'ISK_KUL_1', 'ISK_KUL_2', 'ISK_KUL_3', 'ISK_KUL_STOK', 'ISK_KUL_OZEL', 'ISK_KUL_ALT',
    ];
    private const SIPARISHR_SABLON_ALANLARI = ['DEPO_ADI', 'KDV_DURUMU', 'KPBDVZ', 'BIRIM_CARPANI'];

    private ?array $siparisSablonu = null;

    public function __construct(private PDO $db, private array $ayar)
    {
    }

    public static function baglan(array $a): PDO
    {
        return new PDO($a['dsn'], $a['kullanici'], $a['sifre'], [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_CASE               => PDO::CASE_UPPER,
        ]);
    }

    // ================================================================ OKUMA

    /** @return array<int, array> BLKODU => stok kaydı (site API biçiminde) */
    public function stoklar(): array
    {
        $miktar = [];
        foreach ($this->db->query(
            'SELECT BLSTKODU, SUM(COALESCE(KPB_GMIK,0) - COALESCE(KPB_CMIK,0)) AS MIKTAR
             FROM STOKHR WHERE COALESCE(SILINDI,0) = 0 GROUP BY BLSTKODU'
        ) as $r) {
            $miktar[(int)$r['BLSTKODU']] = round((float)$r['MIKTAR'], 3);
        }
        $fiyat1 = [];
        foreach ($this->db->query(
            'SELECT BLSTKODU, FIYATI FROM STOK_FIYAT WHERE ALIS_SATIS = 2 AND FIYAT_NO = 1 AND FIYATI > 0'
        ) as $r) {
            $fiyat1[(int)$r['BLSTKODU']] = (float)$r['FIYATI'];
        }
        $cikti = [];
        foreach ($this->db->query(
            'SELECT BLKODU, STOKKODU, STOK_ADI, BARKODU, BIRIMI, KDV_ORANI, GRUBU, ARA_GRUBU, ALT_GRUBU,
                    MARKASI, MODELI, DOVIZ_BIRIMI, AKTIF, ETICARET_ACIKLAMA FROM STOK'
        ) as $r) {
            $bl = (int)$r['BLKODU'];
            $cikti[$bl] = [
                'blkodu'      => $bl,
                'stok_kodu'   => self::metin($r['STOKKODU']),
                'ad'          => self::metin($r['STOK_ADI']) ?? '',
                'barkod'      => self::metin($r['BARKODU']),
                'birim'       => self::metin($r['BIRIMI']) ?? 'ADET',
                'kdv_orani'   => (float)($r['KDV_ORANI'] ?? 20),
                'grubu'       => self::metin($r['GRUBU']),
                'ara_grubu'   => self::metin($r['ARA_GRUBU']),
                'alt_grubu'   => self::metin($r['ALT_GRUBU']),
                'marka'       => self::metin($r['MARKASI']),
                'model'       => self::metin($r['MODELI']),
                'doviz'       => self::metin($r['DOVIZ_BIRIMI']),
                'miktar'      => $miktar[$bl] ?? 0.0,
                'aktif'       => (int)($r['AKTIF'] ?? 1) === 0 ? 0 : 1,
                'eticaret_aciklama' => self::metin(self::blob($r['ETICARET_ACIKLAMA'])),
                'satis_fiyati_1' => $fiyat1[$bl] ?? null,
            ];
        }
        return $cikti;
    }

    /** Yalnızca satış fiyatları (ALIS_SATIS = 2). KPB_MI: 1 = TL, 2 = döviz. */
    public function fiyatlar(): array
    {
        $cikti = [];
        foreach ($this->db->query(
            'SELECT F.BLKODU, F.BLSTKODU, F.FIYAT_NO, F.BIRIMI, F.FIYATI, F.KPB_MI, S.DOVIZ_BIRIMI
             FROM STOK_FIYAT F JOIN STOK S ON S.BLKODU = F.BLSTKODU
             WHERE F.ALIS_SATIS = 2 AND F.FIYATI > 0 AND F.FIYAT_NO BETWEEN 1 AND 4'
        ) as $r) {
            $cikti[] = [
                'blkodu'      => (int)$r['BLKODU'],
                'stok_blkodu' => (int)$r['BLSTKODU'],
                'fiyat_no'    => (int)$r['FIYAT_NO'],
                'birim'       => self::metin($r['BIRIMI']),
                'fiyat'       => (float)$r['FIYATI'],
                'doviz'       => (int)$r['KPB_MI'] === 2 ? (self::metin($r['DOVIZ_BIRIMI']) ?? 'USD') : 'TL',
            ];
        }
        return $cikti;
    }

    /** Stoklarda kullanılan grup / ara grup / alt grup adları. */
    public function kategoriler(array $stoklar): array
    {
        $kullanilan = ['GRUP' => [], 'GRUP_ARA' => [], 'GRUP_ALT' => []];
        foreach ($stoklar as $s) {
            foreach (['GRUP' => 'grubu', 'GRUP_ARA' => 'ara_grubu', 'GRUP_ALT' => 'alt_grubu'] as $t => $alan) {
                if ($s[$alan] !== null) {
                    $kullanilan[$t][mb_strtoupper($s[$alan])] = true;
                }
            }
        }
        $cikti = [];
        $sorgular = [
            'GRUP'     => 'SELECT BLKODU, GRUP_ADI, MODUL, SIRA_NO, NULL AS UST1, NULL AS UST2 FROM GRUP',
            'GRUP_ARA' => 'SELECT BLKODU, GRUP_ADI, MODUL, SIRA_NO, UST_GRUP_ADI AS UST1, NULL AS UST2 FROM GRUP_ARA',
            'GRUP_ALT' => 'SELECT BLKODU, GRUP_ADI, MODUL, SIRA_NO, UST_GRUP_ADI AS UST1, UST_GRUP_ADI2 AS UST2 FROM GRUP_ALT',
        ];
        foreach ($sorgular as $tablo => $sql) {
            $secilen = [];
            foreach ($this->db->query($sql) as $r) {
                $ad = self::metin($r['GRUP_ADI']);
                if ($ad === null || !isset($kullanilan[$tablo][mb_strtoupper($ad)])) {
                    continue;
                }
                $anahtar = mb_strtoupper($ad . '|' . ($r['UST1'] ?? ''));
                // Aynı ad başka modüllerde de tanımlıysa STOK modülündekini tercih et
                $stokModulu = str_contains(mb_strtoupper((string)$r['MODUL']), 'STOK');
                if (isset($secilen[$anahtar]) && !$stokModulu) {
                    continue;
                }
                $secilen[$anahtar] = [
                    'tablo' => $tablo, 'blkodu' => (int)$r['BLKODU'], 'ad' => $ad,
                    'ust_ad' => self::metin($r['UST1']), 'ust_ad2' => self::metin($r['UST2']), 'sira' => (int)($r['SIRA_NO'] ?? 0),
                ];
            }
            array_push($cikti, ...array_values($secilen));
        }
        return $cikti;
    }

    public function markalar(array $stoklar): array
    {
        $kullanilan = [];
        foreach ($stoklar as $s) {
            if ($s['marka'] !== null) {
                $kullanilan[mb_strtoupper($s['marka'])] = true;
            }
        }
        $cikti = [];
        foreach ($this->db->query('SELECT BLKODU, MARKASI FROM MARKA') as $r) {
            $ad = self::metin($r['MARKASI']);
            if ($ad !== null && isset($kullanilan[mb_strtoupper($ad)])) {
                $cikti[mb_strtoupper($ad)] = ['blkodu' => (int)$r['BLKODU'], 'ad' => $ad];
            }
        }
        return array_values($cikti);
    }

    /** Sitede üyesi olan cariler (bakiye dahil). */
    public function cariler(array $blkodlari): array
    {
        $cikti = [];
        foreach (array_chunk($blkodlari, 500) as $parca) {
            $yer = implode(',', array_fill(0, count($parca), '?'));
            $bakiye = [];
            $st = $this->db->prepare(
                "SELECT BLCRKODU, SUM(COALESCE(KPB_BTUT,0)) - SUM(COALESCE(KPB_ATUT,0)) AS BAKIYE
                 FROM CARIHR WHERE COALESCE(SILINDI,0) = 0 AND BLCRKODU IN ($yer) GROUP BY BLCRKODU"
            );
            $st->execute($parca);
            foreach ($st as $r) {
                $bakiye[(int)$r['BLCRKODU']] = (float)$r['BAKIYE'];
            }
            $st = $this->db->prepare(
                "SELECT BLKODU, CARIKODU, STOK_FIYATI, VADE_GUN, AKTIF, SILINDI FROM CARI WHERE BLKODU IN ($yer)"
            );
            $st->execute($parca);
            foreach ($st as $r) {
                $bl = (int)$r['BLKODU'];
                $cikti[] = [
                    'blkodu'   => $bl,
                    'cari_kodu' => self::metin($r['CARIKODU']),
                    'fiyat_no' => $r['STOK_FIYATI'] !== null ? max(1, (int)$r['STOK_FIYATI']) : 1,
                    'vade_gun' => $r['VADE_GUN'] !== null ? (int)$r['VADE_GUN'] : null,
                    'bakiye'   => round($bakiye[$bl] ?? 0.0, 2),
                    'aktif'    => ((int)($r['AKTIF'] ?? 1) !== 0 && (int)($r['SILINDI'] ?? 0) === 0) ? 1 : 0,
                ];
            }
        }
        return $cikti;
    }

    /** @return array<int, array[]> cari BLKODU => hareketler */
    public function cariHareketleri(array $blkodlari): array
    {
        $cikti = array_fill_keys($blkodlari, []);
        foreach (array_chunk($blkodlari, 500) as $parca) {
            $yer = implode(',', array_fill(0, count($parca), '?'));
            $st = $this->db->prepare(
                "SELECT BLKODU, BLCRKODU, TARIHI, VADESI, EVRAK_NO, ISLEM_TURU, ACIKLAMA, KPB_BTUT, KPB_ATUT
                 FROM CARIHR WHERE COALESCE(SILINDI,0) = 0 AND BLCRKODU IN ($yer) ORDER BY TARIHI, BLKODU"
            );
            $st->execute($parca);
            foreach ($st as $r) {
                $cikti[(int)$r['BLCRKODU']][] = [
                    'blkodu'      => (int)$r['BLKODU'],
                    'cari_blkodu' => (int)$r['BLCRKODU'],
                    'tarih'       => substr((string)$r['TARIHI'], 0, 19),
                    'vade'        => $r['VADESI'] !== null ? substr((string)$r['VADESI'], 0, 10) : null,
                    'evrak_no'    => self::metin($r['EVRAK_NO']),
                    'islem_turu'  => $r['ISLEM_TURU'] !== null ? (int)$r['ISLEM_TURU'] : null,
                    'aciklama'    => self::metin($r['ACIKLAMA']),
                    'borc'        => round((float)($r['KPB_BTUT'] ?? 0), 2),
                    'alacak'      => round((float)($r['KPB_ATUT'] ?? 0), 2),
                ];
            }
        }
        return $cikti;
    }

    /**
     * Sayaçların son kullanılan numaralarla uyumlu olduğunu kontrol eder.
     * Sayaç değeri son numaradan küçükse yazma güvenli değildir.
     */
    public function sayacKontrol(): array
    {
        $sonuc = [];
        $kontroller = [
            'cari'    => [$this->ayar['cari_sayac'], $this->ayar['cari_onek'], 'SELECT CARIKODU AS KOD FROM CARI WHERE CARIKODU STARTING WITH ?'],
            'siparis' => [$this->ayar['siparis_sayac'], $this->ayar['siparis_onek'],
                          'SELECT SIPARIS_NO AS KOD FROM SIPARIS WHERE SIPARIS_TURU = 1 AND SIPARIS_NO STARTING WITH ?'],
        ];
        foreach ($kontroller as $ad => [$sayac, $onek, $sql]) {
            self::adKontrol($sayac);
            $deger = (int)$this->db->query("SELECT GEN_ID($sayac, 0) AS D FROM RDB\$DATABASE")->fetchColumn();
            $st = $this->db->prepare($sql);
            $st->execute([$onek]);
            $enBuyuk = 0;
            foreach ($st as $r) {
                $sayi = substr(trim((string)$r['KOD']), strlen($onek));
                if (ctype_digit($sayi)) {
                    $enBuyuk = max($enBuyuk, (int)$sayi);
                }
            }
            $sonuc[$ad] = [
                'sayac' => $sayac, 'sayac_degeri' => $deger, 'son_numara' => $enBuyuk,
                'siradaki' => $onek . str_pad((string)($deger + 1), 5, '0', STR_PAD_LEFT),
                'uygun' => $deger >= $enBuyuk,
            ];
        }
        return $sonuc;
    }

    /** Son alınan siparişin bayrak alanları ve ilk kalemi (müşteri bilgisi olmadan). */
    public function ornekSiparis(): ?array
    {
        $bas = $this->db->query(
            'SELECT FIRST 1 * FROM SIPARIS WHERE SIPARIS_TURU = 1 AND COALESCE(SILINDI,0) = 0 ORDER BY BLKODU DESC'
        )->fetch();
        if (!$bas) {
            return null;
        }
        $kal = $this->db->prepare('SELECT FIRST 1 * FROM SIPARISHR WHERE BLMASKODU = ? ORDER BY BLKODU');
        $kal->execute([$bas['BLKODU']]);
        $kalem = $kal->fetch() ?: [];
        $sayisal = static fn(array $r, array $alanlar) => array_intersect_key($r, array_flip($alanlar));
        return [
            'siparis' => $sayisal($bas, array_merge(self::SIPARIS_SABLON_ALANLARI, [
                'SIPARIS_DURUMU', 'KUL_STOK_FIYATI', 'TOPLAM_ALT_KPB', 'TOPLAM_ISK_KPB', 'TOPLAM_ARA_KPB', 'TOPLAM_KDV_KPB',
                'TOPLAM_GENEL_KPB', 'MIKTAR1_TOPLAM', 'KDV_ORANI', 'SOURCE_APP', 'KAYDEDEN',
            ])),
            'kalem' => $sayisal($kalem, array_merge(self::SIPARISHR_SABLON_ALANLARI, [
                'MIKTARI', 'KPB_FIYATI', 'KPB_KDV_HARICFY', 'KPB_IND_FIYAT', 'KPB_ARA_TUTAR', 'KPB_IND_TUTAR', 'ISK_ORAN_CARI',
                'ISK_ORAN_1', 'KDV_ORANI', 'KDV_TUTARI', 'KPB_TOPLAM_TUTAR', 'KPB_KDVLI_TUTAR', 'MIKTARI_KALAN', 'SIRA_NO',
            ])),
        ];
    }

    // ================================================================ YAZMA

    /** Yeni cari açar. @return array{blkodu:int, kod:string} */
    public function cariAc(array $u): array
    {
        $eposta = self::kisa($u['eposta'] ?? null, 60);
        // Aynı üye daha önce aktarıldıysa (sonuç siteye iletilemeden kesilmişse) tekrar açma
        if ($eposta !== null) {
            $st = $this->db->prepare("SELECT FIRST 1 BLKODU, CARIKODU FROM CARI WHERE SOURCE_APP = 'WEB' AND E_MAIL = ?");
            $st->execute([$eposta]);
            if ($r = $st->fetch()) {
                return ['blkodu' => (int)$r['BLKODU'], 'kod' => trim((string)$r['CARIKODU'])];
            }
        }
        $alan = self::CARI_VARSAYILAN;
        if (($sablon = trim((string)($this->ayar['sablon_cari_kodu'] ?? ''))) !== '') {
            $st = $this->db->prepare('SELECT * FROM CARI WHERE CARIKODU = ?');
            $st->execute([$sablon]);
            $r = $st->fetch();
            if (!$r) {
                throw new \RuntimeException("Şablon cari bulunamadı: $sablon");
            }
            foreach (self::CARI_SABLON_ALANLARI as $a) {
                if (array_key_exists($a, $r) && $r[$a] !== null) {
                    $alan[$a] = $r[$a];
                }
            }
        }
        // CARI_ADRES için Wolvox'ta ayrı generator yok; ilk iki adres CARI kartındaki adres alanlarına yazılır
        $adres = $u['adresler'][0] ?? [];
        $adres2 = $u['adresler'][1] ?? [];
        $alan = array_merge($alan, array_filter([
            'GRUBU'         => self::kisa($u['wolvox_cari_grubu'] ?? null, 35),
            'STOK_FIYATI'   => isset($u['fiyat_no']) ? (int)$u['fiyat_no'] : null,
        ], static fn($v) => $v !== null), [
            'ADI'           => self::kisa($u['ad'] ?? null, 50),
            'SOYADI'        => self::kisa($u['soyad'] ?? null, 50),
            'TICARI_UNVANI' => self::kisa($u['ticari_unvan'] ?? null, 250)
                               ?? self::kisa(trim(($u['ad'] ?? '') . ' ' . ($u['soyad'] ?? '')), 250),
            'VERGI_DAIRESI' => self::kisa($u['vergi_dairesi'] ?? null, 250),
            'VERGI_NO'      => self::kisa($u['vergi_no'] ?? null, 20),
            'TC_KIMLIK_NO'  => self::kisa($u['tc_kimlik_no'] ?? null, 11),
            'CEP_TEL'       => self::kisa($u['telefon'] ?? null, 20),
            'E_MAIL'        => $eposta,
            'ADRESI_1'      => self::kisa($adres['adres'] ?? null, 250),
            'ILI_1'         => self::kisa($adres['il'] ?? null, 25),
            'ILCESI_1'      => self::kisa($adres['ilce'] ?? null, 25),
            'ADRESI_2'      => self::kisa($adres2['adres'] ?? null, 250),
            'ILI_2'         => self::kisa($adres2['il'] ?? null, 25),
            'ILCESI_2'      => self::kisa($adres2['ilce'] ?? null, 25),
            'ADRESI_FATURA' => self::kisa($adres['adres'] ?? null, 250),
            'ILI_FATURA'    => self::kisa($adres['il'] ?? null, 25),
            'ILCESI_FATURA' => self::kisa($adres['ilce'] ?? null, 25),
            'AKTIF'         => 1,
            'SILINDI'       => 0,
            'KAYDEDEN'      => self::kisa($this->ayar['kaydeden'] ?? 'WEB', 20),
            'SOURCE_APP'    => 'WEB',
        ]);

        $this->db->beginTransaction();
        try {
            $sayac = $this->ayar['cari_sayac'];
            self::adKontrol($sayac);
            $bl = (int)$this->db->query('SELECT GEN_ID(CARI_GEN, 1) AS D FROM RDB$DATABASE')->fetchColumn();
            $no = (int)$this->db->query("SELECT GEN_ID($sayac, 1) AS D FROM RDB\$DATABASE")->fetchColumn();
            $kod = $this->ayar['cari_onek'] . str_pad((string)$no, 5, '0', STR_PAD_LEFT);
            $alan = ['BLKODU' => $bl, 'CARIKODU' => $kod] + $alan;
            $this->ekle('CARI', $alan, ['KAYIT_TARIHI']);
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
        return ['blkodu' => $bl, 'kod' => $kod];
    }

    /**
     * Site siparişini alınan sipariş olarak yazar.
     * @return array{blkodu:int, no:string, kalemler:array}
     */
    public function siparisYaz(array $s): array
    {
        $etiket = self::kisa('WEB:' . $s['siparis_no'], 50);
        $var = $this->db->prepare("SELECT FIRST 1 BLKODU, SIPARIS_NO FROM SIPARIS WHERE SOURCE_APP = 'WEB' AND EKBILGI_1 = ?");
        $var->execute([$etiket]);
        if ($r = $var->fetch()) {
            return ['blkodu' => (int)$r['BLKODU'], 'no' => trim((string)$r['SIPARIS_NO']), 'kalemler' => $this->kalemEslestir((int)$r['BLKODU'], $s['kalemler'])];
        }

        $cari = $this->cariBul($s);
        if (empty($s['kalemler'])) {
            throw new \RuntimeException('Siparişte kalem yok');
        }
        [$basSablon, $kalemSablon] = $this->siparisSablonu();

        // Kalemler (site fiyatları KDV hariç)
        $kalemler = [];
        $alt = $ara = $kdv = $genel = $miktarTop = 0.0;
        $kdvOzet = [];
        foreach (array_values($s['kalemler']) as $i => $k) {
            if (empty($k['stok_blkodu'])) {
                throw new \RuntimeException('Wolvox stok kartı olmayan ürün: ' . $k['stok_kodu']);
            }
            $miktar = (float)$k['miktar'];
            $fiyat = (float)$k['birim_fiyat'];
            $brut = round($miktar * $fiyat, 2);
            $net = (float)$k['net_tutar'];
            $kdvTutar = (float)$k['kdv_tutari'];
            $oran = (float)$k['kdv_orani'];
            $alt += $brut; $ara += $net; $kdv += $kdvTutar; $genel += (float)$k['toplam']; $miktarTop += $miktar;
            $kdvOzet[(string)$oran]['matrah'] = ($kdvOzet[(string)$oran]['matrah'] ?? 0) + $net;
            $kdvOzet[(string)$oran]['tutar'] = ($kdvOzet[(string)$oran]['tutar'] ?? 0) + $kdvTutar;
            $kalemler[] = ['site_id' => (int)$k['id'], 'alan' => $kalemSablon + [
                'BLSTKODU'         => (int)$k['stok_blkodu'],
                'STOKKODU'         => self::kisa($k['stok_kodu'], 30),
                'STOK_ADI'         => self::kisa($k['urun_adi'], 250),
                'BIRIMI'           => self::kisa($k['birim'], 15),
                'MIKTARI'          => $miktar,
                'KPB_FIYATI'       => $fiyat,
                'KPB_KDV_HARICFY'  => $fiyat,
                'KPB_IND_FIYAT'    => $miktar > 0 ? round($net / $miktar, 4) : $fiyat,
                'KPB_ARA_TUTAR'    => $brut,
                'KPB_IND_TUTAR'    => $net,
                'ISK_ORAN_CARI'    => (float)$k['cari_iskonto'],
                'ISK_ORAN_1'       => (float)$k['iskonto1'],
                'ISK_ORAN_2'       => (float)$k['iskonto2'],
                'ISK_ORAN_3'       => (float)$k['iskonto3'],
                'KDV_ORANI'        => $oran,
                'KDV_TUTARI'       => $kdvTutar,
                'KPB_TOPLAM_TUTAR' => $net,
                'KPB_KDVLI_TUTAR'  => (float)$k['toplam'],
                'MIKTARI_KALAN'    => $miktar,
                'MIKTARI_TESLIM'   => 0,
                'MIKTARI_IPTAL'    => 0,
                'SIRA_NO'          => $i + 1,
            ]];
        }

        $aciklama = [];
        if ((float)$s['kargo_ucreti'] > 0) {
            $aciklama[] = 'Kargo ' . number_format((float)$s['kargo_ucreti'], 2, ',', '.') . ' TL';
        }
        if (!empty($s['kupon_kodu'])) {
            $aciklama[] = 'Kupon ' . $s['kupon_kodu'];
        }
        $aciklama[] = 'Ödeme: ' . $s['odeme_yontemi'];
        $tarih = substr((string)$s['olusturuldu'], 0, 19);

        $this->db->beginTransaction();
        try {
            $bl = (int)$this->db->query('SELECT GEN_ID(SIPARIS_GEN, 1) AS D FROM RDB$DATABASE')->fetchColumn();
            if (($this->ayar['siparis_no'] ?? 'wolvox') === 'site') {
                $no = (string)$s['siparis_no'];
            } else {
                $sayac = $this->ayar['siparis_sayac'];
                self::adKontrol($sayac);
                $n = (int)$this->db->query("SELECT GEN_ID($sayac, 1) AS D FROM RDB\$DATABASE")->fetchColumn();
                $no = $this->ayar['siparis_onek'] . str_pad((string)$n, 5, '0', STR_PAD_LEFT);
            }
            $this->ekle('SIPARIS', $basSablon + [
                'BLKODU'          => $bl,
                'SIPARIS_TURU'    => 1,
                'SIPARIS_NO'      => self::kisa($no, 30),
                'TARIHI'          => $tarih,
                'BLCRKODU'        => $cari['BLKODU'],
                'CARIKODU'        => $cari['CARIKODU'],
                'TICARI_UNVANI'   => self::kisa($s['ticari_unvan'] ?? null, 250) ?? $cari['TICARI_UNVANI'],
                'ADI_SOYADI'      => self::kisa($s['ad_soyad'] ?? null, 101),
                'VERGI_DAIRESI'   => self::kisa($s['vergi_dairesi'] ?? null, 250) ?? $cari['VERGI_DAIRESI'],
                'VERGI_NO'        => self::kisa($s['vergi_no'] ?? null, 20) ?? $cari['VERGI_NO'],
                'CEP_TEL'         => self::kisa($s['telefon'] ?? null, 20),
                'E_MAIL'          => self::kisa($s['eposta'] ?? null, 60),
                'ADRESI'          => self::kisa($s['fatura_adres'] ?? $s['teslimat_adres'], 250),
                'ILI'             => self::kisa($s['fatura_il'] ?? $s['teslimat_il'], 25),
                'ILCESI'          => self::kisa($s['fatura_ilce'] ?? $s['teslimat_ilce'], 25),
                'ADRESI_FATURA'   => self::kisa($s['fatura_adres'] ?? $s['teslimat_adres'], 250),
                'ILI_FATURA'      => self::kisa($s['fatura_il'] ?? $s['teslimat_il'], 25),
                'ILCESI_FATURA'   => self::kisa($s['fatura_ilce'] ?? $s['teslimat_ilce'], 25),
                'SEVK_ADRESI'     => self::kisa($s['teslimat_adres'], 250),
                'SEVK_ILI'        => self::kisa($s['teslimat_il'], 25),
                'SEVK_ILCESI'     => self::kisa($s['teslimat_ilce'], 25),
                'KUL_STOK_FIYATI' => $cari['STOK_FIYATI'] ?? 1,
                'ACIKLAMA'        => self::kisa(implode(' / ', $aciklama), 100),
                'EKBILGI_1'       => $etiket,
                'TOPLAM_ALT_KPB'  => round($alt, 2),
                'TOPLAM_ISK_KPB'  => round($alt - $ara, 2),
                'TOPLAM_ARA_KPB'  => round($ara, 2),
                'TOPLAM_KDV_KPB'  => round($kdv, 2),
                'TOPLAM_GENEL_KPB' => round($genel, 2),
                'YUVARLAMA_KPB'   => 0,
                'MIKTAR1_TOPLAM'  => $miktarTop,
                'SIPARIS_DURUMU'  => self::durumKodu($s['durum']) ?? 1,
                'KARGO_FIRMASI'   => self::kisa($s['kargo_firmasi'] ?? null, 20),
                'KARGO_NO'        => self::kisa($s['kargo_takip_no'] ?? null, 20),
                'SILINDI'         => 0,
                'KAYDEDEN'        => self::kisa($this->ayar['kaydeden'] ?? 'WEB', 20),
                'SOURCE_APP'      => 'WEB',
            ], ['KAYIT_TARIHI', 'DEGISTIRME_TARIHI']);

            $sonuc = [];
            foreach ($kalemler as $k) {
                $kbl = (int)$this->db->query('SELECT GEN_ID(SIPARISHR_GEN, 1) AS D FROM RDB$DATABASE')->fetchColumn();
                $this->ekle('SIPARISHR', ['BLKODU' => $kbl, 'BLMASKODU' => $bl] + $k['alan']);
                $sonuc[] = ['id' => $k['site_id'], 'wolvox_blkodu' => $kbl];
            }
            foreach ($kdvOzet as $oran => $t) {
                $this->ekle('SIPARIS_KDV', [
                    'BLKODU'      => (int)$this->db->query('SELECT GEN_ID(SIPARIS_KDV_GEN, 1) AS D FROM RDB$DATABASE')->fetchColumn(),
                    'BLMASKODU'   => $bl,
                    'KDV_ORANI'   => (float)$oran,
                    'KDV_MATRAHI' => round($t['matrah'], 2),
                    'KDV_TUTARI'  => round($t['tutar'], 2),
                ]);
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
        return ['blkodu' => $bl, 'no' => $no, 'kalemler' => $sonuc];
    }

    /** Site durumunu ve kargo bilgisini Wolvox siparişine işler. */
    public function siparisDurum(array $s): void
    {
        if (empty($s['wolvox_blkodu'])) {
            throw new \RuntimeException('Sipariş henüz Wolvox\'a aktarılmadı');
        }
        $st = $this->db->prepare('SELECT SIPARIS_DURUMU FROM SIPARIS WHERE BLKODU = ?');
        $st->execute([(int)$s['wolvox_blkodu']]);
        $mevcut = $st->fetchColumn();
        if ($mevcut === false) {
            throw new \RuntimeException('Wolvox\'ta sipariş bulunamadı: ' . $s['wolvox_blkodu']);
        }
        $alan = [
            'KARGO_FIRMASI'     => self::kisa($s['kargo_firmasi'] ?? null, 20),
            'KARGO_NO'          => self::kisa($s['kargo_takip_no'] ?? null, 20),
            'KARGO_TARIHI'      => $s['kargo_tarihi'] ?? null,
            'DEGISTIREN'        => self::kisa($this->ayar['kaydeden'] ?? 'WEB', 20),
        ];
        // Muhasebeleşmiş / arşivlenmiş siparişin durumu değiştirilmez (yalnızca kargo bilgisi)
        $yeni = self::durumKodu($s['durum']);
        if ($yeni !== null && in_array((int)$mevcut, [1, 4, 5], true)) {
            $alan['SIPARIS_DURUMU'] = $yeni;
        }
        $set = implode(', ', array_map(static fn($a) => "$a = ?", array_keys($alan)));
        $this->db->prepare("UPDATE SIPARIS SET $set, DEGISTIRME_TARIHI = CURRENT_TIMESTAMP WHERE BLKODU = ?")
            ->execute([...array_values($alan), (int)$s['wolvox_blkodu']]);
    }

    // ================================================================ yardımcılar

    /** Site durumu → SIPARIS_DURUM_TANIM.KODU (iade Wolvox'ta iade faturasıyla yönetilir) */
    public static function durumKodu(string $durum): ?int
    {
        return match ($durum) {
            'beklemede' => 1,
            'onaylandi', 'hazirlaniyor', 'kargolandi', 'kargoda', 'teslim_edildi' => 5,
            'iptal' => 4,
            default => null,
        };
    }

    private function cariBul(array $s): array
    {
        $sql = 'SELECT BLKODU, CARIKODU, TICARI_UNVANI, VERGI_DAIRESI, VERGI_NO, STOK_FIYATI FROM CARI WHERE ';
        if (!empty($s['cari_blkodu'])) {
            $st = $this->db->prepare($sql . 'BLKODU = ?');
            $st->execute([(int)$s['cari_blkodu']]);
        } elseif (($misafir = trim((string)($this->ayar['misafir_cari_kodu'] ?? ''))) !== '' && empty($s['uye_id'])) {
            $st = $this->db->prepare($sql . 'CARIKODU = ?');
            $st->execute([$misafir]);
        } else {
            throw new \RuntimeException('Siparişin carisi yok (üyenin carisi açılmamış ya da misafir_cari_kodu ayarlanmamış)');
        }
        $r = $st->fetch();
        if (!$r) {
            throw new \RuntimeException('Cari Wolvox\'ta bulunamadı');
        }
        foreach ($r as $k => $v) {
            $r[$k] = is_string($v) ? self::metin($v) : $v;
        }
        $r['BLKODU'] = (int)$r['BLKODU'];
        return $r;
    }

    private function siparisSablonu(): array
    {
        if ($this->siparisSablonu === null) {
            $ornek = $this->ornekSiparis();
            $bas = array_filter($ornek['siparis'] ?? [], static fn($v) => $v !== null);
            $bas = array_intersect_key($bas, array_flip(self::SIPARIS_SABLON_ALANLARI));
            $kal = array_filter($ornek['kalem'] ?? [], static fn($v) => $v !== null);
            $kal = array_intersect_key($kal, array_flip(self::SIPARISHR_SABLON_ALANLARI));
            $bas += ['KDV_DURUMU' => 0, 'DOVIZ_KULLAN' => 0, 'STOK_BLOKE' => 0];
            $kal += ['KDV_DURUMU' => 0, 'BIRIM_CARPANI' => 1];
            if (($depo = trim((string)($this->ayar['depo_adi'] ?? ''))) !== '') {
                $kal['DEPO_ADI'] = $depo;
            }
            $this->siparisSablonu = [$bas, $kal];
        }
        return $this->siparisSablonu;
    }

    private function kalemEslestir(int $bl, array $siteKalemleri): array
    {
        $st = $this->db->prepare('SELECT BLKODU FROM SIPARISHR WHERE BLMASKODU = ? ORDER BY SIRA_NO, BLKODU');
        $st->execute([$bl]);
        $wv = $st->fetchAll(PDO::FETCH_COLUMN);
        $sonuc = [];
        foreach (array_values($siteKalemleri) as $i => $k) {
            if (isset($wv[$i])) {
                $sonuc[] = ['id' => (int)$k['id'], 'wolvox_blkodu' => (int)$wv[$i]];
            }
        }
        return $sonuc;
    }

    /** INSERT; $simdi listesindeki alanlar CURRENT_TIMESTAMP alır. */
    private function ekle(string $tablo, array $alan, array $simdi = []): void
    {
        $alan = array_filter($alan, static fn($v) => $v !== null);
        $kolonlar = array_keys($alan);
        $degerler = array_fill(0, count($alan), '?');
        foreach ($simdi as $s) {
            $kolonlar[] = $s;
            $degerler[] = 'CURRENT_TIMESTAMP';
        }
        $this->db->prepare(
            "INSERT INTO $tablo (" . implode(', ', $kolonlar) . ') VALUES (' . implode(', ', $degerler) . ')'
        )->execute(array_values($alan));
    }

    private static function adKontrol(string $ad): void
    {
        if (!preg_match('/^[A-Z0-9_]{1,63}$/', $ad)) {
            throw new \InvalidArgumentException("Geçersiz sayaç adı: $ad");
        }
    }

    private static function blob(mixed $v): ?string
    {
        if (is_resource($v)) {
            $v = stream_get_contents($v);
        }
        return $v === null || $v === false ? null : (string)$v;
    }

    /** Okunan metni temizler: boşsa null, geçersiz UTF-8 ise WIN1254'ten çevirir. */
    public static function metin(mixed $v): ?string
    {
        if ($v === null) {
            return null;
        }
        $v = (string)$v;
        if (!mb_check_encoding($v, 'UTF-8')) {
            $v = (string)iconv('CP1254', 'UTF-8//IGNORE', $v);
        }
        $v = trim($v);
        return $v === '' ? null : $v;
    }

    /** Yazılacak metin: WIN1254'te olmayan karakterleri dönüştürür ve uzunluğu sınırlar. */
    public static function kisa(mixed $v, int $uzunluk): ?string
    {
        $v = self::metin($v);
        if ($v === null) {
            return null;
        }
        $cp = @iconv('UTF-8', 'CP1254//TRANSLIT', $v);
        if ($cp !== false) {
            $v = (string)iconv('CP1254', 'UTF-8', $cp);
        }
        return mb_substr($v, 0, $uzunluk);
    }
}
