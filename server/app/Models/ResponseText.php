<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ResponseText extends Model
{
    protected $table = 'response_texts';

    protected $guarded = ['*'];

    public $timestamps = false;

    protected $primaryKey = 'response_id';

    public $incrementing = false;

    protected function casts(): array
    {
        return [
            'response_id' => 'integer',
        ];
    }

    public function response(): BelongsTo
    {
        return $this->belongsTo(Response::class, 'response_id', 'id');
    }
}
