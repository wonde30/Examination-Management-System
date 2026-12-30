<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ExaminationEligibility extends Model
{
    use HasFactory;
    protected $table = 'examination_eligibilities';

    protected $guarded = ['*'];

    public $timestamps = false;

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return [
            'examination_id' => 'integer',
            'course_enrollment_id' => 'integer',
            'decided_by' => 'integer',
            'decided_at' => 'immutable_datetime',
        ];
    }

    public function examination(): BelongsTo
    {
        return $this->belongsTo(Examination::class, 'examination_id', 'id');
    }

    public function courseEnrollment(): BelongsTo
    {
        return $this->belongsTo(CourseEnrollment::class, 'course_enrollment_id', 'id');
    }

    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by', 'id');
    }

    public function examinationAttempts(): HasMany
    {
        return $this->hasMany(ExaminationAttempt::class, 'examination_eligibility_id', 'id');
    }
}
