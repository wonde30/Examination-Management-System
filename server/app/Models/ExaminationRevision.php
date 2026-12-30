<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ExaminationRevision extends Model
{
    use HasFactory;
    protected $table = 'examination_revisions';

    protected $guarded = ['*'];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return [
            'examination_id' => 'integer',
            'revision_no' => 'integer',
            'examination_type_id' => 'integer',
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'duration_seconds' => 'integer',
            'attempt_limit' => 'integer',
            'weight_percent' => 'decimal:4',
            'grading_scale_id' => 'integer',
            'rounding_places' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function examination(): BelongsTo
    {
        return $this->belongsTo(Examination::class, 'examination_id', 'id');
    }

    public function examinationType(): BelongsTo
    {
        return $this->belongsTo(ExaminationType::class, 'examination_type_id', 'id');
    }

    public function gradingScale(): BelongsTo
    {
        return $this->belongsTo(GradingScale::class, 'grading_scale_id', 'id');
    }

    public function examinationQuestions(): HasMany
    {
        return $this->hasMany(ExaminationQuestion::class, 'examination_revision_id', 'id');
    }

    public function examinationReviews(): HasMany
    {
        return $this->hasMany(ExaminationReview::class, 'examination_revision_id', 'id');
    }

    public function examinationAttempts(): HasMany
    {
        return $this->hasMany(ExaminationAttempt::class, 'examination_revision_id', 'id');
    }
}
