<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ExaminationQuestion extends Model
{
    use HasFactory;
    protected $table = 'examination_questions';

    protected $guarded = ['*'];

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'examination_revision_id' => 'integer',
            'question_version_id' => 'integer',
            'position' => 'integer',
            'max_mark' => 'decimal:4',
        ];
    }

    public function examinationRevision(): BelongsTo
    {
        return $this->belongsTo(ExaminationRevision::class, 'examination_revision_id', 'id');
    }

    public function questionVersion(): BelongsTo
    {
        return $this->belongsTo(QuestionVersion::class, 'question_version_id', 'id');
    }

    public function attemptQuestions(): HasMany
    {
        return $this->hasMany(AttemptQuestion::class, 'examination_question_id', 'id');
    }
}
