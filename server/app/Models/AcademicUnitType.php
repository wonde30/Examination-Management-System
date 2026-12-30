<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AcademicUnitType extends Model
{
    use HasFactory;
    protected $table = 'academic_unit_types';

    protected $guarded = ['*'];

    public $timestamps = false;

    public function academicUnits(): HasMany
    {
        return $this->hasMany(AcademicUnit::class, 'academic_unit_type_id', 'id');
    }
}
