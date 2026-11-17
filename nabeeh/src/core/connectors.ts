/**
 * NABEEH — independent, replaceable connector boundary (domain-only prototype).
 * No network, database, identity server, or live Laylaty access in this module.
 */
export type Provider = "LAYLATY";
export type Scope = "catalog.read" | "stock.read";
export type Permission = "integration.manage" | "integration.read";
export type Status = "ACTIVE" | "REVOKED";

export type ConnectionRecord = Readonly<{
  id: string;
  tenantId: string;
  provider: Provider;
  externalStoreId: string;
  status: Status;
  scopes: readonly Scope[];
}>;

export interface MembershipAuthority {
  /** Derive authorization from a trusted server-side session, never HTTP input roles. */
  authorize(tenantId: string, actorId: string, permission: Permission): Promise<void>;
}
export interface InstallationAuthority {
  /** Verify merchant ownership, admin approval AND explicit consent from trusted sources. */
  assertApprovedInstallation(
    tenantId: string,
    actorId: string,
    laylatyStoreId: string,
  ): Promise<void>;
}

export class ConnectorDenied extends Error {
  constructor(message: string) {
    super(message);
    this.name = "ConnectorDenied";
  }
}
function id(value: string): void {
  if (!/^[a-z0-9][a-z0-9-]{2,79}$/.test(value)) {
    throw new ConnectorDenied("Invalid identifier");
  }
}

function clone(record: ConnectionRecord): ConnectionRecord {
  return Object.freeze({ ...record, scopes: Object.freeze([...record.scopes]) });
}

/**
 * One source tenant may have multiple connections but an external store belongs
 * to exactly one tenant. Revoked bindings remain reserved until manual review.
 */
export class ConnectorRegistry {
  private readonly connections = new Map<string, ConnectionRecord>();
  private readonly externalBinding = new Map<string, string>();

  private readonly membership: MembershipAuthority;
  private readonly installation: InstallationAuthority;

  constructor(membership: MembershipAuthority, installation: InstallationAuthority) {
    this.membership = membership;
    this.installation = installation;
  }

  async connectLaylaty(input: {
    tenantId: string;
    actorId: string;
    connectionId: string;
    externalStoreId: string;
  }): Promise<ConnectionRecord> {
    await this.membership.authorize(input.tenantId, input.actorId, "integration.manage");
    for (const x of [input.tenantId, input.connectionId, input.externalStoreId]) id(x);
    // The caller does not get to supply an "approved" boolean.
    await this.installation.assertApprovedInstallation(
      input.tenantId,
      input.actorId,
      input.externalStoreId,
    );
    const storeKey = `LAYLATY:${input.externalStoreId}`;
    if (this.connections.has(input.connectionId) || this.externalBinding.has(storeKey)) {
      throw new ConnectorDenied("Connection or store already reserved");
    }
    const record: ConnectionRecord = Object.freeze({
      id: input.connectionId,
      tenantId: input.tenantId,
      provider: "LAYLATY",
      externalStoreId: input.externalStoreId,
      status: "ACTIVE",
      scopes: Object.freeze(["catalog.read", "stock.read"] as Scope[]),
    });
    this.connections.set(input.connectionId, record);
    this.externalBinding.set(storeKey, input.connectionId);
    return clone(record);
  }

  async requireScope(input: {
    tenantId: string;
    actorId: string;
    connectionId: string;
    scope: Scope | string;
  }): Promise<ConnectionRecord> {
    await this.membership.authorize(input.tenantId, input.actorId, "integration.read");
    const record = this.connections.get(input.connectionId);
    if (!record || record.tenantId !== input.tenantId || record.status !== "ACTIVE") {
      throw new ConnectorDenied("Connection unavailable");
    }
    if (!record.scopes.includes(input.scope as Scope)) {
      throw new ConnectorDenied("Scope unavailable");
    }
    return clone(record);
  }

  async list(input: { tenantId: string; actorId: string }): Promise<ConnectionRecord[]> {
    await this.membership.authorize(input.tenantId, input.actorId, "integration.read");
    return [...this.connections.values()]
      .filter((record) => record.tenantId === input.tenantId)
      .map(clone);
  }

  /** A one-click action must require management rights even on repeated clicks. */
  async listForManagement(input: { tenantId: string; actorId: string }): Promise<ConnectionRecord[]> {
    await this.membership.authorize(input.tenantId, input.actorId, "integration.manage");
    return [...this.connections.values()]
      .filter((record) => record.tenantId === input.tenantId)
      .map(clone);
  }

  async revoke(input: {
    tenantId: string;
    actorId: string;
    connectionId: string;
  }): Promise<ConnectionRecord> {
    await this.membership.authorize(input.tenantId, input.actorId, "integration.manage");
    const old = this.connections.get(input.connectionId);
    if (!old || old.tenantId !== input.tenantId || old.status !== "ACTIVE") {
      throw new ConnectorDenied("Connection unavailable");
    }
    const revoked: ConnectionRecord = Object.freeze({ ...old, status: "REVOKED" });
    this.connections.set(input.connectionId, revoked);
    return clone(revoked);
  }
}
