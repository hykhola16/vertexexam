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
        $type = $definition['type'] ?? 'string';
        if ($type === 'integer' && (!preg_match('/^[0-9]+$/D', $value) || (int)$value < (int)($definition['min'] ?? 0) || (int)$value > (int)($definition['max_value'] ?? PHP_INT_MAX))) {
            throw new InvalidArgumentException('Value outside the allowed number range.');
        }
        if ($type === 'version' && !preg_match('/^[0-9]+(?:\\.[0-9]+){1,3}$/D',trim($value))) {
            throw new InvalidArgumentException('Use a version such as 2.0.21.');
        }
        if ($type === 'choice' && !in_array($value, $definition['choices'] ?? [], true)) {
            throw new InvalidArgumentException('Select one of the supported options.');
        }
        if ($type === 'hostname' && !preg_match('/^[a-zA-Z0-9][a-zA-Z0-9.-]{0,189}[a-zA-Z0-9]$/D', $value)) {
            throw new InvalidArgumentException('Invalid mail server hostname.');
        }
        if ($type === 'phone' && !preg_match('/^\+?[1-9][0-9]{8,14}$/D', $value)) {
            throw new InvalidArgumentException('WhatsApp business number must include country code.');
        }
        if ($type === 'slug' && !preg_match('/^[a-zA-Z0-9_\-.]{1,100}$/D', $value)) {
            throw new InvalidArgumentException('Invalid approved template name.');
        }
        if ($type === 'locale' && !preg_match('/^[a-z]{2,3}(?:_[A-Z]{2})?$/D', $value)) {
            throw new InvalidArgumentException('Invalid language code.');
        }
        if ($type === 'component' && !preg_match('/^body_[1-9][0-9]*$/D', $value)) {
            throw new InvalidArgumentException('Invalid WhatsApp body component.');
        }
        if ($type === 'button_component' && !preg_match('/^button_[1-9][0-9]*$/D', $value)) {
            throw new InvalidArgumentException('Invalid WhatsApp button component.');
        }
        if ($type === 'email' && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Invalid email.');
        }
        if (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', $value)) {
            throw new InvalidArgumentException('Unsupported control characters.');
        }
        return $value;
    }
}
