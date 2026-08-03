<?php

namespace App\Support;

final class IndiaAdministrativeArea
{
    /**
     * Canonical Google reporting values for Indian states and union territories.
     *
     * @var array<string, string>
     */
    protected const CANONICAL_AREAS = [
        'andhra pradesh' => 'ANDHRA PRADESH',
        'arunachal pradesh' => 'ARUNACHAL PRADESH',
        'assam' => 'ASSAM',
        'bihar' => 'BIHAR',
        'chandigarh' => 'CHANDIGARH',
        'chhattisgarh' => 'CHHATTISGARH',
        'dadra and nagar haveli and daman and diu' => 'DADRA AND NAGAR HAVELI AND DAMAN AND DIU',
        'delhi' => 'DELHI',
        'goa' => 'GOA',
        'gujarat' => 'GUJARAT',
        'haryana' => 'HARYANA',
        'himachal pradesh' => 'HIMACHAL PRADESH',
        'jammu and kashmir' => 'JAMMU AND KASHMIR',
        'jharkhand' => 'JHARKHAND',
        'karnataka' => 'KARNATAKA',
        'kerala' => 'KERALA',
        'ladakh' => 'LADAKH',
        'lakshadweep' => 'LAKSHADWEEP',
        'madhya pradesh' => 'MADHYA PRADESH',
        'maharashtra' => 'MAHARASHTRA',
        'manipur' => 'MANIPUR',
        'meghalaya' => 'MEGHALAYA',
        'mizoram' => 'MIZORAM',
        'nagaland' => 'NAGALAND',
        'odisha' => 'ODISHA',
        'puducherry' => 'PUDUCHERRY',
        'punjab' => 'PUNJAB',
        'rajasthan' => 'RAJASTHAN',
        'sikkim' => 'SIKKIM',
        'tamil nadu' => 'TAMIL NADU',
        'telangana' => 'TELANGANA',
        'tripura' => 'TRIPURA',
        'uttar pradesh' => 'UTTAR PRADESH',
        'uttarakhand' => 'UTTARAKHAND',
        'west bengal' => 'WEST BENGAL',
        'andaman and nicobar islands' => 'ANDAMAN AND NICOBAR ISLANDS',
    ];

    /**
     * Common aliases and abbreviations keyed to canonical areas.
     *
     * @var array<string, string>
     */
    protected const ALIASES = [
        'a n islands' => 'ANDAMAN AND NICOBAR ISLANDS',
        'andaman nicobar' => 'ANDAMAN AND NICOBAR ISLANDS',
        'andaman and nicobar' => 'ANDAMAN AND NICOBAR ISLANDS',
        'andaman nicobar islands' => 'ANDAMAN AND NICOBAR ISLANDS',
        'an' => 'ANDAMAN AND NICOBAR ISLANDS',
        'ap' => 'ANDHRA PRADESH',
        'ar' => 'ARUNACHAL PRADESH',
        'as' => 'ASSAM',
        'br' => 'BIHAR',
        'cg' => 'CHHATTISGARH',
        'ct' => 'CHHATTISGARH',
        'dn h dd' => 'DADRA AND NAGAR HAVELI AND DAMAN AND DIU',
        'dadra nagar haveli daman diu' => 'DADRA AND NAGAR HAVELI AND DAMAN AND DIU',
        'dadra and nagar haveli' => 'DADRA AND NAGAR HAVELI AND DAMAN AND DIU',
        'daman and diu' => 'DADRA AND NAGAR HAVELI AND DAMAN AND DIU',
        'dl' => 'DELHI',
        'nct delhi' => 'DELHI',
        'nct of delhi' => 'DELHI',
        'national capital territory of delhi' => 'DELHI',
        'ga' => 'GOA',
        'gj' => 'GUJARAT',
        'guj' => 'GUJARAT',
        'hr' => 'HARYANA',
        'hp' => 'HIMACHAL PRADESH',
        'jk' => 'JAMMU AND KASHMIR',
        'j and k' => 'JAMMU AND KASHMIR',
        'jh' => 'JHARKHAND',
        'ka' => 'KARNATAKA',
        'kar' => 'KARNATAKA',
        'kl' => 'KERALA',
        'ker' => 'KERALA',
        'la' => 'LADAKH',
        'ld' => 'LAKSHADWEEP',
        'mp' => 'MADHYA PRADESH',
        'mh' => 'MAHARASHTRA',
        'mn' => 'MANIPUR',
        'ml' => 'MEGHALAYA',
        'mz' => 'MIZORAM',
        'nl' => 'NAGALAND',
        'orissa' => 'ODISHA',
        'or' => 'ODISHA',
        'od' => 'ODISHA',
        'py' => 'PUDUCHERRY',
        'pondicherry' => 'PUDUCHERRY',
        'pb' => 'PUNJAB',
        'pun' => 'PUNJAB',
        'rj' => 'RAJASTHAN',
        'raj' => 'RAJASTHAN',
        'sk' => 'SIKKIM',
        'tn' => 'TAMIL NADU',
        'tel' => 'TELANGANA',
        'tg' => 'TELANGANA',
        'ts' => 'TELANGANA',
        'tr' => 'TRIPURA',
        'up' => 'UTTAR PRADESH',
        'uttaranchal' => 'UTTARAKHAND',
        'uk' => 'UTTARAKHAND',
        'ut' => 'UTTARAKHAND',
        'wb' => 'WEST BENGAL',
    ];

    public static function normalize(null|string $value): ?string
    {
        $normalized = self::normalizeKey($value);

        if ($normalized === '') {
            return null;
        }

        return self::ALIASES[$normalized]
            ?? self::CANONICAL_AREAS[$normalized]
            ?? null;
    }

    public static function isValid(null|string $value): bool
    {
        return self::normalize($value) !== null;
    }

    protected static function normalizeKey(null|string $value): string
    {
        $normalized = mb_strtolower(trim((string) $value), 'UTF-8');
        $normalized = str_replace(['&', '.', ',', '-', '_', '/'], [' and ', ' ', ' ', ' ', ' ', ' '], $normalized);

        return preg_replace('/\s+/u', ' ', $normalized) ?: '';
    }
}
