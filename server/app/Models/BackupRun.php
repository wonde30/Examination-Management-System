<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BackupRun extends Model
{
    protected $table = 'backup_runs';

    protected $guarded = ['*'];

    public $timestamps = false;

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return [
            'source_backup_id' => 'integer',
            'requested_by' => 'integer',
            'started_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
        ];
    }

    public function sourceBackup(): BelongsTo
    {
        return $this->belongsTo(BackupRun::class, 'source_backup_id', 'id');
    }

    public function backupRuns(): HasMany
    {
        return $this->hasMany(BackupRun::class, 'source_backup_id', 'id');
    }

    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by', 'id');
    }
}
