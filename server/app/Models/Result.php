<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Result extends Model
{
    protected $table = 'results';

    protected $guarded = ['*'];

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'examination_attempt_id' => 'integer',
        ];
    }

    public function examinationAttempt(): BelongsTo
    {
        return $this->belongsTo(ExaminationAttempt::class, 'examination_attempt_id', 'id');
    }

    public function resultVersions(): HasMany
    {
        return $this->hasMany(ResultVersion::class, 'result_id', 'id');
    }
}
