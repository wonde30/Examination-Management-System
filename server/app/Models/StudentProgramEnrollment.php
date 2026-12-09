<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StudentProgramEnrollment extends Model
{
    protected $table = 'student_program_enrollments';

    protected $guarded = ['*'];

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'student_id' => 'integer',
            'program_id' => 'integer',
            'entry_year' => 'integer',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(StudentProfile::class, 'student_id', 'user_id');
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class, 'program_id', 'id');
    }

    public function sectionMemberships(): HasMany
    {
        return $this->hasMany(SectionMembership::class, 'student_program_enrollment_id', 'id');
    }
}
