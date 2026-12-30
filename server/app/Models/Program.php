<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Program extends Model
{
    use HasFactory;
    protected $table = 'programs';

    protected $guarded = ['*'];

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'academic_unit_id' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function academicUnit(): BelongsTo
    {
        return $this->belongsTo(AcademicUnit::class, 'academic_unit_id', 'id');
    }

    public function programCourses(): HasMany
    {
        return $this->hasMany(ProgramCourse::class, 'program_id', 'id');
    }

    public function sections(): HasMany
    {
        return $this->hasMany(Section::class, 'program_id', 'id');
    }

    public function studentProgramEnrollments(): HasMany
    {
        return $this->hasMany(StudentProgramEnrollment::class, 'program_id', 'id');
    }

    public function courses(): BelongsToMany
    {
        return $this->belongsToMany(Course::class, 'program_courses', 'program_id', 'course_id');
    }
}
