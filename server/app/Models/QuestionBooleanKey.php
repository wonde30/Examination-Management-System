<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuestionBooleanKey extends Model
{
    protected $table = 'question_boolean_keys';

    protected $guarded = ['*'];

    public $timestamps = false;

    protected $primaryKey = 'question_version_id';

    public $incrementing = false;

    protected $hidden = ['correct_answer'];

    protected function casts(): array
    {
        return [
            'question_version_id' => 'integer',
            'correct_answer' => 'boolean',
        ];
    }

    public function questionVersion(): BelongsTo
    {
        return $this->belongsTo(QuestionVersion::class, 'question_version_id', 'id');
    }
}
