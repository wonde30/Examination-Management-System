<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuestionChoiceKey extends Model
{
    protected $table = 'question_choice_keys';

    protected $guarded = ['*'];

    public $timestamps = false;

    protected $primaryKey = 'question_option_id';

    public $incrementing = false;

    protected $hidden = ['question_option_id'];

    protected function casts(): array
    {
        return [
            'question_option_id' => 'integer',
        ];
    }

    public function questionOption(): BelongsTo
    {
        return $this->belongsTo(QuestionOption::class, 'question_option_id', 'id');
    }
}
