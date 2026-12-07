<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class CreateCrmUserCommand extends Command
{
    protected $signature = 'crm:create-user {name} {email} {--role=admin} {--team=1} {--password=}';
    protected $description = 'Create a CuraNutra CRM user with strict role and strong password';

    public function handle(): int
    {
        $role = (string) $this->option('role');
        if (!in_array($role, ['admin', 'supervisor', 'agent', 'analyst'], true)) {
            $this->error('Invalid role. Allowed: admin, supervisor, agent, analyst');
            return self::FAILURE;
        }

        $plainPassword = (string) $this->option('password');
        $generated = false;
        if ($plainPassword === '') {
            $plainPassword = Str::password(16, true, true, true, false);
            $generated = true;
        } elseif (strlen($plainPassword) < 12) {
            $this->error('Password must be at least 12 characters.');
            return self::FAILURE;
        }

        $user = User::query()->create([
            'name' => (string) $this->argument('name'),
            'email' => strtolower((string) $this->argument('email')),
            'role' => $role,
            'team_id' => max(1, (int) $this->option('team')),
            'is_active' => true,
            'password' => Hash::make($plainPassword),
        ]);

        $this->info("Created CRM user #{$user->id} ({$user->email}) with role '{$role}'.");
        if ($generated) {
            $this->line("Generated initial password (store safely, change on first login): {$plainPassword}");
        }

        return self::SUCCESS;
    }
}
