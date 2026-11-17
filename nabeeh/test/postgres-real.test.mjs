/**
 * REAL PostgreSQL integration tests. Test runner bootstraps an EPHEMERAL
 * CI-ONLY database (NABEEH_TEST_POSTGRES=1); never invoke against Laylaty.
 */
import test from "node:test";
import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import { generateKeyPairSync } from "node:crypto";
import pg from "pg";
import { once } from "node:events";
import { createLocalJWKSet, exportJWK, generateKeyPair, SignJWT } from "jose";
import { NabeehJwtIdentity } from "../src/api/jwt-identity.ts";
import { createNabeehPersistentApi } from "../src/api/persistent-server.ts";
import { NabeehTenantDb } from "../src/storage/postgres-tenant.ts";
import { CatalogSyncUnavailable, FollowUpAlreadyClosed, NabeehPgConnections } from "../src/storage/postgres-connections.ts";
import { PgSingleUseNonceStore } from "../src/storage/postgres-nonces.ts";
import {
  LaylatyInstallProofVerifier,
  issueSyntheticLaylatyProof,
  ProofRejected,
} from "../src/core/installation-proof.ts";
import { ConnectorDenied } from "../src/core/connectors.ts";

const ROSE="aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa";
const CAKE="bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb";
const ID_ROSE="cccccccc-cccc-4ccc-8ccc-cccccccccccc";
const ID_CAKE="dddddddd-dddd-4ddd-8ddd-dddddddddddd";

test("REAL isolated PostgreSQL tenant storage and signed one-click installation",
  {skip:process.env.NABEEH_TEST_POSTGRES!=="1"},
  async t=>{
    // Requires an isolated CI database. A real live hostname is explicitly rejected.
    if(process.env.PGHOST!=="127.0.0.1" || process.env.PGDATABASE!=="nabeeh_ci") {
      throw new Error("Only disposable local nabeeh_ci databases are accepted");
    }
    const admin=new pg.Pool({
      host:process.env.PGHOST,port:Number(process.env.PGPORT??5432),
      database:process.env.PGDATABASE,user:"postgres",
      password:process.env.PGPASSWORD,
    });
    const app=new pg.Pool({
      host:process.env.PGHOST,port:Number(process.env.PGPORT??5432),
      database:process.env.PGDATABASE,user:"nabeeh_ci_app",
      password:"temporary-ci-app-only",
    });
    t.after(async()=>{await app.end();await admin.end();});

    // All roles and migrations below belong only to the disposable database.
    for (const file of ["0001_independent_core.sql", "0002_installation_receipts.sql", "0003_conversation_turns.sql", "0004_follow_up_replies.sql"]) {
      await admin.query(await readFile(new URL("../database/"+file,import.meta.url),"utf8"));
    }
    await admin.query("CREATE ROLE nabeeh_runtime NOLOGIN NOSUPERUSER NOBYPASSRLS");
    await admin.query("CREATE ROLE nabeeh_ci_app LOGIN PASSWORD 'temporary-ci-app-only'");
    await admin.query("GRANT nabeeh_runtime TO nabeeh_ci_app");
    await admin.query("GRANT CONNECT ON DATABASE nabeeh_ci TO nabeeh_ci_app");
    await admin.query(await readFile(new URL("../database/runtime-grants.sql",import.meta.url),"utf8"));

    await admin.query(`INSERT INTO nabeeh_organizations(id,display_name) VALUES
      ($1,'شركة الورد التجريبية'),($2,'شركة الحلويات التجريبية')`,[ROSE,CAKE]);
    await admin.query(`INSERT INTO nabeeh_memberships(tenant_id,user_id,role) VALUES
      ($1,'owner-rose','owner'),($1,'viewer-rose','viewer'),
      ($2,'owner-cake','owner')`,[ROSE,CAKE]);
    await admin.query(`INSERT INTO nabeeh_connector_installations
      (id,tenant_id,provider,external_store_id,approved_at,consented_at)
      VALUES ($1,$2,'LAYLATY','store-cake',now(),now())`,[ID_CAKE,CAKE]);
    await admin.query(`INSERT INTO nabeeh_catalog_products
      (tenant_id,connection_id,sku,name,price_halalas,currency,stock,source_version,source_observed_at)
      VALUES($1,$2,'cake-01','كعكة تجريبية',9900,'SAR',6,1,now())`,[CAKE,ID_CAKE]);

    const db=new NabeehTenantDb(app);
    const keys=generateKeyPairSync("ed25519");
    const verifier=new LaylatyInstallProofVerifier(
      keys.publicKey.export({format:"pem",type:"spki"}),
      new PgSingleUseNonceStore(app),
    );
    const repo=new NabeehPgConnections(db,verifier);
    const rose={tenantId:ROSE,actorId:"owner-rose",externalStoreId:"store-rose"};
    const cake={tenantId:CAKE,actorId:"owner-cake",externalStoreId:"store-rose"};
    const proof=ctx=>issueSyntheticLaylatyProof({
      privateKey:keys.privateKey,nowSeconds:Math.floor(Date.now()/1000),
      ...ctx,
    });

    await t.test("DB role is neither superuser nor BYPASSRLS",async()=>{
      const result=await admin.query(
        "SELECT rolsuper,rolbypassrls FROM pg_roles WHERE rolname='nabeeh_ci_app'");
      assert.deepEqual(result.rows[0],{rolsuper:false,rolbypassrls:false});
    });
    await t.test("no active tenant context reveals zero organization/store records",async()=>{
      const client=await app.connect();
      try {
        assert.equal((await client.query("SELECT count(*)::int AS n FROM nabeeh_organizations")).rows[0].n,0);
        assert.equal((await client.query("SELECT count(*)::int AS n FROM nabeeh_connector_installations")).rows[0].n,0);
      }finally{client.release();}
    });
    await t.test("tenant-local queries cannot read another company's products or stores",async()=>{
      const roseRows=await db.listStoreConnections(ROSE);
      const cakeRows=await db.listStoreConnections(CAKE);
      assert.equal(roseRows.length,0);
      assert.equal(cakeRows.length,1);
      assert.equal(cakeRows[0].external_store_id,"store-cake");
      const cross=await db.withinTenant(ROSE,tx=>tx.query(
        "SELECT sku FROM nabeeh_catalog_products WHERE tenant_id=$1",[CAKE]));
      assert.equal(cross.rows.length,0);
      const own=await db.withinTenant(CAKE,tx=>tx.query(
        "SELECT sku,price_halalas FROM nabeeh_catalog_products WHERE tenant_id=$1",[CAKE]));
      assert.equal(own.rows.length,1);
      assert.equal(String(own.rows[0].price_halalas),"9900");
    });
    await t.test("persistent catalog requires membership, both scopes and an active connection",async()=>{
      const ctx={tenantId:CAKE,actorId:"owner-cake",externalStoreId:"store-cake"};
      const answer=await repo.answerProduct(ctx,"cake-01");
      assert.equal(answer.source,"NABEEH_CATALOG_SNAPSHOT");
      assert.match(answer.text,/99\.00/);
      await assert.rejects(repo.answerProduct({...ctx,actorId:"owner-rose"},"cake-01"),ConnectorDenied);
      await assert.rejects(repo.answerProduct({...rose,externalStoreId:"store-cake"},"cake-01"),ConnectorDenied);
      assert.equal((await repo.answerProduct(ctx,"missing")).outcome,"HUMAN_HANDOFF");
      await admin.query("UPDATE nabeeh_connector_installations SET scopes=ARRAY['catalog.read'] WHERE id=$1",[ID_CAKE]);
      try {
        await assert.rejects(repo.answerProduct(ctx,"cake-01"),ConnectorDenied);
      } finally {
        await admin.query("UPDATE nabeeh_connector_installations SET scopes=DEFAULT WHERE id=$1",[ID_CAKE]);
      }
    });
    await t.test("conversation persists answers and one follow-up per scoped request",async()=>{
      const ctx={tenantId:CAKE,actorId:"owner-cake",externalStoreId:"store-cake"};
      const answer=await repo.ask(ctx,"aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaa11","كم سعر الكعكة التجريبية؟");
      assert.equal(answer.outcome,"ANSWERED");
      assert.match(answer.reply,/99\.00/);
      const requestId="aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaa12";
      const question="أحتاج مساعدة في الإرجاع";
      const [first,second]=await Promise.all([repo.ask(ctx,requestId,question),repo.ask(ctx,requestId,question)]);
      assert.equal(first.outcome,"HUMAN_HANDOFF");
      assert.equal(first.id,second.id);
      await assert.rejects(repo.ask(ctx,requestId,"سؤال مختلف"),ConnectorDenied);
      assert.deepEqual((await repo.conversation(ctx,true)).map(turn=>turn.id),[first.id]);
      assert.equal((await repo.conversation(ctx)).length,2);
      assert.deepEqual(await repo.conversation({...rose,externalStoreId:"store-cake"},true),[]);
      await assert.rejects(repo.ask({...ctx,actorId:"owner-rose"},requestId,question),ConnectorDenied);
      await assert.rejects(repo.conversation({...rose,actorId:"viewer-rose"},true),ConnectorDenied);
    });
    await t.test("staff closure is tenant-bound, write-once, and visible to the question author",async()=>{
      const owner={tenantId:CAKE,actorId:"owner-cake",externalStoreId:"store-cake"};
      const turn=await repo.ask(owner,"aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaa13","أحتاج متابعة من الموظف");
      const agent={...owner,actorId:"agent-cake"};
      await admin.query("INSERT INTO nabeeh_memberships(tenant_id,user_id,role) VALUES($1,$2,'agent')",[CAKE,agent.actorId]);
      await assert.rejects(repo.closeFollowUp({...rose,externalStoreId:owner.externalStoreId},turn.id,"رد"),ConnectorDenied);
      await assert.rejects(repo.closeFollowUp({...rose,actorId:"viewer-rose"},turn.id,"رد"),ConnectorDenied);
      await assert.rejects(repo.closeFollowUp(agent,turn.id,"  "),ConnectorDenied);
      const messages=["سنتابع طلبك اليوم","سنتواصل معك غدًا"];
      const staff=[agent,owner];
      const results=await Promise.allSettled(staff.map((actor,index)=>repo.closeFollowUp(actor,turn.id,messages[index])));
      const winnerIndex=results.findIndex(result=>result.status==="fulfilled");
      const loserIndex=1-winnerIndex;
      const winner=results[winnerIndex];
      assert.ok(results[loserIndex].reason instanceof FollowUpAlreadyClosed);
      assert.deepEqual(await repo.closeFollowUp(staff[winnerIndex],turn.id,winner.value.staff_reply),winner.value);
      await assert.rejects(repo.closeFollowUp(staff[loserIndex],turn.id,winner.value.staff_reply),FollowUpAlreadyClosed);
      const visible=(await repo.conversation(owner)).find(result=>result.id===turn.id);
      assert.equal(visible.staff_reply,winner.value.staff_reply);
      assert.ok(visible.closed_at);
      assert.deepEqual(await repo.conversation(agent),[]);
      const answered=(await repo.conversation(owner)).find(result=>result.outcome==="ANSWERED");
      await assert.rejects(repo.closeFollowUp(agent,answered.id,"رد"),ConnectorDenied);
    });
    await t.test("catalog sync enforces store binding, versions and revocation",async()=>{
      const ctx={...rose,externalStoreId:"store-sync"};
      await repo.install(ctx,proof(ctx));
      let calls=0;
      let snapshot={
        externalStoreId:ctx.externalStoreId,sku:"sync-01",name:"باقة اختبار",currency:"SAR",
        priceHalalas:10900,stock:3,sourceVersion:2,updatedAtMs:Date.now(),
      };
      const source={async fetchApprovedProduct(connection){
        calls++;
        assert.equal(connection.tenantId,ROSE);
        return snapshot;
      }};
      await assert.rejects(repo.syncProduct({...ctx,actorId:"viewer-rose"},"sync-01",source),ConnectorDenied);
      await assert.rejects(repo.syncProduct({...ctx,tenantId:CAKE,actorId:"owner-cake"},"sync-01",source),ConnectorDenied);
      assert.equal(calls,0);
      const outcomes=await Promise.all([repo.syncProduct(ctx,"sync-01",source),repo.syncProduct(ctx,"sync-01",source)]);
      assert.equal(outcomes.filter(result=>result.updated).length,1);
      snapshot={...snapshot,sourceVersion:1,priceHalalas:999};
      assert.deepEqual(await repo.syncProduct(ctx,"sync-01",source),{updated:false});
      snapshot={...snapshot,sourceVersion:3,updatedAtMs:snapshot.updatedAtMs-1000};
      assert.deepEqual(await repo.syncProduct(ctx,"sync-01",source),{updated:false});
      snapshot={...snapshot,externalStoreId:"store-cake"};
      await assert.rejects(repo.syncProduct(ctx,"sync-01",source),CatalogSyncUnavailable);
      assert.match((await repo.answerProduct(ctx,"sync-01")).text,/109\.00/);

      const started=Promise.withResolvers();
      const paused=Promise.withResolvers();
      const pending=repo.syncProduct(ctx,"sync-01",{fetchApprovedProduct(){
        started.resolve();
        return paused.promise;
      }});
      await started.promise;
      await repo.disconnect(ctx);
      paused.resolve({...snapshot,externalStoreId:ctx.externalStoreId,sourceVersion:4,updatedAtMs:Date.now()});
      await assert.rejects(pending,ConnectorDenied);
      await assert.rejects(repo.syncProduct(ctx,"sync-01",source),ConnectorDenied);
    });
    await t.test("verified proof provisions a persistent store link and audit entry",async()=>{
      assert.equal(await repo.status(rose),null);
      const result=await repo.install(rose,proof(rose));
      assert.equal(result.status,"ACTIVE");
      assert.equal(result.external_store_id,"store-rose");
      assert.equal((await repo.status(rose)).id,result.id);
      const audit=await admin.query(
        "SELECT action FROM nabeeh_audit_events WHERE tenant_id=$1 AND subject_id=$2",[ROSE,result.id]);
      assert.deepEqual(audit.rows.map(r=>r.action),["connector.created"]);
    });
    await t.test("failed audit append rolls back both the binding and proof consumption",async()=>{
      const ctx={...rose,externalStoreId:"store-rollback"};
      const token=proof(ctx);
      await admin.query("REVOKE INSERT ON nabeeh_audit_events FROM nabeeh_runtime");
      try {
        await assert.rejects(repo.install(ctx,token),{code:"42501"});
      } finally {
        await admin.query("GRANT INSERT ON nabeeh_audit_events TO nabeeh_runtime");
      }
      assert.equal(await repo.status(ctx),null);
      const outcomes=await Promise.all([
        repo.installWithOutcome(ctx,token),
        new NabeehPgConnections(db,verifier).installWithOutcome(ctx,token),
      ]);
      assert.equal(outcomes.filter(result=>result.created).length,1);
      assert.equal(outcomes[0].connection.id,outcomes[1].connection.id);
      const crossReceipts=await db.withinTenant(CAKE,tx=>tx.query(
        "SELECT connection_id FROM nabeeh_installation_receipts WHERE tenant_id=$1",[ROSE],
      ));
      assert.deepEqual(crossReceipts.rows,[]);
    });
    await t.test("proof replay fails across API instances and a new verifier",async()=>{
      const token=proof({tenantId:CAKE,actorId:"owner-cake",externalStoreId:"store-second"});
      const verification1=new LaylatyInstallProofVerifier(
        keys.publicKey.export({format:"pem",type:"spki"}),
        new PgSingleUseNonceStore(app),
      );
      const verification2=new LaylatyInstallProofVerifier(
        keys.publicKey.export({format:"pem",type:"spki"}),
        new PgSingleUseNonceStore(app),
      );
      await verification1.verifyOnce(token,{
        tenantId:CAKE,actorId:"owner-cake",externalStoreId:"store-second",
      });
      await assert.rejects(verification2.verifyOnce(token,{
        tenantId:CAKE,actorId:"owner-cake",externalStoreId:"store-second",
      }),ProofRejected);
    });
    await t.test("other tenant cannot even infer linked store, nor take it over",async()=>{
      assert.equal(await repo.status(cake),null);
      await assert.rejects(repo.install(cake,proof(cake)),ConnectorDenied);
      assert.equal(await repo.status(cake),null);
    });
    await t.test("viewer may view state but cannot install or disconnect",async()=>{
      const viewer={...rose,actorId:"viewer-rose"};
      assert.equal((await repo.status(viewer)).status,"ACTIVE");
      await assert.rejects(repo.install(viewer,proof(viewer)),ConnectorDenied);
      await assert.rejects(repo.disconnect(viewer),ConnectorDenied);
    });
    await t.test("revocation persists; replay and silent reconnection fail closed",async()=>{
      const revoked=await repo.disconnect(rose);
      assert.equal(revoked.status,"REVOKED");
      await assert.rejects(repo.answerProduct(rose,"featured-01"),ConnectorDenied);
      assert.equal((await repo.status(rose)).status,"REVOKED");
      await assert.rejects(repo.install(rose,proof(rose)),ConnectorDenied);
      const audit=await admin.query("SELECT action FROM nabeeh_audit_events WHERE tenant_id=$1 AND subject_id=$2 ORDER BY created_at",[ROSE,revoked.id]);
      assert.deepEqual(audit.rows.map(r=>r.action),["connector.created","connector.revoked"]);
    });
    await t.test("catalog writes require tenant context and cannot change ownership",async()=>{
      const client=await app.connect();
      try {
        const update=await client.query("UPDATE nabeeh_catalog_products SET stock=999 WHERE tenant_id=$1",[CAKE]);
        assert.equal(update.rowCount,0);
        await assert.rejects(
          client.query("UPDATE nabeeh_catalog_products SET tenant_id=$1",[CAKE]),
          /permission denied/i,
        );
        const noTenant=await client.query("SELECT count(*)::int AS n FROM nabeeh_catalog_products");
        assert.equal(noTenant.rows[0].n,0);
      }finally{client.release();}
    });
    await t.test("unique external store ownership enforced by real database constraint",async()=>{
      await assert.rejects(
        admin.query(`INSERT INTO nabeeh_connector_installations
          (tenant_id,provider,external_store_id,approved_at,consented_at)
          VALUES ($1,'LAYLATY','store-cake',now(),now())`,[ROSE]),
        e=>e?.code==="23505",
      );
    });

    await t.test("JWT-protected HTTP calls use persistent NABEEH database, not Laylaty sessions",async()=>{
      const issuer="https://identity.nabeeh.example";
      const {privateKey:jwtPrivateKey,publicKey:jwtPublicKey}=await generateKeyPair("RS256");
      const publicJwk={
        ...await exportJWK(jwtPublicKey),kid:"nabeeh-http-test",alg:"RS256",use:"sig",
      };
      const identity=new NabeehJwtIdentity({
        issuer,audience:"nabeeh-api",keyProvider:createLocalJWKSet({keys:[publicJwk]}),
      });
      const api=createNabeehPersistentApi({identity,connections:repo});
      api.listen(0,"127.0.0.1");
      await once(api,"listening");
      const address=api.address();
      assert.ok(address && typeof address!=="string");
      const base=`http://127.0.0.1:${address.port}`;
      async function signedAccess(tenantId,actorId){
        return new SignJWT({nabeeh_tenant_id:tenantId})
          .setProtectedHeader({alg:"RS256",kid:"nabeeh-http-test"})
          .setIssuer(issuer).setAudience("nabeeh-api")
          .setSubject(actorId).setIssuedAt().setExpirationTime("5m")
          .sign(jwtPrivateKey);
      }
      async function call(method,path,token,body){
        return fetch(base+path,{
          method,headers:{
            ...(token?{Authorization:"Bearer "+token}:{}),
            ...(body!==undefined?{"Content-Type":"application/json"}:{}),
          },...(body!==undefined?{body:JSON.stringify(body)}:{}),
        });
      }
      try{
        const roseAccess=await signedAccess(ROSE,"owner-rose");
        const cakeAccess=await signedAccess(CAKE,"owner-cake");
        const viewerAccess=await signedAccess(ROSE,"viewer-rose");
        let res=await call("GET","/v1/laylaty/connections/store-bouquet",roseAccess);
        assert.equal(res.status,200);
        assert.equal((await res.json()).state,"NOT_CONNECTED");
        res=await call("GET","/v1/laylaty/connections/store-bouquet",null);
        assert.equal(res.status,401);
        const fresh={tenantId:ROSE,actorId:"owner-rose",externalStoreId:"store-bouquet"};
        const installBody={
          tenantId:CAKE,actorId:"owner-cake",
          externalStoreId:fresh.externalStoreId,installationProof:proof(fresh),
        };
        res=await call("POST","/v1/laylaty/connections",roseAccess,installBody);
        assert.equal(res.status,201);
        const record=await res.json();
        assert.equal(record.state,"CONNECTED");
        res=await call("POST","/v1/laylaty/connections",roseAccess,installBody);
        assert.equal(res.status,200);
        assert.deepEqual(await res.json(),record);
        assert.equal((await (await call("GET",
          "/v1/laylaty/connections/store-bouquet",roseAccess)).json()).state,"CONNECTED");
        const outsider=await call("GET","/v1/laylaty/connections/store-bouquet",cakeAccess);
        assert.equal((await outsider.json()).state,"NOT_CONNECTED");
        res=await call("POST","/v1/laylaty/connections",cakeAccess,installBody);
        assert.equal(res.status,403);
        res=await call("DELETE","/v1/laylaty/connections/store-bouquet",viewerAccess);
        assert.equal(res.status,403);
        res=await call("DELETE","/v1/laylaty/connections/store-bouquet",roseAccess);
        assert.equal(res.status,200);
        assert.equal((await res.json()).state,"REVOKED");
        res=await call("POST","/v1/laylaty/connections",roseAccess,installBody);
        assert.equal(res.status,409);
        assert.equal((await (await call("GET",
          "/v1/laylaty/connections/store-bouquet",roseAccess)).json()).state,"REVOKED");
      }finally{
        api.closeAllConnections();
        await new Promise(resolve=>api.close(resolve));
      }
    });
  },
);
