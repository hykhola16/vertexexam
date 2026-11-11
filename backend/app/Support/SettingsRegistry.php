<?php

namespace App\Support;

use InvalidArgumentException;

final class SettingsRegistry
{
    public static function all(): array
    {
        return (array) config('setting_definitions', []);
    }

    public static function definition(string $namespace, string $key): array
    {
        $definition = self::all()[$namespace][$key] ?? null;
        if (!is_array($definition)) throw new InvalidArgumentException('Unknown setting key.');
        return $definition;
    }

    public static function assertValue(array $definition, mixed $value): string
    {
        if (!is_string($value)) throw new InvalidArgumentException('Setting must be text.');
        $max = (int)($definition['max'] ?? 255);
        if ($value === '' || (function_exists('mb_strlen') ? mb_strlen($value,'UTF-8') : (preg_match_all('/./us',$value) ?: 0)) > $max) throw new InvalidArgumentException('Invalid value length.');
        if (($definition['type'] ?? 'string') === 'boolean') {
            if(!in_array(strtolower(trim($value)),['true','false'],true))throw new InvalidArgumentException('Expected true or false.');
            $value=strtolower(trim($value));
        }
        if (($definition['type'] ?? 'string') === 'email' && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Invalid email.');
        }
        if (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', $value)) {
            throw new InvalidArgumentException('Unsupported control characters.');
        }
        return $value;
    }
}
