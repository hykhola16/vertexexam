<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        $featureMap = [
            'premium-30-day-pack' => [
                '30 days premium access',
                '60 AI coins included',
            ],
            'premium-90-day-pack' => [
                '90 days premium access',
                '200 AI coins included',
            ],
            'premium-1-year-pack' => [
                '365 days premium access',
                '999 AI coins included',
            ],
        ];

        foreach ($featureMap as $slug => $features) {
            DB::table('pricing_plans')
                ->where('slug', $slug)
                ->update([
                    'features' => json_encode($features),
                    'updated_at' => $now,
                ]);
        }
    }

    public function down(): void
    {
        $now = now();

        foreach (['premium-30-day-pack', 'premium-90-day-pack', 'premium-1-year-pack'] as $slug) {
            DB::table('pricing_plans')
                ->where('slug', $slug)
                ->update([
                    'features' => json_encode([
                        'Premium access included',
                        'AI Mentor + Mock Analysis',
                    ]),
                    'updated_at' => $now,
                ]);
        }
    }
};
