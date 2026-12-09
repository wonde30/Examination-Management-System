<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuestionMatchingSetting extends Model
{
    protected $table = 'question_matching_settings';

    protected $guarded = ['*'];

    public $timestamps = false;

    protected $primaryKey = 'question_version_id';

    public $incrementing = false;

    protected function casts(): array
    {
        return [
            'question_version_id' => 'integer',
            'allow_right_reuse' => 'boolean',
        ];
    }

    public function questionVersion(): BelongsTo
    {
        return $this->belongsTo(QuestionVersion::class, 'question_version_id', 'id');
    }
}
