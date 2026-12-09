<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Announcement extends Model
{
    protected $table = 'announcements';

    protected $guarded = ['*'];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return [
            'created_by' => 'integer',
            'published_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by', 'id');
    }

    public function announcementRoles(): HasMany
    {
        return $this->hasMany(AnnouncementRole::class, 'announcement_id', 'id');
    }

    public function announcementUnits(): HasMany
    {
        return $this->hasMany(AnnouncementUnit::class, 'announcement_id', 'id');
    }

    public function announcementCourses(): HasMany
    {
        return $this->hasMany(AnnouncementCourse::class, 'announcement_id', 'id');
    }

    public function userNotifications(): HasMany
    {
        return $this->hasMany(UserNotification::class, 'announcement_id', 'id');
    }
}
