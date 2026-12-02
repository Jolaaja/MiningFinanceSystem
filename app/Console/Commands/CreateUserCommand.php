<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

#[Signature('app:create-user {--name=} {--email=} {--role=operator}')]
#[Description('Create a finance-system user without public registration')]
class CreateUserCommand extends Command
{
    public function handle(): int
    {
        $name = $this->option('name') ?: $this->ask('Nama pengguna');
        $email = strtolower(trim($this->option('email') ?: $this->ask('Email pengguna')));
        $role = $this->option('role') ?: $this->choice('Peran pengguna', ['admin', 'finance', 'owner', 'operator'], 'operator');

        $validator = Validator::make(
            compact('name', 'email', 'role'),
            [
                'name' => ['required', 'string', 'max:255'],
                'email' => ['required', 'email', 'max:255', 'unique:users,email'],
                'role' => ['required', 'in:admin,finance,owner,operator'],
            ],
        );

        if ($validator->fails()) {
            $this->error($validator->errors()->first());

            return self::FAILURE;
        }

        $password = $this->secret('Password (minimal 12 karakter)');

        if (! is_string($password) || strlen($password) < 12) {
            $this->error('Password harus memiliki minimal 12 karakter.');

            return self::FAILURE;
        }

        if ($password !== $this->secret('Ulangi password')) {
            $this->error('Konfirmasi password tidak cocok.');

            return self::FAILURE;
        }

        User::create([
            'name' => $name,
            'email' => $email,
            'password' => $password,
            'role' => $role,
        ]);

        $this->info("Pengguna {$email} berhasil dibuat sebagai {$role}.");

        return self::SUCCESS;
    }
}
