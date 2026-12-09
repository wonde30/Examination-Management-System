<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class AuditService
{
    public function record(string $action, Model $target, ?User $actor, array $before = [], array $after = [], array $metadata = []): void
    {
        $encode = fn (array $data): ?string => $data === [] ? null : json_encode($this->sanitize($data), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $logId = DB::table('audit_logs')->insertGetId([
            'actor_id' => $actor?->getKey(),
            'action' => $action,
            'subject_table' => $target->getTable(),
            'subject_key' => (string) $target->getKey(),
            'request_id' => request()->attributes->get('request_id') ?? (string) Str::uuid(),
            'before_data' => $encode($before),
            'after_data' => $encode($after),
            'metadata' => $encode($metadata),
            'created_at' => now('UTC'),
        ]);
        foreach (app(AuditScopeResolver::class)->units($target) as $unitId) {
            DB::table('audit_log_units')->insert(['audit_log_id' => $logId, 'academic_unit_id' => $unitId]);
        }
    }

    private function sanitize(array $data): array
    {
        foreach ($data as $key => $value) {
            if (is_string($key) && preg_match('/password|token|secret|auth_version|payload|correct_answer|explanation|^answer$/i', $key)) {
                $data[$key] = '[REDACTED]';
            } elseif (is_array($value)) {
                $data[$key] = $this->sanitize($value);
            } elseif (is_string($value)) {
                $data[$key] = mb_substr($value, 0, 1000);
            } elseif (! is_scalar($value) && $value !== null) {
                $data[$key] = '[UNSUPPORTED]';
            }
        }

        return $data;
    }
}
