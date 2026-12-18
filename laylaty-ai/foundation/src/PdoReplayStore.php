<?php
declare(strict_types=1);

namespace LaylatyAI\Security;

use Closure;
use PDO;
use PDOException;
use InvalidArgumentException;

/**
 * Atomic replay reservation with a processing lease, using a DB unique key.
 *
 * Requires the webhook_replay_keys table from docs/04-REPLAY-STORAGE.md.
 * Status lifecycle: processing (leased) -> processed | failed.
 *  - reserve(): inserts a new key as 'processing', or atomically re-claims a key
 *    that is 'failed' or whose 'processing' lease has expired.
 *  - markProcessed(): final; duplicates are rejected afterwards.
 *  - release()/markFailed(): allows the provider retry to be processed.
 * Still use durable event persistence / an outbox for production delivery.
 */
final class PdoReplayStore implements ReplayStore
{
    private readonly Closure $clock;

    public function __construct(
        private readonly PDO $pdo,
        private readonly int $leaseSeconds = 300,
        ?Closure $clock = null,
    ) {
        if ($leaseSeconds < 1 || $leaseSeconds > 86400) {
            throw new InvalidArgumentException('leaseSeconds must be between 1 and 86400');
        }
        $this->clock = $clock ?? static fn(): int => time();
    }

    public function reserve(string $key): bool
    {
        self::assertKey($key);
        $now = ($this->clock)();
        $expires = $now + $this->leaseSeconds;
        $insert = "INSERT INTO webhook_replay_keys (event_key, status, lease_expires_at, attempts, updated_at)
                   VALUES (:event_key, 'processing', :lease, 1, :now)";
        $driver = $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if ($driver === 'pgsql' || $driver === 'sqlite') {
            // No exception on duplicates, so an enclosing PostgreSQL transaction stays usable.
            $statement = $this->pdo->prepare($insert . ' ON CONFLICT (event_key) DO NOTHING');
            $statement->execute(['event_key' => $key, 'lease' => $expires, 'now' => $now]);
            if ($statement->rowCount() === 1) {
                return true;
            }
        } else {
            try {
                $this->pdo->prepare($insert)->execute(['event_key' => $key, 'lease' => $expires, 'now' => $now]);
                return true;
            } catch (PDOException $exception) {
                if (!$this->isDuplicate($exception)) {
                    throw $exception;
                }
            }
        }
        // Existing key: atomically re-claim only failed keys or expired leases.
        $statement = $this->pdo->prepare(
            "UPDATE webhook_replay_keys
                SET status = 'processing', lease_expires_at = :lease,
                    attempts = attempts + 1, updated_at = :now
              WHERE event_key = :event_key
                AND (status = 'failed' OR (status = 'processing' AND lease_expires_at <= :now2))"
        );
        $statement->execute(['lease' => $expires, 'now' => $now, 'now2' => $now, 'event_key' => $key]);
        return $statement->rowCount() === 1;
    }

    public function markProcessed(string $key): void
    {
        $this->transition($key, 'processed');
    }

    public function release(string $key): void
    {
        $this->transition($key, 'failed');
    }

    /** Alias of release() for readability at call sites. */
    public function markFailed(string $key): void
    {
        $this->release($key);
    }

    private function transition(string $key, string $status): void
    {
        self::assertKey($key);
        $statement = $this->pdo->prepare(
            "UPDATE webhook_replay_keys
                SET status = :status, lease_expires_at = NULL, updated_at = :now
              WHERE event_key = :event_key AND status = 'processing'"
        );
        $statement->execute(['status' => $status, 'now' => ($this->clock)(), 'event_key' => $key]);
    }

    private static function assertKey(string $key): void
    {
        if (!preg_match('/^[a-f0-9]{64}$/D', $key)) {
            throw new InvalidArgumentException('Invalid replay key');
        }
    }

    private function isDuplicate(PDOException $exception): bool
    {
        // SQLSTATE 23000 (SQLite/MySQL) or 23505 (PostgreSQL): unique violation.
        // SQLSTATE 23000 can represent other constraint failures, so inspect driver codes.
        $sqlState = (string) $exception->getCode();
        $driverCode = $exception->errorInfo[1] ?? null;
        $driver = $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        return $sqlState === '23505'
            || ($driver === 'sqlite' && $sqlState === '23000' && $driverCode === 19)
            || ($driver === 'mysql' && $sqlState === '23000' && $driverCode === 1062);
    }
}
