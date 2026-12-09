<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class MatchingLeftItem extends Model
{
    protected $table = 'matching_left_items';

    protected $guarded = ['*'];

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'question_version_id' => 'integer',
            'position' => 'integer',
        ];
    }

    public function questionVersion(): BelongsTo
    {
        return $this->belongsTo(QuestionVersion::class, 'question_version_id', 'id');
    }

    public function matchingKey(): HasOne
    {
        return $this->hasOne(MatchingKey::class, 'left_item_id', 'id');
    }

    public function responseMatches(): HasMany
    {
        return $this->hasMany(ResponseMatch::class, 'left_item_id', 'id');
    }
}
