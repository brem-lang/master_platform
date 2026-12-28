<?php

namespace App\Models\Trading;

use App\Models\User;
use Database\Factories\Trading\PlatformFactory;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Ramsey\Uuid\Uuid;

/**
 * A trading platform that clients are synced from.
 */
class Platform extends Model
{
    /** @use HasFactory<PlatformFactory> */
    use HasFactory;

    protected $table = 'trading_platforms';

    /** @var list<string> */
    protected $fillable = ['name', 'url', 'secret', 'is_active', 'updated_by'];

    /** @var list<string> */
    protected $hidden = ['secret'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'secret' => 'encrypted',
            'is_active' => 'boolean',
        ];
    }

    /**
     * The id a platform's record gets in our tables. It is always the same for
     * the same record, and differs between platforms that use the same id.
     */
    public function localId(string $remoteId): string
    {
        return Uuid::uuid5(Uuid::NAMESPACE_OID, "trading-platform:{$this->id}:{$remoteId}")->toString();
    }

    /**
     * The secret, or null on a new platform.
     *
     * @throws DecryptException when APP_KEY changed since it was saved
     */
    public function readSecret(): ?string
    {
        return $this->getAttribute('secret');
    }

    /**
     * Compare the secret without decrypting the saved one, so it can be
     * replaced after APP_KEY changed.
     *
     * @param  string  $key
     */
    public function originalIsEquivalent($key): bool
    {
        return $key === 'secret'
            ? $this->getAttributes()['secret'] === $this->getRawOriginal('secret')
            : parent::originalIsEquivalent($key);
    }

    /**
     * @return HasMany<Client, $this>
     */
    public function clients(): HasMany
    {
        return $this->hasMany(Client::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
