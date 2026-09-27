<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $email
 * @property string $verification_code
 * @property bool $verified
 * @property Carbon|null $verified_at
 * @property int|null $verified_user_id
 * @property int $attempts
 * @property Carbon|null $locked_until
 * @property Carbon $expires_at
 * @property string $email_type
 */
class EmailVerification extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'email',
        'verification_code',
        'verified',
        'verified_at',
        'verified_user_id',
        'attempts',
        'locked_until',
        'expires_at',
        'email_type',
    ];

    protected function casts(): array
    {
        return [
            'verified' => 'boolean',
            'verified_at' => 'datetime',
            'locked_until' => 'datetime',
            'expires_at' => 'datetime',
            'attempts' => 'integer',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function verifiedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_user_id');
    }
}
