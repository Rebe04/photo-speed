<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('app:make-admin {email : Correo del usuario que será administrador}')]
#[Description('Asigna el rol admin a un usuario existente')]
class MakeAdmin extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $email = (string) $this->argument('email');

        $user = User::where('email', $email)->first();

        if ($user === null) {
            $this->components->error("No existe ningún usuario con el correo {$email}.");

            return self::FAILURE;
        }

        $user->assignRole(Role::Admin);

        $this->components->info("{$email} ahora es administrador.");

        return self::SUCCESS;
    }
}
