<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        $masterTopicId = DB::table('taxonomy_master_topics')
            ->join('taxonomy_subjects', 'taxonomy_subjects.id', '=', 'taxonomy_master_topics.taxonomy_subject_id')
            ->where('taxonomy_subjects.slug', 'haryana-gk')
            ->where('taxonomy_master_topics.name', 'हरियाणा स्टेटिक जी.के.')
            ->value('taxonomy_master_topics.id');

        if (! $masterTopicId) {
            return;
        }

        $ucSortOrder = DB::table('taxonomy_category_topics')
            ->where('taxonomy_master_topic_id', $masterTopicId)
            ->where('is_uc', true)
            ->value('sort_order');

        $newSortOrder = $ucSortOrder ? max(1, $ucSortOrder - 1) : ((int) DB::table('taxonomy_category_topics')
            ->where('taxonomy_master_topic_id', $masterTopicId)
            ->max('sort_order')) + 1;

        DB::transaction(function () use ($now, $masterTopicId, $ucSortOrder, $newSortOrder) {
            if ($ucSortOrder) {
                DB::table('taxonomy_category_topics')
                    ->where('taxonomy_master_topic_id', $masterTopicId)
                    ->where('sort_order', '>=', $newSortOrder)
                    ->update([
                        'sort_order' => DB::raw('sort_order + 1'),
                        'updated_at' => $now,
                    ]);
            }

            DB::table('taxonomy_category_topics')->updateOrInsert(
                ['slug' => 'gk-haryana-static-awards-honours'],
                [
                    'taxonomy_master_topic_id' => $masterTopicId,
                    'name' => 'हरियाणा पुरस्कार एवं सम्मान (खेल को छोड़कर)',
                    'description' => 'हरियाणा में दिए जाने वाले गैर-खेल पुरस्कार, सम्मान और राज्य-स्तरीय अलंकरणों से संबंधित प्रश्न।',
                    'pattern_description' => "Core Pattern: The question asks about a non-sports award given by or in Haryana, its field, the recipient, or the year.\nCommon Variations:\n– Match award to field (e.g., non-sports awards like Haryana Gaurav Award, social service awards, etc.)\n– Identify the first recipient, or the year an award was instituted.\nExclusions:\n– Sports-related awards (Rani Lakshmi Bai Award, Bhim Award, etc.) -> gk-haryana-static-sports\n– Literature awards that are already covered under gk-haryana-static-literature; this category is for awards not covered under other Haryana static topics. Acts as a catch-all for Haryana-specific honours.",
                    'sort_order' => $newSortOrder,
                    'is_uc' => false,
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]
            );
        });
    }

    public function down(): void
    {
        $now = now();

        $category = DB::table('taxonomy_category_topics')
            ->select('id', 'taxonomy_master_topic_id', 'sort_order')
            ->where('slug', 'gk-haryana-static-awards-honours')
            ->first();

        if (! $category) {
            return;
        }

        DB::transaction(function () use ($category, $now) {
            DB::table('taxonomy_category_topics')
                ->where('id', $category->id)
                ->delete();

            DB::table('taxonomy_category_topics')
                ->where('taxonomy_master_topic_id', $category->taxonomy_master_topic_id)
                ->where('sort_order', '>', $category->sort_order)
                ->update([
                    'sort_order' => DB::raw('sort_order - 1'),
                    'updated_at' => $now,
                ]);
        });
    }
};
