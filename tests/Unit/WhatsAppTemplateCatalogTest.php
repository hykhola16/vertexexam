<?php

namespace Tests\Unit;

use App\Services\WhatsAppTemplateCatalog;
use PHPUnit\Framework\TestCase;

class WhatsAppTemplateCatalogTest extends TestCase
{
    public function test_catalog_contains_only_authentication_and_utility_templates(): void
    {
        $catalog = new WhatsAppTemplateCatalog();
        $definitions = $catalog->definitions();

        $this->assertCount(6, $definitions);
        $this->assertSame(['authentication', 'utility'], $catalog->categories());
        $this->assertArrayHasKey('vertex_otp_register', $definitions);
        $this->assertArrayHasKey('vertex_admin_notice', $definitions);
        $this->assertArrayNotHasKey('vertex_marketing_offer', $definitions);
    }

    public function test_catalog_can_render_template_body_from_bindings(): void
    {
        $catalog = new WhatsAppTemplateCatalog();

        $message = $catalog->render('vertex_result_ready', [
            1 => 'Aman',
            2 => '142',
            3 => '200',
        ]);

        $this->assertSame(
            'Hi Aman, your mock test result is ready. Score: 142/200. Please open the Vertex Exam app to view details.',
            $message
        );
    }
}
