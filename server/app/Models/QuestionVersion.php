<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class QuestionVersion extends Model
{
    use HasFactory;
    protected $table = 'question_versions';

    protected $guarded = ['*'];

    public $timestamps = false;

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $hidden = ['explanation'];

    protected function casts(): array
    {
        return [
            'question_id' => 'integer',
            'version_no' => 'integer',
            'question_type_id' => 'integer',
            'created_at' => 'immutable_datetime',
        ];
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(Question::class, 'question_id', 'id');
    }

    public function questionType(): BelongsTo
    {
        return $this->belongsTo(QuestionType::class, 'question_type_id', 'id');
    }

    public function questionOptions(): HasMany
    {
        return $this->hasMany(QuestionOption::class, 'question_version_id', 'id');
    }

    public function questionChoiceSetting(): HasOne
    {
        return $this->hasOne(QuestionChoiceSetting::class, 'question_version_id', 'id');
    }

    public function questionBooleanKey(): HasOne
    {
        return $this->hasOne(QuestionBooleanKey::class, 'question_version_id', 'id');
    }

    public function questionMatchingSetting(): HasOne
    {
        return $this->hasOne(QuestionMatchingSetting::class, 'question_version_id', 'id');
    }

    public function matchingLeftItems(): HasMany
    {
        return $this->hasMany(MatchingLeftItem::class, 'question_version_id', 'id');
    }

    public function matchingRightItems(): HasMany
    {
        return $this->hasMany(MatchingRightItem::class, 'question_version_id', 'id');
    }

    public function examinationQuestions(): HasMany
    {
        return $this->hasMany(ExaminationQuestion::class, 'question_version_id', 'id');
    }
}
