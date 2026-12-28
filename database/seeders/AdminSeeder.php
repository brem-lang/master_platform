<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class AdminSeeder extends Seeder
{
    /**
     * Create the admin account from the configured credentials.
     *
     * An existing account with the same email is left untouched, so
     * re-running this seeder never resets a changed password.
     */
    public function run(): void
    {
        $admin = Validator::make((array) config('app.admin'), [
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
        ])->save();

        $this->command?->info('Admin account created.');
    }
}
