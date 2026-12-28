<?php

use App\Models\User;
use Database\Seeders\AdminSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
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
        ->and($admin->is_admin)->toBeTrue()
        ->and(Hash::check('test-password', $admin->password))->toBeTrue();
});

test('it uses the default email when none is configured', function (?string $email) {
    config(['app.admin.email' => $email]);

    $this->seed(AdminSeeder::class);

    expect(User::sole()->email)->toBe('admin@test.com');
})->with([null, '']);

test('it leaves an existing account untouched', function () {
    $this->seed(AdminSeeder::class);

    config(['app.admin.password' => 'another-password']);
    $this->seed(AdminSeeder::class);

    expect(Hash::check('test-password', User::sole()->password))->toBeTrue();
});

test('it creates and shows a random password when none is configured', function (?string $password) {
    config(['app.admin.password' => $password]);

    Artisan::call('db:seed', ['--class' => AdminSeeder::class, '--force' => true]);

    $shown = Str::of(Artisan::output())->after('not shown again:')->trim()->explode("\n")->first();
    expect(strlen(trim($shown)))->toBe(32)
        ->and(Hash::check(trim($shown), User::sole()->password))->toBeTrue();

    Artisan::call('db:seed', ['--class' => AdminSeeder::class, '--force' => true]);
    expect(Artisan::output())->not->toContain('not shown again')
        ->and(Hash::check(trim($shown), User::sole()->password))->toBeTrue();
})->with([null, '']);

test('it never shows a configured password', function () {
    Artisan::call('db:seed', ['--class' => AdminSeeder::class, '--force' => true]);

    expect(Artisan::output())->toContain('Admin account created')->not->toContain('test-password');
});

test('it refuses an invalid password, or none without a terminal', function () {
    config(['app.admin.password' => 'short']);
    expect(fn () => $this->seed(AdminSeeder::class))->toThrow(ValidationException::class);

    config(['app.admin.password' => null]);
    expect(fn () => app(AdminSeeder::class)->run())->toThrow(ValidationException::class);

    expect(User::count())->toBe(0);
});
