<?php

namespace Webkul\Installer\Http\Middleware;

use Illuminate\Cache\RateLimiter;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;

class ThrottleInstallerRequests extends ThrottleRequests
{
    /**
     * Keep installer limits available before migrations create the cache table.
     */
    public function __construct(CacheFactory $cache)
    {
        $store = config('cache.limiter', config('cache.default'));
        $limiter = new RateLimiter($cache->store(config("cache.stores.{$store}.driver") === 'database' ? 'file' : $store));

        foreach (['installer-connection', 'installer-prepare'] as $name) {
            $limiter->for($name, fn (Request $request): Limit => Limit::perMinute(5)->by($request->ip()));
        }

        parent::__construct($limiter);
    }
}
