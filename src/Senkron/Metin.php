<?php
declare(strict_types=1);

namespace App\Senkron;

final class Metin
{
    /** Türkçe karakterleri dönüştürerek URL dostu kısa ad üretir. */
    public static function slug(string $metin): string
    {
        $tr = ['ç' => 'c', 'Ç' => 'c', 'ğ' => 'g', 'Ğ' => 'g', 'ı' => 'i', 'I' => 'i', 'İ' => 'i',
               'ö' => 'o', 'Ö' => 'o', 'ş' => 's', 'Ş' => 's', 'ü' => 'u', 'Ü' => 'u',
               'â' => 'a', 'Â' => 'a', 'î' => 'i', 'û' => 'u'];
        $s = strtr($metin, $tr);
        $s = strtolower($s);
        $s = preg_replace('/[^a-z0-9]+/', '-', $s) ?? '';
        $s = trim($s, '-');
        return $s === '' ? 'kayit' : substr($s, 0, 120);
    }
}
