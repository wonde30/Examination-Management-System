<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Role;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

final class CreateAdministrator extends Command
{
    protected $signature = 'exam:create-admin {--name= : Full name} {--email= : Account email}';

    protected $description = 'Interactively create an administrator without a seeded or command-line password';

    public function handle(): int
    {
        if (! $this->input->isInteractive()) {
            $this->error('Interactive password entry is required. No password option or default password exists.');

            return self::FAILURE;
        }

        $name = trim((string) ($this->option('name') ?: $this->ask('Full name')));
        $email = Str::lower(trim((string) ($this->option('email') ?: $this->ask('Email'))));
        $password = (string) $this->secret('Password (12+ characters, mixed case, number and symbol)');
        $confirmation = (string) $this->secret('Confirm password');
        $validator = Validator::make([
            'name' => $name,
            'email' => $email,
            'password' => $password,
            'password_confirmation' => $confirmation,
        ], [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email:rfc', 'max:254', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::min(12)->mixedCase()->numbers()->symbols()],
        ]);
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $role = Role::query()->where('code', 'system_administrator')->first();
        if (! $role) {
            $this->error('Reference roles are missing. Run php artisan db:seed first.');

            return self::FAILURE;
        }

        try {
            DB::transaction(function () use ($name, $email, $password, $role): void {
                $user = new User;
                $user->name = $name;
                $user->email = $email;
                $user->password = Hash::make($password);
                $user->is_active = true;
                $user->save();
                $user->roles()->attach($role->getKey(), ['scope_mode' => 'global']);
                DB::table('audit_logs')->insert([
                    'actor_id' => $user->getKey(),
                    'action' => 'bootstrap.administrator_created',
                    'subject_table' => 'users',
                    'subject_key' => (string) $user->getKey(),
                    'request_id' => (string) Str::uuid(),
                    'metadata' => json_encode(['source' => 'authorized_console'], JSON_THROW_ON_ERROR),
                    'created_at' => now('UTC'),
                ]);
            });
        } catch (QueryException) {
            $this->error('Account creation failed or the email was created concurrently. No partial account was committed.');

            return self::FAILURE;
        }

        $this->info('Administrator created. No password was printed or seeded.');
        $this->warn('Run php artisan db:seed to ensure Batch 2 action permissions are installed, then use the SPA cookie login.');

        return self::SUCCESS;
    }
}
