<?php

namespace App\Models;

use Illuminate\Support\Arr;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Laravel\Scout\Searchable;

class Question extends Model
{
    use HasFactory;
    use Searchable;

    protected $fillable = [
        'exam_id',
        'subject_id',
        'topic_id',
        'question_type',
        'difficulty',
        'language',
        'is_pyq',
        'pyq_year',
        'source_name',
        'question_text',
        'explanation',
        'ai_explanation_cache',
        'metadata',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_pyq' => 'boolean',
            'is_active' => 'boolean',
            'ai_explanation_cache' => 'array',
            'metadata' => 'array',
        ];
    }

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function topic(): BelongsTo
    {
        return $this->belongsTo(Topic::class);
    }

    public function options(): HasMany
    {
        return $this->hasMany(QuestionOption::class);
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(QuestionTag::class, 'question_question_tag');
    }

    public function searchableAs(): string
    {
        return 'questions_index';
    }

    public function shouldBeSearchable(): bool
    {
        return (bool) $this->is_active;
    }

    public function toSearchableArray(): array
    {
        $this->loadMissing(['exam:id,name', 'subject:id,name,slug', 'topic:id,name,slug,parent_id', 'topic.parent:id,name,slug', 'options:id,question_id,option_text,is_correct', 'tags:id,name']);
        $metadata = (array) ($this->metadata ?? []);
        $categoryId = Arr::get($metadata, 'category_id', $this->topic?->parent_id);
        $categoryName = Arr::get($metadata, 'category_name', $this->topic?->parent?->name);
        $categorySlug = Arr::get($metadata, 'category_slug', $this->topic?->parent?->slug);
        $answer = $this->options->where('is_correct', true)->pluck('option_text')->filter()->values()->implode(' | ');
        $questionHi = Arr::get($metadata, 'question_hi', Arr::get($metadata, 'question_hindi'));
        $status = (string) ($this->getAttribute('status') ?? ((bool) $this->is_active ? 'active' : 'inactive'));

        return [
            'id' => (string) $this->getKey(),
            'exam_id' => $this->exam_id,
            'exam' => $this->exam?->name,
            'subject_id' => $this->subject_id,
            'subject' => $this->subject?->name,
            'subject_slug' => $this->subject?->slug,
            'category_id' => $categoryId ? (int) $categoryId : null,
            'category' => $categoryName,
            'category_slug' => $categorySlug,
            'topic_id' => $this->topic_id,
            'topic' => $this->topic?->name,
            'topic_slug' => $this->topic?->slug,
            'question_type' => $this->question_type,
            'difficulty' => $this->difficulty,
            'language' => $this->language,
            'is_pyq' => (bool) $this->is_pyq,
            'pyq_year' => $this->pyq_year,
            'source_name' => $this->source_name,
            'question' => (string) $this->question_text,
            'question_text' => (string) $this->question_text,
            'question_hi' => $questionHi,
            'explanation' => (string) ($this->explanation ?? ''),
            'options' => $this->options->pluck('option_text')->filter()->values()->all(),
            'answer' => $answer,
            'correct_options' => $this->options->where('is_correct', true)->pluck('option_text')->filter()->values()->all(),
            'tags' => $this->tags->pluck('name')->filter()->values()->all(),
            'is_active' => (bool) $this->is_active,
            'status' => $status,
            'created_at' => optional($this->created_at)->toIso8601String(),
            'updated_at' => optional($this->updated_at)->toIso8601String(),
        ];
    }
}
