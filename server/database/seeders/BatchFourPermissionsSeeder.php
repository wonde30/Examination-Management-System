<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

final class BatchFourPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            foreach (config('batch4_access.permissions') as $code => $description) {
                DB::table('permissions')->updateOrInsert(['code' => $code], ['description' => $description]);
            }
            // Re-running deployment must not silently restore permissions an administrator revoked.
            if (DB::table('system_settings')->where('key', 'rbac.batch4_initialized')->exists()) {
                return;
            }
            foreach (config('batch4_access.initial_grants') as $roleCode => $codes) {
                $roleId = DB::table('roles')->where('code', $roleCode)->value('id');
                if (! $roleId) {
                    throw new \RuntimeException('Run ExaminationReferenceSeeder before BatchFourPermissionsSeeder.');
                }
                foreach ($codes as $code) {
                    DB::table('permission_role')->insertOrIgnore([
                        'role_id' => $roleId,
                        'permission_id' => DB::table('permissions')->where('code', $code)->value('id'),
                    ]);
                }
            }
            DB::table('system_settings')->insert([
                'key' => 'rbac.batch4_initialized',
                'value' => json_encode(['batch' => 4], JSON_THROW_ON_ERROR),
                'updated_at' => now('UTC'),
            ]);
            DB::table('audit_logs')->insert([
                'action' => 'access.initial_defaults_installed',
                'subject_table' => 'roles',
                'subject_key' => 'batch4',
                'metadata' => json_encode(['source' => 'deployment_seeder'], JSON_THROW_ON_ERROR),
                'created_at' => now('UTC'),
            ]);
        });
    }
}
