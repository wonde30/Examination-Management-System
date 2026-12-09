<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use App\Support\AcademicRegistry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;

final class AcademicAction
{
    public function __construct(private ControlPlane $control, private AccessControl $access, private AcademicIntegrity $integrity, private AuditService $audit) {}

    public function save(string $resource, User $actor, array $data, ?int $id = null): Model
    {
        $d = AcademicRegistry::get($resource);
        $permission = $d['permission'].'.manage';
        try {
            return $this->control->run($actor, $permission, function (User $fresh) use ($resource, $d, $permission, $data, $id): Model {
                $record = $id === null ? AcademicRegistry::model($resource)
                    : $this->access->scope($fresh, $permission, $resource, AcademicRegistry::model($resource)->newQuery())->lockForUpdate()->findOrFail($id);
                $before = $record->exists ? $record->getAttributes() : [];
                $this->integrity->validate($resource, $data, $record->exists ? $record : null, $fresh, $permission);
                foreach (array_intersect_key($data, array_flip($d['fields'])) as $field => $value) {
                    $record->setAttribute($field, $value);
                }
                $record->save();
                $record->refresh();
                $this->audit->record($resource.'.'.($id === null ? 'created' : 'updated'), $record, $fresh, $before, $record->getAttributes());

                return $record;
            });
        } catch (QueryException $e) {
            if (in_array((int) ($e->errorInfo[1] ?? 0), [1062, 1451, 1452, 3819], true)) {
                abort(409);
            }
            throw $e;
        }
    }

    public function delete(string $resource, User $actor, int $id): void
    {
        $d = AcademicRegistry::get($resource);
        abort_unless($d['delete'], 405);
        try {
            $this->control->run($actor, $d['permission'].'.manage', function (User $fresh) use ($resource, $d, $id): void {
                $record = $this->access->scope($fresh, $d['permission'].'.manage', $resource, AcademicRegistry::model($resource)->newQuery())->lockForUpdate()->findOrFail($id);
                $this->integrity->deleting($resource, $record);
                $this->audit->record($resource.'.deleted', $record, $fresh, $record->getAttributes());
                $record->delete();
            });
        } catch (QueryException $e) {
            if (in_array((int) ($e->errorInfo[1] ?? 0), [1451, 1452], true)) {
                abort(409);
            }
            throw $e;
        }
    }
}
