<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserUnitScope extends Model
{
    protected $table = 'user_unit_scopes';

    protected $guarded = ['*'];

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'role_user_id' => 'integer',
            'academic_unit_id' => 'integer',
        ];
    }

    public function roleUser(): BelongsTo
    {
        return $this->belongsTo(RoleAssignment::class, 'role_user_id', 'id');
    }

    public function academicUnit(): BelongsTo
    {
        return $this->belongsTo(AcademicUnit::class, 'academic_unit_id', 'id');
    }
}
