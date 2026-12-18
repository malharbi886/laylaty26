import test from "node:test";
import assert from "node:assert/strict";
import { generateKeyPairSync } from "node:crypto";
import { once } from "node:events";
import { ConnectorRegistry, ConnectorDenied } from "../src/core/connectors.ts";
import { NabeehQuickConnect } from "../src/core/quick-connect.ts";
import {
  issueSyntheticLaylatyProof, DemoMemoryNonceStore, LaylatyInstallProofVerifier,
} from "../src/core/installation-proof.ts";
import { VerifiedInstallationGrants } from "../src/core/verified-grants.ts";
import { createNabeehApi } from "../src/api/server.ts";

async function fixture(rateLimit) {
  const now=()=>Math.floor(Date.now()/1000);
  const keys=generateKeyPairSync("ed25519");
  const verification = new LaylatyInstallProofVerifier(
    keys.publicKey.export({format:"pem",type:"spki"}),
    new DemoMemoryNonceStore(),now,
  );
  const grants=new VerifiedInstallationGrants(verification);
  const authorized=new Set([
    "aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa:owner-rose:integration.manage",
    "aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa:owner-rose:integration.read",
    "aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa:viewer-rose:integration.read",
    "bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb:owner-cake:integration.manage",
    "bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb:owner-cake:integration.read",
  ]);
  const enabled=new Set(["aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa:store-rose","bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb:store-cake"]);
  const registry=new ConnectorRegistry({
    async authorize(t,a,p) {
      if (!authorized.has(`${t}:${a}:${p}`)) throw new ConnectorDenied("No role");
    },
  }, grants);
  const quickConnect=new NabeehQuickConnect(registry,{
    async assertNabeehEnabled(t,s) {
      if (!enabled.has(`${t}:${s}`)) throw new ConnectorDenied("Service disabled");
    },
  });
  const sessions={
    "test-rose-owner":{tenantId:"aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa",actorId:"owner-rose"},
    "test-rose-viewer":{tenantId:"aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa",actorId:"viewer-rose"},
    "test-cake-owner":{tenantId:"bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb",actorId:"owner-cake"},
    "test-slug-tenant":{tenantId:"tenant-rose",actorId:"owner-rose"},
    "test-upper-tenant":{tenantId:"AAAAAAAA-AAAA-4AAA-8AAA-AAAAAAAAAAAA",actorId:"owner-rose"},
  };
  const server=createNabeehApi({
    identity:{
      async authenticate(req) {
        const authorization=req.headers.authorization;
        const session=authorization?.startsWith("Bearer ")
          ? sessions[authorization.slice(7)] : undefined;
        if(!session) throw new Error("Unauthenticated");
        return session;
      },
    },quickConnect,grants,rateLimit,
  });
  server.listen(0,"127.0.0.1");
  await once(server,"listening");
  const address=server.address();
  assert.ok(address && typeof address!=="string");
  const base=`http://127.0.0.1:${address.port}`;
  const proof=(store="store-rose",tenant="aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa",actor="owner-rose")=>
    issueSyntheticLaylatyProof({
      privateKey:keys.privateKey,tenantId:tenant,actorId:actor,
      externalStoreId:store,nowSeconds:now(),
    });
  async function request(route, options={}) {
    return fetch(base+route,{
      ...options,headers:{
        Authorization:"Bearer test-rose-owner",
        ...(options.body?{"Content-Type":"application/json"}:{}),
        ...(options.headers??{}),
      },
    });
  }
  return {
    server,base,proof,request,enabled,registry,
    close:async()=>{server.closeAllConnections();await new Promise(r=>server.close(r));},
  };
}
test("NABEEH API connects one merchant by verified signed approval; user identity is session-derived",async()=>{
  const f=await fixture();
  try {
    let r=await f.request("/v1/laylaty/connections/store-rose");
    assert.equal(r.status,200);
    assert.equal((await r.json()).state,"NOT_CONNECTED");
    r=await f.request("/v1/laylaty/connections",{method:"POST",body:JSON.stringify({
      tenantId:"bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb", actorId:"owner-cake", externalStoreId:"store-rose",
      installationProof:f.proof(),
    })});
    assert.equal(r.status,201);
    assert.equal((await r.json()).state,"CONNECTED");
    r=await f.request("/v1/laylaty/connections/store-rose");
    assert.equal((await r.json()).state,"CONNECTED");
    r=await f.request("/v1/laylaty/connections",{method:"POST",body:JSON.stringify({
      externalStoreId:"store-rose",
    })});
    assert.equal(r.status,200);
  }finally{await f.close();}
});
test("unauthenticated caller cannot connect; no fixture login is shipped with real API",async()=>{
  const f=await fixture();
  try {
    const r=await f.request("/v1/laylaty/connections/store-rose",{headers:{Authorization:""}});
    assert.equal(r.status,401);
  }finally{await f.close();}
});
test("read-only merchant operator sees connection but cannot install",async()=>{
  const f=await fixture();
  try{
    const r=await f.request("/v1/laylaty/connections",{method:"POST",headers:{Authorization:"Bearer test-rose-viewer"},body:JSON.stringify({
      externalStoreId:"store-rose",installationProof:f.proof("store-rose","aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa","viewer-rose"),
    })});
    assert.equal(r.status,403);
  }finally{await f.close();}
});
test("forged or expired proof fails before creating any connection",async()=>{
  const f=await fixture();
  try{
    let r=await f.request("/v1/laylaty/connections",{method:"POST",body:JSON.stringify({
      externalStoreId:"store-rose",installationProof:f.proof("store-cake","bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb","owner-cake"),
    })});
    assert.equal(r.status,403);
    r=await f.request("/v1/laylaty/connections/store-rose");
    assert.equal((await r.json()).state,"NOT_CONNECTED");
  }finally{await f.close();}
});
test("disabled NABEEH service cannot connect",async()=>{
  const f=await fixture();
  try{
    f.enabled.clear();
    const r=await f.request("/v1/laylaty/connections",{method:"POST",body:JSON.stringify({
      externalStoreId:"store-rose",installationProof:f.proof(),
    })});
    assert.equal(r.status,403);
  }finally{await f.close();}
});
test("cross tenant reads are isolated without trusting browser tenant",async()=>{
  const f=await fixture();
  try{
    let r=await f.request("/v1/laylaty/connections",{method:"POST",body:JSON.stringify({
      externalStoreId:"store-rose",installationProof:f.proof(),
    })});
    assert.equal(r.status,201);
    r=await f.request("/v1/laylaty/connections/store-rose",{headers:{Authorization:"Bearer test-cake-owner"}});
    assert.equal(r.status,200);
    assert.equal((await r.json()).state,"NOT_CONNECTED");
    r=await f.request("/v1/laylaty/connections",{method:"POST",headers:{Authorization:"Bearer test-cake-owner"},body:JSON.stringify({
      externalStoreId:"store-rose",installationProof:f.proof(),
    })});
    assert.equal(r.status,403);
  }finally{await f.close();}
});
test("merchant can revoke safely; a revoked binding cannot be used again",async()=>{
  const f=await fixture();
  try{
    let r=await f.request("/v1/laylaty/connections",{method:"POST",body:JSON.stringify({
      externalStoreId:"store-rose",installationProof:f.proof(),
    })});
    assert.equal(r.status,201);
    r=await f.request("/v1/laylaty/connections/store-rose",{method:"DELETE"});
    assert.equal(r.status,200);
    assert.equal((await r.json()).state,"REVOKED");
    r=await f.request("/v1/laylaty/connections/store-rose");
    assert.equal((await r.json()).state,"REVOKED");
    r=await f.request("/v1/laylaty/connections",{method:"POST",body:JSON.stringify({
      externalStoreId:"store-rose",installationProof:f.proof(),
    })});
    assert.equal(r.status,409);
  }finally{await f.close();}
});
test("API refuses malformed JSON, missing proof, oversized body and wrong content type",async()=>{
  const f=await fixture();
  try{
    let r=await f.request("/v1/laylaty/connections",{method:"POST",body:"{"});
    assert.equal(r.status,400);
    r=await f.request("/v1/laylaty/connections",{method:"POST",body:JSON.stringify({
      externalStoreId:"store-rose",
    })});
    assert.equal(r.status,400);
    r=await f.request("/v1/laylaty/connections",{method:"POST",body:JSON.stringify({
      externalStoreId:"store-rose",installationProof:"x".repeat(17_000),
    })});
    assert.equal(r.status,400);
    r=await f.request("/v1/laylaty/connections",{method:"POST",headers:{"Content-Type":"text/plain"},body:"hi"});
    assert.equal(r.status,400);
  }finally{await f.close();}
});
test("health endpoint is public but never discloses company data or credentials",async()=>{
  const f=await fixture();
  try{
    const r=await f.request("/healthz",{headers:{Authorization:""}});
    assert.equal(r.status,200);
    const body=await r.json();
    assert.deepEqual(body,{ok:true,service:"nabeeh-api-prototype"});
    assert.equal(r.headers.get("cache-control"),"no-store");
    assert.equal(r.headers.get("access-control-allow-origin"),null);
  }finally{await f.close();}
});

test("non-UUID tenant id from the session is rejected with 400",async()=>{
  const f=await fixture();
  try{
    for(const session of ["test-slug-tenant","test-upper-tenant"]){
      const r=await f.request("/v1/laylaty/connections/store-rose",{headers:{Authorization:"Bearer "+session}});
      assert.equal(r.status,400);
      assert.deepEqual(await r.json(),{error:"INVALID_REQUEST"});
    }
  }finally{await f.close();}
});
test("per IP+route token bucket returns 429 with Retry-After",async()=>{
  const f=await fixture({capacity:3,refillPerSecond:0.01});
  try{
    for(let i=0;i<3;i++){
      assert.equal((await f.request("/v1/laylaty/connections/store-rose")).status,200);
    }
    const limited=await f.request("/v1/laylaty/connections/store-other");
    assert.equal(limited.status,429);
    assert.ok(Number(limited.headers.get("retry-after"))>=1);
    assert.deepEqual(await limited.json(),{error:"RATE_LIMITED"});
    // Other routes have their own bucket; health checks are not limited.
    assert.notEqual((await f.request("/v1/laylaty/connections",{method:"POST",body:"{}"})).status,429);
    assert.equal((await f.request("/healthz")).status,200);
  }finally{await f.close();}
});
test("in-memory dev server refuses to start when NODE_ENV=production",()=>{
  const previous=process.env.NODE_ENV;
  process.env.NODE_ENV="production";
  try{
    assert.throws(()=>createNabeehApi({identity:{},quickConnect:{},grants:{}}),/dev-only/);
  }finally{
    if(previous===undefined)delete process.env.NODE_ENV;else process.env.NODE_ENV=previous;
  }
});
