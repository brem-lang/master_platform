<?php

use App\Models\User;
use Database\Seeders\AdminSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['app.admin' => [
        'name' => 'Admin',
        'email' => 'Admin@example.com',
        'password' => 'test-password',
    ]]);
});

test('it creates a verified admin account', function () {
    $this->seed(AdminSeeder::class);

    $admin = User::where('email', 'admin@example.com')->sole();

    expect($admin->hasVerifiedEmail())->toBeTrue()
        ->and(Hash::check('test-password', $admin->password))->toBeTrue();
});

test('it leaves an existing account untouched', function () {
    $this->seed(AdminSeeder::class);

    config(['app.admin.password' => 'another-password']);
    $this->seed(AdminSeeder::class);

    expect(Hash::check('test-password', User::sole()->password))->toBeTrue();
});

test('it refuses to run without a password', function () {
    config(['app.admin.password' => null]);

    expect(fn () => $this->seed(AdminSeeder::class))->toThrow(ValidationException::class);
    expect(User::count())->toBe(0);
});
