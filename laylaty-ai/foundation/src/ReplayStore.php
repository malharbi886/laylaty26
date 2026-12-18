<?php
declare(strict_types=1);
namespace LaylatyAI\Security;

/**
 * Production implementation MUST atomically reserve keys in persistent shared storage.
 *
 * Lifecycle: reserve() claims the key as "processing" with a lease; the consumer
 * then calls markProcessed() after durable success, or release() on failure so a
 * provider retry can claim it again. A "processing" lease that expires (crashed
 * worker) may be re-claimed by reserve().
 */
interface ReplayStore
{
    /** True when this caller now owns the processing lease; false for processed or in-flight keys. */
    public function reserve(string $key): bool;

    /** Final success: later reserve() calls for this key return false. */
    public function markProcessed(string $key): void;

    /** Failure: frees the key so a retry can reserve it again. */
    public function release(string $key): void;
}
