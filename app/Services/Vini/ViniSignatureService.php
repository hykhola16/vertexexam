<?php

namespace App\Services\Vini;

class ViniSignatureService
{
    public const SIGNATURE = "\u{2013} Vini Ma\u{2019}am 😊";

    public function append(string $message): string
    {
        $trimmed = trim($this->strip($message));

        return $trimmed === '' ? self::SIGNATURE : $trimmed.' '.self::SIGNATURE;
    }

    public function strip(string $message): string
    {
        $trimmed = trim($message);
        if ($trimmed === '') {
            return '';
        }

        $pattern = '/\s*[\-\x{2013}\x{2014}]?\s*Vini\s+Ma(?:\'|’)?am(?:\s*😊)?\s*$/u';

        return trim((string) preg_replace($pattern, '', $trimmed));
    }
}
