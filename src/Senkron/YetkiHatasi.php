<?php
declare(strict_types=1);

namespace App\Senkron;

/** Senkron ajanı kimlik doğrulaması başarısız olduğunda atılır (HTTP 401). */
final class YetkiHatasi extends \RuntimeException
{
}
