<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Response extends Model
{
    protected $table = 'responses';

    protected $guarded = ['*'];

    public $timestamps = false;

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return [
            'attempt_question_id' => 'integer',
            'save_revision' => 'integer',
            'saved_at' => 'immutable_datetime',
        ];
    }

    public function attemptQuestion(): BelongsTo
    {
        return $this->belongsTo(AttemptQuestion::class, 'attempt_question_id', 'id');
    }

    public function responseText(): HasOne
    {
        return $this->hasOne(ResponseText::class, 'response_id', 'id');
    }

    public function responseBoolean(): HasOne
    {
        return $this->hasOne(ResponseBoolean::class, 'response_id', 'id');
    }

    public function responseChoices(): HasMany
    {
        return $this->hasMany(ResponseChoice::class, 'response_id', 'id');
    }

    public function responseMatches(): HasMany
    {
        return $this->hasMany(ResponseMatch::class, 'response_id', 'id');
    }

    public function gradeRevisions(): HasMany
    {
        return $this->hasMany(GradeRevision::class, 'response_id', 'id');
    }
}
