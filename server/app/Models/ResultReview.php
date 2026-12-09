<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ResultReview extends Model
{
    protected $table = 'result_reviews';

    protected $guarded = ['*'];

    public $timestamps = false;

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return [
            'result_version_id' => 'integer',
            'reviewer_id' => 'integer',
            'reviewed_at' => 'immutable_datetime',
        ];
    }

    public function resultVersion(): BelongsTo
    {
        return $this->belongsTo(ResultVersion::class, 'result_version_id', 'id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id', 'id');
    }
}
