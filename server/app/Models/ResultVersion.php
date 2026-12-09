<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ResultVersion extends Model
{
    protected $table = 'result_versions';

    protected $guarded = ['*'];

    public $timestamps = false;

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return [
            'result_id' => 'integer',
            'version_no' => 'integer',
            'calculated_by' => 'integer',
            'calculated_at' => 'immutable_datetime',
        ];
    }

    public function result(): BelongsTo
    {
        return $this->belongsTo(Result::class, 'result_id', 'id');
    }

    public function calculatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'calculated_by', 'id');
    }

    public function resultVersionGrades(): HasMany
    {
        return $this->hasMany(ResultVersionGrade::class, 'result_version_id', 'id');
    }

    public function resultReviews(): HasMany
    {
        return $this->hasMany(ResultReview::class, 'result_version_id', 'id');
    }

    public function publication(): HasOne
    {
        return $this->hasOne(ResultPublication::class, 'result_version_id', 'id');
    }

    public function grades(): BelongsToMany
    {
        return $this->belongsToMany(GradeRevision::class, 'result_version_grades', 'result_version_id', 'grade_revision_id');
    }
}
