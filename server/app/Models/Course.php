<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Course extends Model
{
    use HasFactory;
    protected $table = 'courses';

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
        return $this->hasMany(ProgramCourse::class, 'course_id', 'id');
    }

    public function courseOfferings(): HasMany
    {
        return $this->hasMany(CourseOffering::class, 'course_id', 'id');
    }

    public function questionCategories(): HasMany
    {
        return $this->hasMany(QuestionCategory::class, 'course_id', 'id');
    }

    public function programs(): BelongsToMany
    {
        return $this->belongsToMany(Program::class, 'program_courses', 'course_id', 'program_id');
    }
}
