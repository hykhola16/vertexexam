<?php

namespace App\Services\DynamicApp;

use Illuminate\Validation\ValidationException;

/** Mirrors Android core:sdui SduiSchema V1. Fail closed, never accept executable actions. */
final class ScreenSchema
{
    public const MIN_SUPPORTED_ANDROID_VERSION = 36;
    public const MAX_DOCUMENT_BYTES = 131072;
    private const MAX_NODES = 96;
    private const MAX_DEPTH = 7;
    private const CAPABILITIES = [
        'vertical_list.v1', 'section.v1', 'hero.v1', 'text.v1', 'exam_card.v1',
        'native_slot.v1', 'divider.v1', 'spacer.v1', 'navigate.v1',
    ];
    private const ROUTES = [
        'HOME', 'CENTER', 'MOCKS', 'WEAKNESS', 'PRACTICE', 'RECOVERY', 'REVISION',
        'ANALYTICS', 'HISTORY', 'BOOKMARKS', 'PROFILE', 'NOTIFICATIONS', 'SETTINGS', 'PLANS',
    ];
    private const SLOTS = [
        'home_exam_picker', 'home_active_mocks', 'home_continue_learning', 'home_learning_tools',
    ];

    public static function capabilities(): array { return self::CAPABILITIES; }

    private static function error(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    private static function exactKeys(array $object, array $required, string $field): void
    {
        $keys = array_keys($object);
        sort($keys);
        sort($required);
        if ($keys !== $required || array_is_list($object)) self::error($field, 'Unsupported or missing field in VDAE schema.');
    }

    private static function localized(array $node, string $key): void
    {
        if (!is_string($node[$key] ?? null)) self::error($key, 'Text must be a string.');
        $value = trim($node[$key]);
        if (preg_match('//u', $value) !== 1 || preg_match('/[\x00-\x09\x0B-\x1F\x7F-\x9F]/u', $value) === 1) {
            self::error($key, 'Text contains invalid control characters.');
        }
        // Android/Kotlin String.length measures UTF-16 code units, not UTF-8 bytes.
        // Keep a pure-pcre fallback for PHP servers without optional iconv.
        if (function_exists('iconv')) {
            $utf16 = iconv('UTF-8', 'UTF-16LE', $value);
            $length = $utf16 === false ? 181 : strlen($utf16) / 2;
        } else {
            $length = preg_match_all('/./us', $value)
                + preg_match_all('/[\x{10000}-\x{10FFFF}]/u', $value);
        }
        if ($length > 180) self::error($key, 'Text is too long (180 characters maximum).');
    }

    public static function canonicalJson(array $document): string
    {
        $raw = json_encode($document, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        if (strlen($raw) > self::MAX_DOCUMENT_BYTES) self::error('document', 'VDAE document exceeds 128 KiB.');
        return $raw;
    }

    /** Full recursive check, including properties the native reader might otherwise ignore. */
    public function validate(array $doc): array
    {
        self::exactKeys($doc, ['schemaVersion', 'screenId', 'revision', 'minAppVersionCode', 'requiredCapabilities', 'layout'], 'document');
        if (($doc['schemaVersion'] ?? null) !== 1 || ($doc['screenId'] ?? null) !== 'HOME') {
            self::error('screenId', 'Only the native HOME schema V1 is available in SDUI-02.');
        }
        if (!is_int($doc['revision']) || $doc['revision'] < 1) self::error('revision', 'Invalid revision.');
        if (!is_int($doc['minAppVersionCode']) || $doc['minAppVersionCode'] < self::MIN_SUPPORTED_ANDROID_VERSION
            || $doc['minAppVersionCode'] > 1000000) {
            self::error('minAppVersionCode', 'Choose a supported Android app version (minimum 36).');
        }
        $caps = $doc['requiredCapabilities'];
        if (!is_array($caps) || !array_is_list($caps) || count($caps) < 1 || count($caps) > 20
            || count(array_filter($caps, 'is_string')) !== count($caps)
            || count(array_unique($caps)) !== count($caps)) {
            self::error('requiredCapabilities', 'Capabilities must be a unique ordered list (1–20).');
        }
        foreach ($caps as $cap) {
            if (!is_string($cap) || !in_array($cap, self::CAPABILITIES, true)) {
                self::error('requiredCapabilities', 'Unsupported native capability.');
            }
        }
        $nodeCount = 0;
        $ids = [];
        $slots = [];
        $walk = function ($node, int $depth) use (&$walk, &$nodeCount, &$ids, &$slots, $caps): void {
            if ($depth > self::MAX_DEPTH || ++$nodeCount > self::MAX_NODES) {
                self::error('layout', 'Screen tree exceeds depth 7 or 96 native components.');
            }
            if (!is_array($node) || array_is_list($node)) self::error('layout', 'A component must be a JSON object.');
            $id = $node['id'] ?? null;
            $type = $node['type'] ?? null;
            if (!is_string($id) || !preg_match('/^[A-Za-z][A-Za-z0-9_-]{0,63}$/D', $id) || isset($ids[$id])) {
                self::error('layout', 'Node ID must be unique (1–64 ASCII characters).');
            }
            $ids[$id] = true;
            if (!is_string($type) || !in_array($type.'.v1', $caps, true)) {
                self::error('layout', 'Undeclared/unsupported component type.');
            }
            $localized = ['titleHi','titleEn'];
            $subtitles = ['subtitleHi','subtitleEn'];
            switch ($type) {
                case 'vertical_list':
                    self::exactKeys($node, ['id','type','children'], 'layout');
                    break;
                case 'section':
                    self::exactKeys($node, ['id','type','children', ...$localized], 'layout');
                    break;
                case 'hero':
                    self::exactKeys($node, ['id','type', ...$localized, ...$subtitles], 'layout');
                    break;
                case 'text':
                    self::exactKeys($node, ['id','type', ...$localized], 'layout');
                    break;
                case 'exam_card':
                    self::exactKeys($node, ['id','type', ...$localized, ...$subtitles, 'action'], 'layout');
                    $action = $node['action'];
                    if (!is_array($action) || array_is_list($action)) self::error('action', 'Invalid action.');
                    self::exactKeys($action, ['type','route'], 'action');
                    if (($action['type'] ?? null) !== 'navigate' || !in_array($action['route'] ?? null, self::ROUTES, true)
                        || !in_array('navigate.v1', $caps, true)) {
                        self::error('action', 'Only approved native navigation routes are available.');
                    }
                    break;
                case 'native_slot':
                    self::exactKeys($node, ['id','type','slot'], 'layout');
                    if (!in_array($node['slot'] ?? null, self::SLOTS, true) || isset($slots[$node['slot']])) {
                        self::error('slot', 'Unknown or repeated native slot.');
                    }
                    $slots[$node['slot']] = true;
                    break;
                case 'divider':
                    self::exactKeys($node, ['id','type'], 'layout');
                    break;
                case 'spacer':
                    self::exactKeys($node, ['id','type','heightDp'], 'layout');
                    if (!is_int($node['heightDp']) || $node['heightDp'] < 0 || $node['heightDp'] > 64) {
                        self::error('heightDp', 'Height must be 0–64dp.');
                    }
                    break;
                default:
                    self::error('type', 'Unknown native component.');
            }
            foreach (array_merge($localized, $subtitles) as $field) {
                if (array_key_exists($field, $node)) self::localized($node, $field);
            }
            if (in_array($type, ['vertical_list', 'section'], true)) {
                if (!is_array($node['children']) || !array_is_list($node['children'])) {
                    self::error('children', 'Children must be an array.');
                }
                foreach ($node['children'] as $child) $walk($child, $depth + 1);
            }
        };
        if (!is_array($doc['layout']) || ($doc['layout']['type'] ?? null) !== 'vertical_list') {
            self::error('layout', 'HOME must start with vertical_list.');
        }
        $walk($doc['layout'], 0);
        // Required native workflows are never removable via the remote visual builder.
        foreach (['home_exam_picker', 'home_active_mocks'] as $slot) {
            if (!isset($slots[$slot])) self::error('layout', 'Required native HOME slot missing: '.$slot);
        }
        self::canonicalJson($doc);
        return $doc;
    }
}
