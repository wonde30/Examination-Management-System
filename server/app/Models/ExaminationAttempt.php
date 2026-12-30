<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ExaminationAttempt extends Model
{
    use HasFactory;
    protected $table = 'examination_attempts';

    protected $guarded = ['*'];

    public $timestamps = false;

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return [
            'examination_eligibility_id' => 'integer',
            'examination_revision_id' => 'integer',
            'attempt_no' => 'integer',
            'started_at' => 'immutable_datetime',
            'deadline_at' => 'immutable_datetime',
            'submitted_at' => 'immutable_datetime',
        ];
    }

    public function examinationEligibility(): BelongsTo
    {
        return $this->belongsTo(ExaminationEligibility::class, 'examination_eligibility_id', 'id');
    }

    public function examinationRevision(): BelongsTo
    {
        return $this->belongsTo(ExaminationRevision::class, 'examination_revision_id', 'id');
    }

    public function attemptQuestions(): HasMany
    {
        return $this->hasMany(AttemptQuestion::class, 'examination_attempt_id', 'id');
    }

    public function result(): HasOne
    {
        return $this->hasOne(Result::class, 'examination_attempt_id', 'id');
    }
}
