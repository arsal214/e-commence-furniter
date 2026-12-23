<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use App\Models\Order;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'role', 'banned_at', 'ban_reason', 'google_id',
        'password',
        'must_reset_password',
        'marketing_opt_out_at',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime', 'banned_at' => 'datetime',
            'email_code_expires_at' => 'datetime',
            'password' => 'hashed',
            'must_reset_password' => 'boolean',
            'marketing_opt_out_at' => 'datetime',
            'terms_accepted_at' => 'datetime',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'array',
        ];
    }

    /** An authenticator code, or one unused backup code (used up on success). */
    public function passesTwoFactor(string $code): bool
    {
        if (! $this->two_factor_secret) {
            return false;
        }
        if (\App\Support\Totp::verify($this->two_factor_secret, $code)) {
            return true;
        }
        $hash = hash('sha256', strtolower(preg_replace('/[^a-z0-9]/i', '', $code)));
        $left = $this->two_factor_recovery_codes ?? [];
        if (! in_array($hash, $left, true)) {
            return false;
        }
        $this->forceFill(['two_factor_recovery_codes' => array_values(array_diff($left, [$hash]))])->save();

        return true;
    }

    /** Turns on 2FA and returns 8 one-time backup codes; only their hashes are kept. */
    public function enableTwoFactor(string $secret): array
    {
        $codes = collect(range(1, 8))->map(fn () => strtolower(\Illuminate\Support\Str::random(5) . '-' . \Illuminate\Support\Str::random(5)))->all();
        $this->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_recovery_codes' => array_map(fn ($c) => hash('sha256', str_replace('-', '', $c)), $codes),
        ])->save();

        return $codes;
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function isSeller(): bool
    {
        return $this->role === 'seller';
    }

    /** Where this person lands after signing in: admins, sellers and shoppers each have their own home. */
    public function homeUrl(): string
    {
        return $this->isAdmin() ? '/admin' : ($this->isSeller() ? '/seller' : '/my-account');
    }

    public function seller()
    {
        return $this->hasOne(Seller::class);
    }

    public function shoppingLists()
    {
        return $this->hasMany(ShoppingList::class);
    }

    public function savedSearches()
    {
        return $this->hasMany(SavedSearch::class);
    }

    public function addresses()
    {
        return $this->hasMany(UserAddress::class);
    }

    public function orders()
    {
        return $this->hasMany(Order::class);
    }

    /**
     * Whether this account may receive promotional mail.
     *
     * Only marketing is gated. Order and password emails are transactional and
     * go out regardless of this flag.
     */
    public function acceptsMarketing(): bool
    {
        return $this->marketing_opt_out_at === null;
    }
}
