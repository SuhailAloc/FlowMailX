<?php

use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\Console\Command\Command;

Artisan::command('flowmailx:create-owner', function (): int {
    if (User::query()->exists()) {
        $this->error('Users already exist. Owner bootstrap is closed.');

        return Command::FAILURE;
    }

    $name = trim((string) $this->ask('Owner name'));
    $email = strtolower(trim((string) $this->ask('Owner email')));
    $password = (string) $this->secret('Owner password (minimum 12 characters)');

    if ($name === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($password) < 12) {
        $this->error('Enter a name, valid email address, and password with at least 12 characters.');

        return Command::FAILURE;
    }

    DB::transaction(function () use ($name, $email, $password): void {
        $owner = User::query()->create([
            'name' => $name,
            'email' => $email,
            'password' => Hash::make($password),
            'platform_admin' => true,
        ]);

        $workspace = Workspace::query()->create([
            'name' => $name . "'s workspace",
            'slug' => 'owner-' . $owner->id,
            'status' => 'active',
        ]);

        $workspace->users()->attach($owner->id, ['role' => 'admin']);
    });

    $this->info('FlowMailX platform owner and initial workspace created.');

    return Command::SUCCESS;
})->purpose('Create the first FlowMailX platform administrator from the server CLI');
