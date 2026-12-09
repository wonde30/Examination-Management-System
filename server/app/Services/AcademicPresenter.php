<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use App\Support\AcademicRegistry;
use Illuminate\Database\Eloquent\Model;

final class AcademicPresenter
{
    public function __construct(private AccessControl $access) {}

    public function present(string $resource, Model $record, User $actor, ?bool $writable = null, ?array $references = null): array
    {
        $d = AcademicRegistry::get($resource);
        $writable ??= $this->access->scope($actor, $d['permission'].'.manage', $resource, $record->newQuery())->whereKey($record->getKey())->exists();
        $data = ['id' => $record->getKey(), 'capabilities' => ['update' => $writable, 'delete' => $writable && $d['delete']]];
        $references ??= app(AcademicReferences::class)->labels($resource, collect([$record]), $actor);
        $data['references'] = [];
        foreach ($references as $field => $labels) {
            $id = $record->getAttribute($field);
            if (isset($labels[$id])) {
                $data['references'][$field] = $labels[$id];
            }
        }
        foreach ($d['fields'] as $field) {
            $value = $record->getAttribute($field);
            $data[$field] = $value instanceof \DateTimeInterface ? $value->format('Y-m-d') : $value;
        }
        if (in_array($resource, ['students', 'instructors'], true)) {
            $record->loadMissing('user');
            $data['name'] = $record->user->name;
            $data['is_active'] = $record->user->is_active;
            if ($actor->id === $record->user_id || $this->access->global($actor, 'users.view')) {
                $data['email'] = $record->user->email;
            }
        }
        if ($resource === 'instructor-assignments') {
            $record->loadMissing('instructor.user');
            $data['instructor_name'] = $record->instructor->user->name;
        }

        return $data;
    }
}
