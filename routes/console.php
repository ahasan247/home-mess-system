<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

// One-time, interactive bootstrap; never store credentials in a SQL seed or Git.
Artisan::command('mess:create-admin', function (): int {
    if (DB::table('users')->where('role', 'admin')->exists()) {
        $this->error('An admin account already exists. Use the Admin module for further users.');
        return 1;
    }

    $name = trim((string) $this->ask('Admin full name'));
    $username = trim((string) $this->ask('Admin username (3-80 letters/numbers/dot/_/-)'));
    $password = (string) $this->secret('Admin password (12-72 bytes)');
    $confirmation = (string) $this->secret('Confirm admin password');

    if ($name === '' || strlen($name) > 120) {
        $this->error('Name must contain 1-120 bytes.');
        return 1;
    }

    if (! preg_match('/^[a-zA-Z0-9._-]{3,80}$/D', $username)) {
        $this->error('Username must contain 3-80 letters, numbers, dot, underscore or dash.');
        return 1;
    }

    if (strlen($password) < 12 || strlen($password) > 72) {
        $this->error('Password must contain 12-72 bytes.');
        return 1;
    }

    if (! hash_equals($password, $confirmation)) {
        $this->error('Passwords do not match.');
        return 1;
    }

    if (DB::table('users')->where('username', $username)->exists()) {
        $this->error('Username already exists.');
        return 1;
    }

    DB::table('users')->insert([
        'name' => $name,
        'username' => $username,
        'password_hash' => Hash::make($password),
        'role' => 'admin',
        'status' => 'active',
        'settlement_status' => 'not_required',
        'joined_on' => now()->toDateString(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->info('Admin account created. Sign in with your username and password.');
    return 0;
})->purpose('Create the first Home Mess admin securely (without Eloquent).');
