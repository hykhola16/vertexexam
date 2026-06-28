<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Laravel\Scout\Searchable;

class TaxonomyQuestion extends Model
{
    use HasFactory;
    use Searchable;
    use SoftDeletes;

    protected $fillable = [
        'taxonomy_category_topic_id',
        'question_uid',
        'question_text',
        'language',
        'difficulty',
        'source_name',
        'is_pyq',
        'pyq_year',
        'payload',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_pyq' => 'boolean',
            'pyq_year' => 'integer',
            'payload' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function categoryTopic(): BelongsTo
    {
        return $this->belongsTo(TaxonomyCategoryTopic::class, 'taxonomy_category_topic_id');
    }

    public function searchableAs(): string
    {
        return 'taxonomy_questions_index';
    }

    public function shouldBeSearchable(): bool
    {
        return ! $this->trashed() && (bool) $this->is_active;
    }

    public function toSearchableArray(): array
    {
        $this->loadMissing(['categoryTopic.masterTopic.subject.exam']);
        $payload = (array) ($this->payload ?? []);
        $categoryTopic = $this->categoryTopic;
        $masterTopic = $categoryTopic?->masterTopic;
        $subject = $masterTopic?->subject;
        $exam = $subject?->exam;
        $options = collect($payload['options'] ?? [])->map(function ($option) {
            if (is_array($option)) {
                return $option['text'] ?? $option['option_text'] ?? null;
            }

            return $option;
        })->filter()->values()->all();
        $answer = $payload['answer'] ?? ($payload['correct_answer'] ?? null);
        $questionHi = $payload['question_hi'] ?? ($payload['question_hindi'] ?? null);
        $status = (string) ($this->getAttribute('status') ?? ((bool) $this->is_active ? 'active' : 'inactive'));

        return [
            'id' => (string) $this->getKey(),
            'taxonomy_category_topic_id' => $this->taxonomy_category_topic_id,
            'category_id' => $this->taxonomy_category_topic_id,
            'category' => $categoryTopic?->name,
            'category_slug' => $categoryTopic?->slug,
            'master_topic' => $masterTopic?->name,
            'topic_id' => $masterTopic?->id,
            'topic' => $masterTopic?->name,
            'topic_slug' => $masterTopic?->slug,
            'subject_id' => $subject?->id,
            'subject' => $subject?->name,
            'subject_slug' => $subject?->slug,
            'exam_id' => $exam?->id,
            'exam' => $exam?->name,
            'question_uid' => $this->question_uid,
            'question' => (string) $this->question_text,
            'question_text' => (string) $this->question_text,
            'question_hi' => $questionHi,
            'language' => $this->language,
            'difficulty' => $this->difficulty,
            'source_name' => $this->source_name,
            'is_pyq' => (bool) $this->is_pyq,
            'pyq_year' => $this->pyq_year,
            'payload' => $payload,
            'explanation' => (string) ($payload['explanation'] ?? ''),
            'answer' => $answer,
            'options' => $options,
            'is_active' => (bool) $this->is_active,
            'status' => $status,
            'created_at' => optional($this->created_at)->toIso8601String(),
            'updated_at' => optional($this->updated_at)->toIso8601String(),
        ];
    }
}
