<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GradeRevision extends Model
{
    protected $table = 'grade_revisions';

    protected $guarded = ['*'];

    public $timestamps = false;

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return [
            'response_id' => 'integer',
            'revision_no' => 'integer',
            'score' => 'decimal:4',
            'graded_by' => 'integer',
            'graded_at' => 'immutable_datetime',
        ];
    }

    public function response(): BelongsTo
    {
        return $this->belongsTo(Response::class, 'response_id', 'id');
    }

    public function gradedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'graded_by', 'id');
    }

    public function resultVersionGrades(): HasMany
    {
        return $this->hasMany(ResultVersionGrade::class, 'grade_revision_id', 'id');
    }
}
