<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

/**
 * Un enlace para entrar sin contraseña que ya se usó (1.16). Sirve solo
 * hasta que vence: después ya no hace falta recordarlo.
 *
 * @property string $nonce_hash
 * @property int $user_id
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class LoginLinkUse extends Model
{
    use MassPrunable;

    protected $primaryKey = 'nonce_hash';

    protected $keyType = 'string';

    public $incrementing = false;

    /**
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        return static::query()->where('expires_at', '<', now());
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['expires_at' => 'datetime'];
    }
}
