import test from "node:test";
import assert from "node:assert/strict";
import { NabeehTenantDb, TenantStorageDenied } from "../src/storage/postgres-tenant.ts";

const ROSE="11111111-1111-4111-8111-111111111111";
const CAKE="22222222-2222-4222-8222-222222222222";
function fixture({failSql}={}) {
  const events=[];
  const clients=[];
  const pool={
    async connect() {
      const id=clients.length+1;
      const client={
        async query(sql,values=[]) {
          events.push({id,sql,values});
          if(failSql===sql) throw new Error("Simulated database error");
          if(sql.includes("FROM nabeeh_connector_installations")) {
            return {rows:[{id:"test-connection",external_store_id:"test-store",status:"ACTIVE"}]};
          }
          return {rows:[]};
        },
        release(error){events.push({id,sql:"RELEASE",values:[],error});},
      };
      clients.push(client);
      return client;
    },
  };
  return {db:new NabeehTenantDb(pool),events,clients};
}
test("sets transaction-local RLS context before tenant queries and commits",async()=>{
  const {db,events}=fixture();
  const result=await db.listStoreConnections(ROSE);
  assert.equal(result[0].external_store_id,"test-store");
  assert.deepEqual(events.map(e=>e.sql),[
    "BEGIN",
    "SELECT pg_catalog.set_config('nabeeh.tenant_id', $1, true)",
    "SELECT id, external_store_id, status FROM nabeeh_connector_installations WHERE tenant_id = $1 ORDER BY created_at DESC",
    "COMMIT","RELEASE",
  ]);
  assert.deepEqual(events[1].values,[ROSE]);
  assert.deepEqual(events[2].values,[ROSE]);
});
test("fails closed for arbitrary IDs without acquiring a DB connection",async()=>{
  const {db,events}=fixture();
  for(const id of ["tenant-rose","",ROSE+"'; DROP TABLE x",null,"AAAAAAAA-AAAA-4AAA-8AAA-AAAAAAAAAAAA"]) {
    await assert.rejects(db.listStoreConnections(id),TenantStorageDenied);
  }
  assert.equal(events.length,0);
});
test("rolls back and releases connection on query failures",async()=>{
  const {db,events}=fixture({failSql:"SELECT broken"});
  await assert.rejects(db.withinTenant(ROSE,tx=>tx.query("SELECT broken")),/Simulated/);
  assert.deepEqual(events.map(e=>e.sql),[
    "BEGIN",
    "SELECT pg_catalog.set_config('nabeeh.tenant_id', $1, true)",
    "SELECT broken","ROLLBACK","RELEASE",
  ]);
});
test("rolls back after handler exception and never commits",async()=>{
  const {db,events}=fixture();
  await assert.rejects(db.withinTenant(ROSE,async()=>{
    throw new Error("Failure in business logic");
  }),/Failure/);
  assert.equal(events.some(e=>e.sql==="COMMIT"),false);
  assert.equal(events.some(e=>e.sql==="ROLLBACK"),true);
  assert.equal(events.at(-1).sql,"RELEASE");
});
test("denies use of any escaped transaction after completion",async()=>{
  const {db,events}=fixture();
  let escaped;
  await db.withinTenant(ROSE,async tx=>{
    escaped=tx;
    await tx.query("SELECT during");
  });
  const count=events.length;
  assert.throws(()=>escaped.query("SELECT after"),TenantStorageDenied);
  assert.equal(events.length,count);
});
test("separate tenants receive separate transaction-scoped bindings",async()=>{
  const {db,events}=fixture();
  await Promise.all([
    db.listStoreConnections(ROSE),
    db.listStoreConnections(CAKE),
  ]);
  const binds=events.filter(e=>e.sql.includes("set_config"));
  assert.equal(binds.length,2);
  assert.deepEqual(binds.map(e=>e.values[0]).sort(),[ROSE,CAKE].sort());
  assert.notEqual(binds[0].id,binds[1].id);
});
test("failed COMMIT attempts rollback and releases connection",async()=>{
  const {db,events}=fixture({failSql:"COMMIT"});
  await assert.rejects(db.withinTenant(ROSE,async()=>42),/Simulated/);
  assert.deepEqual(events.slice(-3).map(e=>e.sql),["COMMIT","ROLLBACK","RELEASE"]);
});

test("discards the connection when rollback fails", async () => {
  const { db, events } = fixture({failSql:"ROLLBACK"});
  await assert.rejects(db.withinTenant(ROSE, async () => {
    throw new Error("original failure");
  }), /original failure/);
  assert.match(events.at(-1).error.message, /rollback failed/);
});
