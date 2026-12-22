<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class CreateOwner extends Command
{
    protected $signature = 'isiplay:owner {email} {--name=Owner} {--password=}';

    protected $description = 'Create (or reset) the store owner account';

    public function handle(): int
    {
        $password = $this->option('password') ?: $this->secret('Password');

        if (strlen((string) $password) < 8) {
            $this->error('Password must be at least 8 characters.');

            return self::FAILURE;
        }

        $user = User::updateOrCreate(
            ['email' => $this->argument('email')],
            ['name' => $this->option('name'), 'password' => $password, 'role' => User::ROLE_OWNER, 'is_active' => true],
        );

        $this->info("Owner ready: {$user->email}");

        return self::SUCCESS;
    }
}
