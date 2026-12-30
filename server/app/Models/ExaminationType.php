<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ExaminationType extends Model
{
    use HasFactory;
    protected $table = 'examination_types';

    protected $guarded = ['*'];

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function examinationRevisions(): HasMany
    {
        return $this->hasMany(ExaminationRevision::class, 'examination_type_id', 'id');
    }
}
