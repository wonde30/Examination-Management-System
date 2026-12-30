<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Examination extends Model
{
    use HasFactory;
    protected $table = 'examinations';

    protected $guarded = ['*'];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return [
            'course_offering_id' => 'integer',
            'created_by' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function courseOffering(): BelongsTo
    {
        return $this->belongsTo(CourseOffering::class, 'course_offering_id', 'id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by', 'id');
    }

    public function examinationRevisions(): HasMany
    {
        return $this->hasMany(ExaminationRevision::class, 'examination_id', 'id');
    }

    public function examinationEligibilities(): HasMany
    {
        return $this->hasMany(ExaminationEligibility::class, 'examination_id', 'id');
    }

    public function userNotifications(): HasMany
    {
        return $this->hasMany(UserNotification::class, 'examination_id', 'id');
    }
}
