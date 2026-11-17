import { answerFromSnapshot } from "../core/product-knowledge.ts";
/**
 * NABEEH independent PostgreSQL connector repository.
 *
 * This stores merchant link state in NABEEH's OWN database. It never queries
 * Laylaty SQL or accepts merchant approval booleans from a browser.
 */
import { createHash } from "node:crypto";
import { ProofRejected } from "../core/installation-proof.ts";
import { consumeInstallationNonce } from "./postgres-nonces.ts";
import { ConnectorDenied } from "../core/connectors.ts";
import { LaylatyInstallProofVerifier } from "../core/installation-proof.ts";
import { NabeehTenantDb } from "./postgres-tenant.ts";
import type { TenantTransaction } from "./postgres-tenant.ts";

const TENANT_UUID=/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/;
const STORE_ID=/^[a-z0-9][a-z0-9-]{2,79}$/;
const USER_ID=/^[a-z0-9][a-z0-9-]{2,79}$/;

export type PersistentConnection = Readonly<{
  id:string;
  external_store_id:string;
  status:"ACTIVE"|"REVOKED";
}>;
export class ReauthorizationRequired extends ConnectorDenied {}

export type PersistentContext = Readonly<{
  tenantId:string;actorId:string;externalStoreId:string;
}>;

function valid(ctx:PersistentContext):void {
  if (!TENANT_UUID.test(ctx.tenantId) ||
      !USER_ID.test(ctx.actorId) || !STORE_ID.test(ctx.externalStoreId)) {
    throw new ConnectorDenied("Invalid connection context");
  }
}
async function assertMember(tx:TenantTransaction,ctx:PersistentContext,manage:boolean):Promise<void> {
  const result=await tx.query<{role:string}>(
    "SELECT role FROM nabeeh_memberships WHERE tenant_id=$1 AND user_id=$2 AND active=true",
    [ctx.tenantId,ctx.actorId],
  );
  const role=result.rows[0]?.role;
  if (!role || (manage && role!=="owner" && role!=="admin")) {
    throw new ConnectorDenied("Merchant role denied");
  }
}

/**
 * Every operation checks real NABEEH memberships inside a tenant-local SQL
 * transaction. JWT/session identity MUST have been established beforehand.
 */
export class NabeehPgConnections {
  private readonly db:NabeehTenantDb;
  private readonly verifier:LaylatyInstallProofVerifier;
  constructor(db:NabeehTenantDb,verifier:LaylatyInstallProofVerifier) {
    this.db=db;this.verifier=verifier;
  }

  async status(ctx:PersistentContext):Promise<PersistentConnection|null> {
    valid(ctx);
    return this.db.withinTenant(ctx.tenantId,async tx=>{
      await assertMember(tx,ctx,false);
      const result=await tx.query<PersistentConnection>(
        "SELECT id, external_store_id, status FROM nabeeh_connector_installations "+
        "WHERE tenant_id=$1 AND provider='LAYLATY' AND external_store_id=$2",
        [ctx.tenantId,ctx.externalStoreId],
      );
      return result.rows[0]??null;
    });
  }

  async answerProduct(ctx: PersistentContext, sku: string) {
    valid(ctx);
    if (!/^[a-zA-Z0-9_-]{1,80}$/.test(sku)) throw new ConnectorDenied("Invalid product identifier");
    return this.db.withinTenant(ctx.tenantId, async tx => {
      await assertMember(tx, ctx, false);
      const result = await tx.query<{
        sku: string | null; name: string; price_halalas: string; stock: string;
        currency: string; source_observed_at: Date; source_version: string;
      }>(
        "SELECT p.sku,p.name,p.price_halalas,p.stock,p.currency,p.source_observed_at,p.source_version " +
        "FROM nabeeh_connector_installations c LEFT JOIN nabeeh_catalog_products p " +
        "ON (p.tenant_id,p.connection_id)=(c.tenant_id,c.id) AND p.sku=$3 " +
        "WHERE c.tenant_id=$1 AND c.provider='LAYLATY' AND c.external_store_id=$2 " +
        "AND c.status='ACTIVE' AND c.scopes @> ARRAY['catalog.read','stock.read']::text[]",
        [ctx.tenantId, ctx.externalStoreId, sku],
      );
      const row = result.rows[0];
      if (!row) throw new ConnectorDenied("Product access unavailable");
      const snapshot = row.sku === null ? null : {
        externalStoreId: ctx.externalStoreId, sku: row.sku, name: row.name,
        priceHalalas: Number(row.price_halalas), stock: Number(row.stock), currency: row.currency,
        updatedAtMs: row.source_observed_at.getTime(), sourceVersion: Number(row.source_version),
      };
      return answerFromSnapshot(snapshot, ctx.externalStoreId, sku, "NABEEH_CATALOG_SNAPSHOT");
    });
  }

  async install(ctx: PersistentContext, signedProof: string): Promise<PersistentConnection> {
    return (await this.installWithOutcome(ctx, signedProof)).connection;
  }

  async installWithOutcome(ctx: PersistentContext, signedProof: string): Promise<{
    connection: PersistentConnection;
    created: boolean;
  }> {
    valid(ctx);
    return this.db.withinTenant(ctx.tenantId, async tx => {
      await assertMember(tx, ctx, true);
      const claim = this.verifier.verifyClaim(signedProof, ctx);
      const digest = createHash("sha256").update(signedProof).digest("hex");
      if (!(await consumeInstallationNonce(tx, claim.iss, claim.nonce, claim.exp))) {
        const receipt = await tx.query<PersistentConnection>(
          "SELECT c.id,c.external_store_id,c.status FROM nabeeh_installation_receipts r " +
          "JOIN nabeeh_connector_installations c ON (c.tenant_id,c.id)=(r.tenant_id,r.connection_id) " +
          "WHERE r.tenant_id=$1 AND r.actor_id=$2 AND r.proof_digest=$3 " +
          "AND c.provider='LAYLATY' AND c.external_store_id=$4 AND r.expires_at > clock_timestamp()",
          [ctx.tenantId, ctx.actorId, digest, ctx.externalStoreId],
        );
        const previous = receipt.rows[0];
        if (!previous) throw new ProofRejected();
        if (previous.status !== "ACTIVE") throw new ReauthorizationRequired("Connection revoked");
        return {connection: previous, created: false};
      }

      const inserted = await tx.query<PersistentConnection>(
        "INSERT INTO nabeeh_connector_installations " +
        "(tenant_id,provider,external_store_id,approved_at,consented_at) " +
        "VALUES ($1,'LAYLATY',$2,now(),now()) " +
        "ON CONFLICT (provider,external_store_id) DO NOTHING " +
        "RETURNING id,external_store_id,status",
        [ctx.tenantId, ctx.externalStoreId],
      );
      const created = inserted.rows[0];
      let connection: PersistentConnection | undefined = created;
      if (created) {
        await tx.query(
          "INSERT INTO nabeeh_audit_events(tenant_id,actor_id,action,subject_id) " +
          "VALUES($1,$2,'connector.created',$3)",
          [ctx.tenantId, ctx.actorId, created.id],
        );
      } else {
        const owned = await tx.query<PersistentConnection>(
          "SELECT id,external_store_id,status FROM nabeeh_connector_installations " +
          "WHERE tenant_id=$1 AND provider='LAYLATY' AND external_store_id=$2",
          [ctx.tenantId, ctx.externalStoreId],
        );
        connection = owned.rows[0];
        if (!connection) throw new ConnectorDenied("Store unavailable");
        if (connection.status !== "ACTIVE") throw new ReauthorizationRequired("Connection revoked");
      }
      await tx.query(
        "INSERT INTO nabeeh_installation_receipts(tenant_id,actor_id,proof_digest,connection_id,expires_at) " +
        "VALUES($1,$2,$3,$4,to_timestamp($5))",
        [ctx.tenantId, ctx.actorId, digest, connection.id, claim.exp],
      );
      return {connection, created: Boolean(created)};
    });
  }

  async disconnect(ctx:PersistentContext):Promise<PersistentConnection> {
    valid(ctx);
    return this.db.withinTenant(ctx.tenantId,async tx=>{
      await assertMember(tx,ctx,true);
      const result=await tx.query<PersistentConnection>(
        "UPDATE nabeeh_connector_installations "+
        "SET status='REVOKED',revoked_at=now(),updated_at=now() "+
        "WHERE tenant_id=$1 AND provider='LAYLATY' AND external_store_id=$2 "+
        "AND status='ACTIVE' RETURNING id,external_store_id,status",
        [ctx.tenantId,ctx.externalStoreId],
      );
      const record=result.rows[0];
      if(!record) throw new ConnectorDenied("Active connection unavailable");
      await tx.query(
        "INSERT INTO nabeeh_audit_events(tenant_id,actor_id,action,subject_id) "+
        "VALUES($1,$2,'connector.revoked',$3)",
        [ctx.tenantId,ctx.actorId,record.id],
      );
      return record;
    });
  }
}
