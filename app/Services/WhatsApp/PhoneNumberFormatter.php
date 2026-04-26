<?php

namespace App\Services\WhatsApp;

class PhoneNumberFormatter
{
    public function normalize(?string $phone, ?string $countryCode = null): ?string
    {
        $rawPhone = trim((string) $phone);
        $digits = preg_replace('/\D+/', '', (string) $phone);
        $countryDigits = preg_replace('/\D+/', '', $this->formatCountryCode($countryCode));

        if (! $digits) {
            return null;
        }

        if (str_starts_with($rawPhone, '+')) {
            return $digits;
        }

        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        }

        if ($countryDigits !== '' && str_starts_with($digits, $countryDigits) && strlen($digits) > strlen($countryDigits) + 6) {
            return $digits;
        }

        $localDigits = ltrim($digits, '0');

        if ($localDigits === '') {
            return null;
        }

        return $countryDigits !== ''
            ? $countryDigits.$localDigits
            : $localDigits;
    }

    public function formatCountryCode(?string $countryCode = null): string
    {
        $digits = preg_replace('/\D+/', '', (string) $countryCode);

        return $digits ? '+'.$digits : '+91';
    }

    public function display(?string $phone, ?string $countryCode = null): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);
        $countryDigits = preg_replace('/\D+/', '', $this->formatCountryCode($countryCode));

        if (! $digits) {
            return null;
        }

        if ($countryDigits !== '' && str_starts_with($digits, $countryDigits) && strlen($digits) > strlen($countryDigits) + 6) {
            $digits = substr($digits, strlen($countryDigits));
        }

        return trim($this->formatCountryCode($countryCode).' '.$digits);
    }
}
