<?php
declare(strict_types=1);

namespace LaylatyAI\Security;

use PDO;
use PDOException;
use InvalidArgumentException;

/**
 * Atomic replay reservation using DB unique key.
 *
 * Requires the dedicated webhook_replay_keys table from docs/04-REPLAY-STORAGE.md.
 * Important: must be used alongside durable event persistence / an outbox to avoid
 * losing events after reservation; this alone is NOT a complete webhook consumer.
 */
final class PdoReplayStore implements ReplayStore
{
    public function __construct(private readonly PDO $pdo) {}

    public function reserve(string $key): bool
    {
        if (!preg_match('/^[a-f0-9]{64}$/D', $key)) {
            throw new InvalidArgumentException('Invalid replay key');
        }
        try {
            $statement = $this->pdo->prepare(
                'INSERT INTO webhook_replay_keys (event_key) VALUES (:event_key)'
            );
            $statement->execute(['event_key' => $key]);
            return true;
        } catch (PDOException $exception) {
            // SQLSTATE 23000 (SQLite/MySQL) or 23505 (PostgreSQL): unique violation.
            // SQLSTATE 23000 can represent other constraint failures; inspect driver
            // details before treating it as a duplicate in production.
            $sqlState = (string) $exception->getCode();
            $driverCode = $exception->errorInfo[1] ?? null;
            $driver = $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
            $duplicate = $sqlState === '23505'
                || ($driver === 'sqlite' && $sqlState === '23000' && $driverCode === 19)
                || ($driver === 'mysql' && $sqlState === '23000' && $driverCode === 1062);
            if ($duplicate) {
                return false;
            }
            throw $exception;
        }
    }
}
