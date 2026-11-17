<?php
declare(strict_types=1);
namespace LaylatyAI\Security;

/** Production implementation MUST atomically reserve keys in persistent shared storage. */
interface ReplayStore
{
    /** Returns true only for the first successful reservation. */
    public function reserve(string $key): bool;
}
