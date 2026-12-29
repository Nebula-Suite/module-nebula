<?php

declare(strict_types=1);

namespace Nebula\Core\Api\V1;

/**
 * Contributes one part to the cache key of the admin sidebar block, which is cached for a day.
 * A module whose sidebar output depends on a value the stock key cannot see (a count, a per user
 * state) returns that value here, so the entry changes when the value does. Bind providers into the
 * Menu block's `cacheKeyProviders` argument via di.xml.
 */
interface MenuCacheKeyPartProviderInterface
{
    /**
     * Called on every sidebar render, so keep it cheap and read from memory or an already loaded
     * value. Return a stable string for equal state, and never one that differs per request.
     *
     * @return string Empty to add nothing to the key.
     */
    public function getCacheKeyPart(): string;
}
