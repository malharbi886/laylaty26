/**
 * NABEEH-owned PostgreSQL tenant transaction boundary (driver-independent).
 *
 * Real DB pool: use a vetted PostgreSQL driver with a NON-superuser role
 * lacking BYPASSRLS, separate from database/schema owner. Never connect
 * to Laylaty's database.
 */
export interface PgQueryResult<Row = Record<string, unknown>> {
  rows: Row[];
  rowCount?: number | null;
}
export interface PgClient {
  query<Row = Record<string, unknown>>(sql: string, values?: readonly unknown[]): Promise<PgQueryResult<Row>>;
  release(error?: Error): void;
}
export interface PgPool {
  connect(): Promise<PgClient>;
}
export class TenantStorageDenied extends Error {
  constructor() {super("Invalid NABEEH tenant context");this.name="TenantStorageDenied";}
}
const UUID=/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/;

export type TenantTransaction = Readonly<{
  /**
   * Safe SQL interface. The business layer must still parameterize all input;
   * this API does not grant tenant identity or bypass membership checks.
   */
  query<Row = Record<string, unknown>>(sql: string, values?: readonly unknown[]): Promise<PgQueryResult<Row>>;
}>;

/**
 * BEGIN -> SET LOCAL RLS tenant context -> work -> COMMIT or ROLLBACK.
 * Tenant UUID MUST come from already authenticated independent SaaS session.
 * It must not be supplied directly by HTTP clients.
 */
export class NabeehTenantDb {
  private readonly pool: PgPool;
  constructor(pool: PgPool) {this.pool=pool;}

  async withinTenant<T>(trustedTenantUuid: string, work: (tx: TenantTransaction) => Promise<T>): Promise<T> {
    if(typeof trustedTenantUuid!=="string"||!UUID.test(trustedTenantUuid)) throw new TenantStorageDenied();
    const client=await this.pool.connect();
    let began=false;
    let active=false;
    let discard: Error | undefined;
    try {
      await client.query("BEGIN");
      began=true;
      await client.query("SELECT pg_catalog.set_config('nabeeh.tenant_id', $1, true)",[trustedTenantUuid]);
      active=true;
      const tx: TenantTransaction=Object.freeze({
        query: <Row = Record<string, unknown>>(sql: string, values: readonly unknown[] = []) => {
          // Application passes parameterized SQL, untrusted values as bindings.
          // Do not pass this query adapter to an AI model or external caller.
          if(!active) throw new TenantStorageDenied();
          return client.query<Row>(sql,values);
        },
      });
      const result=await work(tx);
      active=false;
      await client.query("COMMIT");
      return result;
    } catch(error) {
      active=false;
      if(began) {
        try {await client.query("ROLLBACK");}
        catch { discard = new Error("NABEEH rollback failed"); }
      } else {
        discard = new Error("NABEEH transaction did not start");
      }
      throw error;
    } finally {
      active=false;
      client.release(discard);
    }
  }

  async listStoreConnections(trustedTenantUuid: string): Promise<Array<{
    id:string;external_store_id:string;status:string;
  }>> {
    return this.withinTenant(trustedTenantUuid,async tx=>{
      const result=await tx.query<{
        id:string;external_store_id:string;status:string;
      }>(
        "SELECT id, external_store_id, status FROM nabeeh_connector_installations WHERE tenant_id = $1 ORDER BY created_at DESC",
        [trustedTenantUuid],
      );
      return result.rows;
    });
  }
}
