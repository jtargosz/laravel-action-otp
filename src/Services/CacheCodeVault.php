<?php

namespace Jtargosz\ActionOtp\Services;

use DateTimeInterface;
use Illuminate\Cache\ArrayStore;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Jtargosz\ActionOtp\Contracts\StoresCodes;
use Jtargosz\ActionOtp\Support\Keys;

/**
 * Keeps each record as one string, encrypted with the app key. The cache
 * store then never unserializes an object, so records work with any
 * cache.serializable_classes setting (Laravel 13 ships false). The code, the
 * action and the notifiable are not readable in the cache either, and a
 * record planted by someone who can write to the cache is rejected.
 *
 * The record is unserialized only after the encrypter verified its MAC, the
 * same as Laravel does for queued jobs that implement ShouldBeEncrypted.
 *
 * The array store keeps the record as is: it never leaves the process, and
 * tests may use actions or notifiables that cannot be serialized.
 */
class CacheCodeVault implements StoresCodes
{
    public function put(string $identifierHash, string $challengeHash, array $record): void
    {
        Cache::put(
            Keys::record($identifierHash, $challengeHash),
            self::inMemory() ? $record : Crypt::encryptString(serialize($record)),
            self::ttl($record['expires_at'])
        );
    }

    public function get(string $identifierHash, string $challengeHash): ?array
    {
        $stored = Cache::get(Keys::record($identifierHash, $challengeHash));

        if (self::inMemory()) {
            return is_array($stored) ? $stored : null;
        }

        // Anything else is foreign or from 2.2 and earlier, and fails closed.
        if (! is_string($stored)) {
            return null;
        }

        try {
            $record = unserialize(Crypt::decryptString($stored));
        } catch (DecryptException) {
            // Tampered, or encrypted with a key that is gone from APP_PREVIOUS_KEYS.
            return null;
        }

        return is_array($record) ? $record : null;
    }

    public function forget(string $identifierHash, string $challengeHash): void
    {
        Cache::forget(Keys::record($identifierHash, $challengeHash));
    }

    protected static function inMemory(): bool
    {
        return Cache::getStore() instanceof ArrayStore;
    }

    /**
     * Seconds to keep a record: its lifetime plus the grace period in which an
     * expired code still reads as "expired" instead of "empty".
     */
    public static function ttl(DateTimeInterface $expiresAt): int
    {
        $grace = max(0, (int) config('action-otp.expired_grace_minutes', 5));

        $ttl = $expiresAt->getTimestamp() - Carbon::now()->getTimestamp() + $grace * 60;

        return max(60, $ttl);
    }
}
