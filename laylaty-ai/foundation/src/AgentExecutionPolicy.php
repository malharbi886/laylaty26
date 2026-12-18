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

    /** Keys a model may use to smuggle tenant scope; values must equal the authenticated tenant. */
    private const TENANT_KEYS = ['tenantid', 'tenant', 'organizationid', 'orgid', 'merchantid', 'accountid'];
    /** Keys that could self-grant privileges; never accepted from model-produced arguments. */
    private const PRIVILEGED_KEYS = ['approved', 'approval', 'hasapproval', 'approvalid', 'approvaltoken', 'role',
        'isadmin', 'admin', 'permissions', 'scope', 'scopes', 'bypass', 'override', 'sudo'];
    private const MAX_DEPTH = 4;
    private const MAX_KEYS = 50;
    private const MAX_STRING_BYTES = 2000;

    /**
     * Validate a complete tool call proposed by model output (untrusted, possibly
     * prompt-injected): the tool itself, then every argument. $hasApproval must
     * come from a server-side approval record, never from the model or $arguments.
     */
    public static function assertToolCallAllowed(
        AgentConfiguration $config,
        string $authenticatedTenantId,
        string $tool,
        array $arguments,
        bool $hasApproval = false,
    ): void {
        self::assertToolAllowed($config, $authenticatedTenantId, $tool, $hasApproval);
        $count = 0;
        self::assertArguments($arguments, $authenticatedTenantId, 1, $count);
    }

    private static function assertArguments(array $arguments, string $tenantId, int $depth, int &$count): void
    {
        if ($depth > self::MAX_DEPTH) {
            throw new DomainException('Tool arguments too deep');
        }
        foreach ($arguments as $key => $value) {
            if (++$count > self::MAX_KEYS) {
                throw new DomainException('Too many tool arguments');
            }
            if (is_string($key)) {
                if (!preg_match('/^[A-Za-z][A-Za-z0-9_]{0,63}$/D', $key)) {
                    throw new DomainException('Invalid tool argument name');
                }
                $normalized = strtolower(str_replace('_', '', $key));
                if (in_array($normalized, self::PRIVILEGED_KEYS, true)) {
                    throw new DomainException('Privileged tool argument rejected');
                }
                if (in_array($normalized, self::TENANT_KEYS, true)
                    && (!is_string($value) || !hash_equals($tenantId, $value))) {
                    throw new DomainException('Cross-tenant tool argument rejected');
                }
            }
            if (is_array($value)) {
                self::assertArguments($value, $tenantId, $depth + 1, $count);
            } elseif (is_string($value)) {
                if (strlen($value) > self::MAX_STRING_BYTES || !mb_check_encoding($value, 'UTF-8')) {
                    throw new DomainException('Invalid tool argument value');
                }
            } elseif ($value !== null && !is_int($value) && !is_float($value) && !is_bool($value)) {
                throw new DomainException('Invalid tool argument type');
            }
        }
    }
}
