<?php

namespace App\Jobs;

use App\Actions\Auth\SendLoginLink;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Envía el enlace para entrar sin contraseña (1.16) desde la cola: buscar la
 * cuenta y enviarlo fuera del request hace que la respuesta tarde lo mismo
 * exista o no la cuenta.
 */
class SendLoginLinkJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $email) {}

    public function handle(SendLoginLink $send): void
    {
        $send->handle($this->email);
    }
}
