import test from "node:test";
import assert from "node:assert/strict";
import { once } from "node:events";
import { createNabeehPersistentApi } from "../src/api/persistent-server.ts";
import { TenantStorageDenied } from "../src/storage/postgres-tenant.ts";
import { TokenBucketRateLimiter } from "../src/api/rate-limit.ts";

const ROSE="aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa";
async function start(connections,rateLimit){
  const api=createNabeehPersistentApi({
    identity:{async authenticate(){return {tenantId:ROSE,actorId:"owner-rose"};}},
    connections,rateLimit,
  });
  api.listen(0,"127.0.0.1");
  await once(api,"listening");
  const base=`http://127.0.0.1:${api.address().port}`;
  return {base,close:async()=>{api.closeAllConnections();await new Promise(r=>api.close(r));}};
}
test("tenant storage denial maps to 403 with a generic body, not 500",async()=>{
  const s=await start({async status(){throw new TenantStorageDenied();}});
  try{
    const r=await fetch(s.base+"/v1/laylaty/connections/store-rose");
    assert.equal(r.status,403);
    const body=await r.text();
    assert.deepEqual(JSON.parse(body),{error:"NOT_AUTHORIZED"});
    assert.ok(!body.includes("tenant context"));
  }finally{await s.close();}
});
test("unexpected storage errors stay generic 500",async()=>{
  const s=await start({async status(){throw new Error("db password=secret leaked?");}});
  try{
    const r=await fetch(s.base+"/v1/laylaty/connections/store-rose");
    assert.equal(r.status,500);
    assert.deepEqual(await r.json(),{error:"INTERNAL_ERROR"});
  }finally{await s.close();}
});
test("persistent API rate limits per IP+route",async()=>{
  const s=await start({async status(){return null;}},{capacity:2,refillPerSecond:0.01});
  try{
    assert.equal((await fetch(s.base+"/v1/laylaty/connections/store-a")).status,200);
    assert.equal((await fetch(s.base+"/v1/laylaty/connections/store-b")).status,200);
    const r=await fetch(s.base+"/v1/laylaty/connections/store-c");
    assert.equal(r.status,429);
    assert.ok(r.headers.get("retry-after"));
  }finally{await s.close();}
});
test("token bucket refills over time and bounds tracked keys",()=>{
  let now=0;
  const limiter=new TokenBucketRateLimiter({capacity:1,refillPerSecond:1,maxBuckets:2,clock:()=>now});
  assert.equal(limiter.take("a"),0);
  assert.equal(limiter.take("a"),1);
  now+=1000;
  assert.equal(limiter.take("a"),0);
  limiter.take("b");limiter.take("c"); // evicts least recently used "a"
  assert.equal(limiter.take("a"),0);
  assert.throws(()=>new TokenBucketRateLimiter({capacity:0}),TypeError);
});
