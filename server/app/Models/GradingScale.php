<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GradingScale extends Model
{
    use HasFactory;
    protected $table = 'grading_scales';

    protected $guarded = ['*'];

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'version_no' => 'integer',
        ];
    }

    public function gradingBands(): HasMany
    {
        return $this->hasMany(GradingBand::class, 'grading_scale_id', 'id');
    }

    public function examinationRevisions(): HasMany
    {
        return $this->hasMany(ExaminationRevision::class, 'grading_scale_id', 'id');
    }
}
