<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CourseOffering extends Model
{
    use HasFactory;
    protected $table = 'course_offerings';

    protected $guarded = ['*'];

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'course_id' => 'integer',
            'section_id' => 'integer',
            'semester_id' => 'integer',
        ];
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class, 'course_id', 'id');
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class, 'section_id', 'id');
    }

    public function semester(): BelongsTo
    {
        return $this->belongsTo(Semester::class, 'semester_id', 'id');
    }

    public function courseEnrollments(): HasMany
    {
        return $this->hasMany(CourseEnrollment::class, 'course_offering_id', 'id');
    }

    public function instructorAssignments(): HasMany
    {
        return $this->hasMany(InstructorAssignment::class, 'course_offering_id', 'id');
    }

    public function examinations(): HasMany
    {
        return $this->hasMany(Examination::class, 'course_offering_id', 'id');
    }

    public function announcementCourses(): HasMany
    {
        return $this->hasMany(AnnouncementCourse::class, 'course_offering_id', 'id');
    }
}
