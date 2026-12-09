<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ResultVersionGrade extends Model
{
    protected $table = 'result_version_grades';

    protected $guarded = ['*'];

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'result_version_id' => 'integer',
            'grade_revision_id' => 'integer',
        ];
    }

    public function resultVersion(): BelongsTo
    {
        return $this->belongsTo(ResultVersion::class, 'result_version_id', 'id');
    }

    public function gradeRevision(): BelongsTo
    {
        return $this->belongsTo(GradeRevision::class, 'grade_revision_id', 'id');
    }
}
