<?php

namespace App\Console\Commands;

use App\Models\Role;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class CreateErpAdmin extends Command
{
    protected $signature = 'erp:admin:create';

    protected $description = 'Create the initial ERP Super Admin interactively.';

    public function handle(): int
    {
        $name = $this->ask('Administrator name');
        $email = Str::lower((string) $this->ask('Administrator email'));
        $password = $this->secret('Administrator password (minimum 12 characters)');

        if (! is_string($name) || trim($name) === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('A valid name and email are required.');

            return self::FAILURE;
        }

        if (mb_strlen((string) $password) < 12 || User::query()->where('email', $email)->exists()) {
            $this->error('The password must contain at least 12 characters and the email must be unused.');

            return self::FAILURE;
        }

        $role = Role::query()->where('slug', 'erp-super-admin')->first();

        if ($role === null) {
            $this->error('Run database seeding before creating the initial administrator.');

            return self::FAILURE;
        }

        $user = User::query()->create([
            'name' => trim($name),
            'email' => $email,
            'password' => Hash::make((string) $password),
            'is_active' => true,
        ]);
        $user->roles()->attach($role);

        $this->info("ERP administrator {$user->email} created.");

        return self::SUCCESS;
    }
}
