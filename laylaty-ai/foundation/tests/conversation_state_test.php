<?php
declare(strict_types=1);

require __DIR__ . '/../src/ConversationStateMachine.php';

use LaylatyAI\Security\ConversationStateMachine as Machine;

$passed = 0;

function assertCondition(bool $condition, string $name): void
{
    global $passed;
    if (!$condition) {
        throw new RuntimeException('FAIL: ' . $name);
    }
    $passed++;
    echo 'PASS: ' . $name . PHP_EOL;
}

function denies(callable $callback): bool
{
    try {
        $callback();
        return false;
    } catch (DomainException $exception) {
        return true;
    }
}

assertCondition(Machine::transition('NEW', 'AI_HANDLING') === 'AI_HANDLING', 'start AI');
assertCondition(Machine::transition('AI_HANDLING', 'HUMAN_REQUIRED') === 'HUMAN_REQUIRED', 'handoff request');
assertCondition(Machine::transition('HUMAN_REQUIRED', 'HUMAN_HANDLING') === 'HUMAN_HANDLING', 'human accepts');
assertCondition(Machine::transition('HUMAN_HANDLING', 'RESOLVED') === 'RESOLVED', 'human resolves');
assertCondition(Machine::transition('RESOLVED', 'CLOSED') === 'CLOSED', 'close resolved');
assertCondition(Machine::transition('CLOSED', 'NEW') === 'NEW', 'reopen closed');
assertCondition(Machine::canAgentReply('AI_HANDLING'), 'AI can reply only while active');
foreach (['NEW', 'HUMAN_REQUIRED', 'HUMAN_HANDLING', 'RESOLVED', 'CLOSED', 'UNKNOWN'] as $state) {
    assertCondition(!Machine::canAgentReply($state), 'no AI reply in ' . $state);
    assertCondition(denies(fn() => Machine::requireAgentReply($state)), 'deny send in ' . $state);
}
assertCondition(denies(fn() => Machine::transition('HUMAN_HANDLING', 'NEW')), 'forbid invalid transition');
assertCondition(denies(fn() => Machine::transition('UNKNOWN', 'AI_HANDLING')), 'forbid unknown state');
assertCondition(denies(fn() => Machine::transition('AI_HANDLING', 'AI_HANDLING')), 'forbid no-op transition');
echo 'TOTAL: ' . $passed . ' tests passed' . PHP_EOL;
