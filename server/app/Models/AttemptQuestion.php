<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class AttemptQuestion extends Model
{
    use HasFactory;
    protected $table = 'attempt_questions';

    protected $guarded = ['*'];

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'examination_attempt_id' => 'integer',
            'examination_question_id' => 'integer',
            'position' => 'integer',
        ];
    }

    public function examinationAttempt(): BelongsTo
    {
        return $this->belongsTo(ExaminationAttempt::class, 'examination_attempt_id', 'id');
    }

    public function examinationQuestion(): BelongsTo
    {
        return $this->belongsTo(ExaminationQuestion::class, 'examination_question_id', 'id');
    }

    public function response(): HasOne
    {
        return $this->hasOne(Response::class, 'attempt_question_id', 'id');
    }
}
