<?php
declare(strict_types=1);
namespace LaylatyAI\Agents;
use InvalidArgumentException;

/** Immutable validated snapshot of agent configuration, not a persistence model. */
final class AgentConfiguration
{
    public function __construct(
        public readonly string $tenantId,
        public readonly string $agentId,
        public readonly int $version,
        public readonly string $displayName,
        public readonly string $language,
        public readonly string $status,
        public readonly array $allowedTools,
    ) {
        foreach ([$tenantId, $agentId] as $id) {
            if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]{0,127}$/D', $id)) {
                throw new InvalidArgumentException('Invalid identifier');
            }
        }
        if ($version < 1 || trim($displayName) === '' || strlen($displayName) > 200) {
            throw new InvalidArgumentException('Invalid version or agent name');
        }
        if (!in_array($language, ['ar', 'en'], true)) {
            throw new InvalidArgumentException('Unsupported language');
        }
        if (!in_array($status, ['DRAFT', 'PUBLISHED', 'ARCHIVED'], true)) {
            throw new InvalidArgumentException('Invalid agent status');
        }
        foreach ($allowedTools as $tool) {
            if (!is_string($tool) || !preg_match('/^[a-z][a-z0-9_.-]{0,79}$/D', $tool)) {
                throw new InvalidArgumentException('Invalid tool identifier');
            }
        }
        if (count($allowedTools) !== count(array_unique($allowedTools))) {
            throw new InvalidArgumentException('Duplicate tool identifier');
        }
    }
}
