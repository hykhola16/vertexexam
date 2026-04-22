<?php

namespace App\Support;

use App\Models\MockTest;

class MockTypeResolver
{
    public static function resolveFromMockTest(MockTest $mockTest): ?string
    {
        $category = strtolower(trim((string) $mockTest->category));
        $generatedType = strtolower(trim((string) data_get($mockTest->meta, 'generated_type', '')));

        if ($category === 'full') {
            return 'full';
        }

        if ($generatedType === 'pyq') {
            return 'full';
        }

        if ($category === 'sectional') {
            if (in_array($generatedType, ['subject', 'topic'], true)) {
                return $generatedType;
            }

            if (data_get($mockTest->meta, 'topic_id')) {
                return 'topic';
            }

            if (data_get($mockTest->meta, 'subject_id')) {
                return 'subject';
            }
        }

        return null;
    }
}
