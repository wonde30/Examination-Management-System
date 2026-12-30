<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class QuestionType extends Model
{
    use HasFactory;
    protected $table = 'question_types';

    protected $guarded = ['*'];

    public $timestamps = false;

    public function questionVersions(): HasMany
    {
        return $this->hasMany(QuestionVersion::class, 'question_type_id', 'id');
    }
}
