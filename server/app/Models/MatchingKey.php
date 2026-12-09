<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MatchingKey extends Model
{
    protected $table = 'matching_keys';

    protected $guarded = ['*'];

    public $timestamps = false;

    protected $primaryKey = 'left_item_id';

    public $incrementing = false;

    protected $hidden = ['right_item_id'];

    protected function casts(): array
    {
        return [
            'left_item_id' => 'integer',
            'right_item_id' => 'integer',
        ];
    }

    public function leftItem(): BelongsTo
    {
        return $this->belongsTo(MatchingLeftItem::class, 'left_item_id', 'id');
    }

    public function rightItem(): BelongsTo
    {
        return $this->belongsTo(MatchingRightItem::class, 'right_item_id', 'id');
    }
}
