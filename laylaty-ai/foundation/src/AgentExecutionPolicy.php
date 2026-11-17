<?php
declare(strict_types=1);
namespace LaylatyAI\Agents;
use DomainException;

/** Guardrail only: caller MUST also authenticate, authorize and verify external action ownership. */
final class AgentExecutionPolicy
{
    private const READ_ONLY = ['catalog.search', 'business.hours', 'knowledge.search'];
    private const HUMAN_APPROVAL = ['booking.request', 'order.create', 'complaint.escalate'];

    public static function assertToolAllowed(
        AgentConfiguration $config,
        string $authenticatedTenantId,
        string $tool,
        bool $hasApproval = false,
    ): void {
        if ($authenticatedTenantId === '' || !hash_equals($config->tenantId, $authenticatedTenantId)) {
            throw new DomainException('Tenant not authorized');
        }
        if ($config->status !== 'PUBLISHED' || !in_array($tool, $config->allowedTools, true)) {
            throw new DomainException('Tool not enabled');
        }
        if (in_array($tool, self::READ_ONLY, true)) {
            return;
        }
        if (in_array($tool, self::HUMAN_APPROVAL, true) && $hasApproval) {
            return;
        }
        throw new DomainException('Tool not authorized without approval');
    }
}
