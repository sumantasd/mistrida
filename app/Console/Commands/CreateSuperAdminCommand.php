<?php

namespace App\Console\Commands;

use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Spatie\Permission\Models\Role;

class CreateSuperAdminCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'mistri:create-super-admin';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Interactively create a Mistri Da Super Admin user via CLI';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        if (! $this->getLaravel()->runningInConsole()) {
            $this->error('This command can only run in the CLI.');

            return self::FAILURE;
        }

        $existingCount = User::role('super_admin')->count();

        if ($existingCount > 0) {
            $this->warn("There is already {$existingCount} super_admin account(s) in the database.");

            if (! $this->confirm('Do you deliberately want to create another super_admin account?', false)) {
                $this->info('Operation cancelled. No account was created.');

                return self::FAILURE;
            }
        }

        $name = trim((string) $this->ask('Full name'));
        $email = mb_strtolower(trim((string) $this->ask('Email address')));
        $password = (string) $this->secret('Password (min 8 chars, mixed case, number, symbol)');
        $passwordConfirmation = (string) $this->secret('Confirm password');

        $validator = Validator::make([
            'name' => $name,
            'email' => $email,
            'password' => $password,
            'password_confirmation' => $passwordConfirmation,
        ], [
            'name' => ['required', 'string', 'min:2', 'max:255'],
            'email' => ['required', 'string', 'email:rfc', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'confirmed', Password::min(8)->mixedCase()->numbers()->symbols()],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $user = DB::transaction(function () use ($name, $email, $password) {
            Role::firstOrCreate([
                'name' => 'super_admin',
                'guard_name' => 'web',
            ]);

            $user = User::create([
                'name' => $name,
                'email' => $email,
                'email_verified_at' => now(),
                'password' => $password,
                'status' => UserStatus::Active,
            ]);

            $user->assignRole('super_admin');

            return $user;
        });

        $this->info("Super Admin [{$user->name}] ({$user->email}) created successfully.");

        return self::SUCCESS;
    }
}
