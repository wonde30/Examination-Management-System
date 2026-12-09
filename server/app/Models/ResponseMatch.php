<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ResponseMatch extends Model
{
    protected $table = 'response_matches';

    protected $guarded = ['*'];

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'response_id' => 'integer',
            'left_item_id' => 'integer',
            'right_item_id' => 'integer',
        ];
    }

    public function response(): BelongsTo
    {
        return $this->belongsTo(Response::class, 'response_id', 'id');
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
