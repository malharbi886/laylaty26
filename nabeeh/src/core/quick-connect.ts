/**
 * NABEEH — one-click installation orchestration, independent SaaS domain demo.
 *
 * No HTTP endpoint, OAuth callback, real authentication, credential storage,
 * billing, or live Laylaty access exists here.
 */
import { randomUUID } from "node:crypto";
import { ConnectorDenied } from "./connectors.ts";
import type { ConnectionRecord, ConnectorRegistry } from "./connectors.ts";

export interface ServiceEntitlementAuthority {
  /** Server-side check: merchant selected NABEEH, was approved and is activated. */
  assertNabeehEnabled(tenantId: string, externalStoreId: string): Promise<void>;
}

export type ConnectionUiState = "NOT_CONNECTED" | "CONNECTED" | "REVOKED";

export type ConnectionUiView = Readonly<{
  state: ConnectionUiState;
  connectionId: string | null;
  provider: "LAYLATY";
  externalStoreId: string;
}>;

function validId(value: string): void {
  if (!/^[a-z0-9][a-z0-9-]{2,79}$/.test(value)) {
    throw new ConnectorDenied("Invalid store ID");
  }
}

/**
 * The UX is one button. All security decisions stay in independent trusted
 * server-side authorities, never in a browser-supplied "approved" flag.
 */
export class NabeehQuickConnect {
  private readonly registry: ConnectorRegistry;
  private readonly entitlement: ServiceEntitlementAuthority;

  constructor(registry: ConnectorRegistry, entitlement: ServiceEntitlementAuthority) {
    this.registry = registry;
    this.entitlement = entitlement;
  }

  async assertCanConnect(input: { tenantId: string; actorId: string; externalStoreId: string }): Promise<void> {
    validId(input.externalStoreId);
    await this.registry.listForManagement(input);
    await this.entitlement.assertNabeehEnabled(input.tenantId, input.externalStoreId);
  }

  async status(input: {
    tenantId: string;
    actorId: string;
    externalStoreId: string;
  }): Promise<ConnectionUiView> {
    validId(input.externalStoreId);
    const records = await this.registry.list({
      tenantId: input.tenantId,
      actorId: input.actorId,
    });
    const match = records.find((r) => r.provider === "LAYLATY"
      && r.externalStoreId === input.externalStoreId);
    return Object.freeze({
      state: match ? (match.status === "ACTIVE" ? "CONNECTED" : "REVOKED") : "NOT_CONNECTED",
      connectionId: match?.id ?? null,
      provider: "LAYLATY",
      externalStoreId: input.externalStoreId,
    });
  }

  async connect(input: {
    tenantId: string;
    actorId: string;
    externalStoreId: string;
  }): Promise<ConnectionRecord> {
    validId(input.externalStoreId);
    // Enforces a true management permission even if the button is clicked twice.
    const records = await this.registry.listForManagement({
      tenantId: input.tenantId,
      actorId: input.actorId,
    });
    await this.entitlement.assertNabeehEnabled(input.tenantId, input.externalStoreId);
    const match = records.find((r) => r.provider === "LAYLATY"
      && r.externalStoreId === input.externalStoreId);
    if (match?.status === "ACTIVE") return match; // safely idempotent
    if (match?.status === "REVOKED") {
      throw new ConnectorDenied("Reconnection requires new verified authorization");
    }
    try {
      return await this.registry.connectLaylaty({
        tenantId: input.tenantId,
        actorId: input.actorId,
        externalStoreId: input.externalStoreId,
        connectionId: "link-" + randomUUID(),
      });
    } catch (error) {
      // Never conceal an authorization, consent, or provider failure.
      if (!(error instanceof ConnectorDenied) || error.message !== "Connection or store already reserved") {
        throw error;
      }
      // Concurrent legitimate double-click: fetch the already-created record,
      // but NEVER turn an unknown cross-tenant reservation into a success.
      const latest = await this.registry.listForManagement({
        tenantId: input.tenantId,
        actorId: input.actorId,
      });
      const existing = latest.find((r) => r.provider === "LAYLATY"
        && r.externalStoreId === input.externalStoreId && r.status === "ACTIVE");
      if (existing) return existing;
      throw error;
    }
  }

  async disconnect(input: {
    tenantId: string;
    actorId: string;
    externalStoreId: string;
  }): Promise<ConnectionRecord> {
    validId(input.externalStoreId);
    const records = await this.registry.listForManagement({
      tenantId: input.tenantId,
      actorId: input.actorId,
    });
    const match = records.find((r) => r.provider === "LAYLATY"
      && r.externalStoreId === input.externalStoreId && r.status === "ACTIVE");
    if (!match) throw new ConnectorDenied("No active connection to disconnect");
    return this.registry.revoke({
      tenantId: input.tenantId,
      actorId: input.actorId,
      connectionId: match.id,
    });
  }
}
