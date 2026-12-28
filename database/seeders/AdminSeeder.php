<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Symfony\Component\Console\Output\OutputInterface;

class AdminSeeder extends Seeder
{
    /** Used when ADMIN_EMAIL is not set. */
    private const DEFAULT_EMAIL = 'admin@test.com';

    /**
     * Create the admin account from the configured credentials.
     *
     * An existing account with the same email is left untouched, so
     * re-running this seeder never resets a changed password. Without a
     * configured password, a random one is created and shown once.
     */
    public function run(): void
    {
        $credentials = (array) config('app.admin');
        $credentials['email'] = ($credentials['email'] ?? null) ?: self::DEFAULT_EMAIL;

        // Only when there is a terminal to show it in.
        $generated = blank($credentials['password'] ?? null) && $this->command !== null ? Str::password(32) : null;
        $credentials['password'] = $generated ?? $credentials['password'] ?? null;

        $admin = Validator::make($credentials, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', Password::defaults()],
        ], attributes: [
            'name' => 'ADMIN_NAME',
            'email' => 'ADMIN_EMAIL',
            'password' => 'ADMIN_PASSWORD',
        ])->validate();

        // Fortify lowercases the email at login.
        $email = Str::lower($admin['email']);

        if (User::where('email', $email)->exists()) {
            $this->command?->warn('A user with the admin email already exists; nothing was changed.');

            return;
        }

        (new User)->forceFill([
            'name' => $admin['name'],
            'email' => $email,
            'password' => $admin['password'],
            'email_verified_at' => now(),
            'is_admin' => true,
        ])->save();

        $this->command?->info("Admin account created: {$email}");

        if ($generated !== null) {
            $this->command->warn('Save this password now, it is not shown again:');
            // Raw, because the password may contain console formatting characters.
            $this->command->getOutput()->writeln($generated, OutputInterface::OUTPUT_RAW);
        }
    }
}
