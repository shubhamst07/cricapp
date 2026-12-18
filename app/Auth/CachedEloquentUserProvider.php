<?php

namespace App\Auth;

use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Cache;

class CachedEloquentUserProvider extends EloquentUserProvider
{
    /**
     * Cache key prefix for authenticated user lookup by primary ID.
     */
    public static function cacheKeyForId(mixed $identifier): string
    {
        return 'auth_user_v1_' . (string) $identifier;
    }

    /**
     * Evict a user from the auth lookup cache immediately after mutations.
     */
    public static function forget(mixed $identifier): void
    {
        if ($identifier !== null && $identifier !== '') {
            Cache::forget(static::cacheKeyForId($identifier));
        }
    }

    /**
     * Retrieve a user by their unique identifier using short-lived cache
     * to avoid waking Postgres on cached endpoints and poll requests.
     */
    public function retrieveById($identifier): ?Authenticatable
    {
        if ($identifier === null || $identifier === '') {
            return null;
        }

        return Cache::remember(
            static::cacheKeyForId($identifier),
            300,
            fn () => parent::retrieveById($identifier)
        );
    }
}
