<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AcademicUnit extends Model
{
    use HasFactory;
    protected $table = 'academic_units';

    protected $guarded = ['*'];

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'parent_id' => 'integer',
            'academic_unit_type_id' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(AcademicUnit::class, 'parent_id', 'id');
    }

    public function academicUnits(): HasMany
    {
        return $this->hasMany(AcademicUnit::class, 'parent_id', 'id');
    }

    public function academicUnitType(): BelongsTo
    {
        return $this->belongsTo(AcademicUnitType::class, 'academic_unit_type_id', 'id');
    }

    public function userUnitScopes(): HasMany
    {
        return $this->hasMany(UserUnitScope::class, 'academic_unit_id', 'id');
    }

    public function programs(): HasMany
    {
        return $this->hasMany(Program::class, 'academic_unit_id', 'id');
    }

    public function courses(): HasMany
    {
        return $this->hasMany(Course::class, 'academic_unit_id', 'id');
    }

    public function announcementUnits(): HasMany
    {
        return $this->hasMany(AnnouncementUnit::class, 'academic_unit_id', 'id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(AcademicUnit::class, 'parent_id');
    }
}
