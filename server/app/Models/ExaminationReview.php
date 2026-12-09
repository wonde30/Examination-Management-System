<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExaminationReview extends Model
{
    protected $table = 'examination_reviews';

    protected $guarded = ['*'];

    public $timestamps = false;

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return [
            'examination_revision_id' => 'integer',
            'reviewer_id' => 'integer',
            'reviewed_at' => 'immutable_datetime',
        ];
    }

    public function examinationRevision(): BelongsTo
    {
        return $this->belongsTo(ExaminationRevision::class, 'examination_revision_id', 'id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id', 'id');
    }
}
