<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

#[Signature('user:admin {email} {--revoke : Remove admin access instead}')]
#[Description('Grant or revoke admin access for an existing user')]
class SetAdmin extends Command
{
    public function handle(): int
    {
        $user = User::query()->where('email', Str::lower($this->argument('email')))->first();

        if ($user === null) {
            $this->error('No user has that email address.');

            return self::FAILURE;
        }

        $grant = ! $this->option('revoke');
        $user->forceFill(['is_admin' => $grant])->save();

        $this->info($grant ? 'Admin access granted.' : 'Admin access revoked.');

        return self::SUCCESS;
    }
}
