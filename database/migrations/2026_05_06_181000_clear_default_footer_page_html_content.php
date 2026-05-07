<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('footer_pages')
            ->whereIn('key', [
                'terms_and_conditions',
                'privacy_policy',
                'contact_us',
                'refund_and_cancellation',
            ])
            ->update([
                'html_content' => '',
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        // Intentionally left blank because this migration clears starter content only.
    }
};
