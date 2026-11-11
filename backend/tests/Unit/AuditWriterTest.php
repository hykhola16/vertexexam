<?php

namespace Tests\Unit;

use App\Services\AuditWriter;
use PHPUnit\Framework\TestCase;

final class AuditWriterTest extends TestCase
{
    public function test_sensitive_nested_metadata_is_redacted(): void
    {
        $clean=AuditWriter::redact(['event'=>'saved','nested'=>['api_key'=>'secret','phone'=>'+919800000000']]);
        $this->assertSame('[REDACTED]',$clean['nested']['api_key']);
        $this->assertSame('saved',$clean['event']);
    }
}
