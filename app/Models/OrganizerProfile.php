<?php

namespace App\Models;

use App\Enums\OrganizerProfileStatus;
use Carbon\CarbonImmutable;
use Database\Factories\OrganizerProfileFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Perfil del organizador y, a la vez, su solicitud del rol (ver
 * OrganizerProfileStatus).
 *
 * @property int $id
 * @property int $user_id
 * @property string $organization_name
 * @property string|null $nit
 * @property OrganizerProfileStatus $status
 * @property string|null $rejection_reason
 * @property CarbonImmutable|null $verified_at
 * @property string|null $terms_version la de los términos para organizadores que aceptó al pedir el rol
 * @property CarbonImmutable|null $terms_accepted_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User $user
 */
#[Fillable(['organization_name', 'nit'])]
class OrganizerProfile extends Model
{
    /** @use HasFactory<OrganizerProfileFactory> */
    use HasFactory;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'pending',
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isApproved(): bool
    {
        return $this->status === OrganizerProfileStatus::Approved;
    }

    public function isPending(): bool
    {
        return $this->status === OrganizerProfileStatus::Pending;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => OrganizerProfileStatus::class,
            'verified_at' => 'datetime',
            'terms_accepted_at' => 'datetime',
        ];
    }
}
