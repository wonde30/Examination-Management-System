<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class QuestionCategory extends Model
{
    use HasFactory;
    protected $table = 'question_categories';

    protected $guarded = ['*'];

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'course_id' => 'integer',
            'parent_id' => 'integer',
        ];
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class, 'course_id', 'id');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(QuestionCategory::class, 'parent_id', 'id');
    }

    public function questionCategories(): HasMany
    {
        return $this->hasMany(QuestionCategory::class, 'parent_id', 'id');
    }

    public function questions(): HasMany
    {
        return $this->hasMany(Question::class, 'question_category_id', 'id');
    }
}
