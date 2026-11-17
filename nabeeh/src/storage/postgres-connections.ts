/**
 * NABEEH independent PostgreSQL connector repository.
 *
 * This stores merchant link state in NABEEH's OWN database. It never queries
 * Laylaty SQL or accepts merchant approval booleans from a browser.
 */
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

  async install(ctx:PersistentContext,signedProof:string):Promise<PersistentConnection> {
    valid(ctx);
    if(typeof signedProof!=="string" || signedProof.length>6000)
      throw new ConnectorDenied("Missing signed installation proof");
    // Preflight authorization avoids consuming valid proof for unauthorized users.
    await this.db.withinTenant(ctx.tenantId,async tx=>assertMember(tx,ctx,true));
    // Trusted Laylaty proof is cryptographically bound to NABEEH tenant, actor,
    // store and consent. Nonce is consumed in the persistent NABEEH database.
    await this.verifier.verifyOnce(signedProof,ctx);
    return this.db.withinTenant(ctx.tenantId,async tx=>{
      await assertMember(tx,ctx,true);
      const inserted=await tx.query<PersistentConnection>(
        "INSERT INTO nabeeh_connector_installations "+
        "(tenant_id,provider,external_store_id,approved_at,consented_at) "+
        "VALUES ($1,'LAYLATY',$2,now(),now()) "+
        "ON CONFLICT (provider,external_store_id) DO NOTHING "+
        "RETURNING id,external_store_id,status",
        [ctx.tenantId,ctx.externalStoreId],
      );
      const record=inserted.rows[0];
      if(record){
        await tx.query(
          "INSERT INTO nabeeh_audit_events(tenant_id,actor_id,action,subject_id) "+
          "VALUES($1,$2,'connector.created',$3)",
          [ctx.tenantId,ctx.actorId,record.id],
        );
        return record;
      }
      const owned=await tx.query<PersistentConnection>(
        "SELECT id,external_store_id,status FROM nabeeh_connector_installations "+
        "WHERE tenant_id=$1 AND provider='LAYLATY' AND external_store_id=$2",
        [ctx.tenantId,ctx.externalStoreId],
      );
      if(owned.rows[0]?.status==="ACTIVE") return owned.rows[0];
      // Includes another tenant's store, or a previously revoked link.
      throw new ConnectorDenied("Store already reserved or revoked");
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
