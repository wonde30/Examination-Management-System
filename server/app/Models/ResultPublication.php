<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ResultPublication extends Model
{
    protected $table = 'result_publications';

    protected $guarded = ['*'];

    public $timestamps = false;

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return [
            'result_version_id' => 'integer',
            'published_by' => 'integer',
            'published_at' => 'immutable_datetime',
            'revoked_by' => 'integer',
            'revoked_at' => 'immutable_datetime',
        ];
    }

    public function resultVersion(): BelongsTo
    {
        return $this->belongsTo(ResultVersion::class, 'result_version_id', 'id');
    }

    public function publishedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by', 'id');
    }

    public function revokedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revoked_by', 'id');
    }
}
