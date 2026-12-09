<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SectionMembership extends Model
{
    protected $table = 'section_memberships';

    protected $guarded = ['*'];

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'student_program_enrollment_id' => 'integer',
            'section_id' => 'integer',
            'semester_id' => 'integer',
        ];
    }

    public function studentProgramEnrollment(): BelongsTo
    {
        return $this->belongsTo(StudentProgramEnrollment::class, 'student_program_enrollment_id', 'id');
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class, 'section_id', 'id');
    }

    public function semester(): BelongsTo
    {
        return $this->belongsTo(Semester::class, 'semester_id', 'id');
    }
}
