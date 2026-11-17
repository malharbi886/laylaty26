<?php
declare(strict_types=1);

namespace LaylatyAI\Security;

use DomainException;

/**
 * Pure domain guard. Persist transitions using optimistic version checks or row locks.
 * Never rely on an in-memory status check alone for live message delivery.
 */
final class ConversationStateMachine
{
    private const ALLOWED = [
        'NEW' => ['AI_HANDLING', 'HUMAN_REQUIRED', 'CLOSED'],
        'AI_HANDLING' => ['HUMAN_REQUIRED', 'RESOLVED', 'CLOSED'],
        'HUMAN_REQUIRED' => ['HUMAN_HANDLING', 'CLOSED'],
        'HUMAN_HANDLING' => ['AI_HANDLING', 'RESOLVED', 'CLOSED'],
        'RESOLVED' => ['AI_HANDLING', 'HUMAN_REQUIRED', 'CLOSED'],
        'CLOSED' => ['NEW'],
    ];

    public static function transition(string $from, string $to): string
    {
        if (!isset(self::ALLOWED[$from]) || !in_array($to, self::ALLOWED[$from], true)) {
            throw new DomainException('Invalid conversation status transition');
        }
        return $to;
    }

    public static function canAgentReply(string $status): bool
    {
        return $status === 'AI_HANDLING';
    }

    public static function requireAgentReply(string $status): void
    {
        if (!self::canAgentReply($status)) {
            throw new DomainException('AI reply is not authorized in current state');
        }
    }
}
