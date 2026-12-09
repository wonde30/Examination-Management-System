<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory;
    use Notifiable;

    protected $table = 'users';

    protected $guarded = ['*'];

    protected $attributes = ['auth_version' => 1];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $hidden = ['password', 'remember_token', 'auth_version'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'immutable_datetime',
            'is_active' => 'boolean',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
            'password' => 'hashed',
            'auth_version' => 'integer',
        ];
    }

    public function roleAssignments(): HasMany
    {
        return $this->hasMany(RoleAssignment::class, 'user_id', 'id');
    }

    public function studentProfile(): HasOne
    {
        return $this->hasOne(StudentProfile::class, 'user_id', 'id');
    }

    public function instructorProfile(): HasOne
    {
        return $this->hasOne(InstructorProfile::class, 'user_id', 'id');
    }

    public function questions(): HasMany
    {
        return $this->hasMany(Question::class, 'author_id', 'id');
    }

    public function examinations(): HasMany
    {
        return $this->hasMany(Examination::class, 'created_by', 'id');
    }

    public function examinationReviews(): HasMany
    {
        return $this->hasMany(ExaminationReview::class, 'reviewer_id', 'id');
    }

    public function examinationEligibilities(): HasMany
    {
        return $this->hasMany(ExaminationEligibility::class, 'decided_by', 'id');
    }

    public function gradeRevisions(): HasMany
    {
        return $this->hasMany(GradeRevision::class, 'graded_by', 'id');
    }

    public function resultVersions(): HasMany
    {
        return $this->hasMany(ResultVersion::class, 'calculated_by', 'id');
    }

    public function resultReviews(): HasMany
    {
        return $this->hasMany(ResultReview::class, 'reviewer_id', 'id');
    }

    public function resultPublicationsByPublishedBy(): HasMany
    {
        return $this->hasMany(ResultPublication::class, 'published_by', 'id');
    }

    public function resultPublicationsByRevokedBy(): HasMany
    {
        return $this->hasMany(ResultPublication::class, 'revoked_by', 'id');
    }

    public function announcements(): HasMany
    {
        return $this->hasMany(Announcement::class, 'created_by', 'id');
    }

    public function userNotifications(): HasMany
    {
        return $this->hasMany(UserNotification::class, 'user_id', 'id');
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class, 'actor_id', 'id');
    }

    public function systemSettings(): HasMany
    {
        return $this->hasMany(SystemSetting::class, 'updated_by', 'id');
    }

    public function backupRuns(): HasMany
    {
        return $this->hasMany(BackupRun::class, 'requested_by', 'id');
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'role_user', 'user_id', 'role_id')->withPivot(['id', 'scope_mode'])->withTimestamps();
    }
}
