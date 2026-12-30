<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class QuestionOption extends Model
{
    use HasFactory;
    protected $table = 'question_options';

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

    public function questionChoiceKey(): HasOne
    {
        return $this->hasOne(QuestionChoiceKey::class, 'question_option_id', 'id');
    }

    public function responseChoices(): HasMany
    {
        return $this->hasMany(ResponseChoice::class, 'question_option_id', 'id');
    }
}
