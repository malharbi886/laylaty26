import test from "node:test";
import assert from "node:assert/strict";
import {
  createLocalJWKSet, exportJWK, generateKeyPair, SignJWT,
} from "jose";
import {
  NabeehJwtIdentity, NabeehAuthenticationRejected,
  createNabeehRemoteJwtIdentity,
} from "../src/api/jwt-identity.ts";

const issuer="https://identity.nabeeh.example";
const audience="nabeeh-api";
const rose="aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa";
const cake="bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb";

async function setup() {
  const {privateKey,publicKey}=await generateKeyPair("RS256");
  const jwk={...await exportJWK(publicKey),alg:"RS256",use:"sig",kid:"nabeeh-test-key"};
  const identity=new NabeehJwtIdentity({
    issuer,audience,keyProvider:createLocalJWKSet({keys:[jwk]}),
  });
  async function token(overrides={}) {
    const now=Math.floor(Date.now()/1000);
    const values={
      tenantId:rose,subject:"owner-rose",
      issuer,audience,issuedAt:now,expiresAt:now+300,
      ...overrides,
    };
    return new SignJWT({nabeeh_tenant_id:values.tenantId, role:"owner"})
      .setProtectedHeader({alg:"RS256",kid:"nabeeh-test-key",typ:"JWT"})
      .setIssuer(values.issuer).setAudience(values.audience)
      .setSubject(values.subject).setIssuedAt(values.issuedAt)
      .setExpirationTime(values.expiresAt).sign(privateKey);
  }
  function req(tokenString) {
    return {headers:{authorization:tokenString?("Bearer "+tokenString):undefined}};
  }
  return {identity,token,req};
}

test("verifies independently signed NABEEH JWT and extracts tenant+user only",async()=>{
  const {identity,token,req}=await setup();
  const principal=await identity.authenticate(req(await token()));
  assert.deepEqual(principal,{tenantId:rose,actorId:"owner-rose"});
  assert.equal(Object.hasOwn(principal,"role"),false);
  assert.equal(Object.isFrozen(principal),true);
});

test("rejects missing authorization, opaque tokens, cookies and forged signatures",async()=>{
  const {identity,token,req}=await setup();
  await assert.rejects(identity.authenticate(req(null)),NabeehAuthenticationRejected);
  await assert.rejects(identity.authenticate({headers:{cookie:"session=abc"}}),NabeehAuthenticationRejected);
  await assert.rejects(identity.authenticate(req("anything")),NabeehAuthenticationRejected);
  const good=await token();
  await assert.rejects(identity.authenticate(req(good+"x")),NabeehAuthenticationRejected);
});

test("rejects wrong issuer, wrong audience and expired access tokens",async()=>{
  const {identity,token,req}=await setup();
  const now=Math.floor(Date.now()/1000);
  for(const values of [
    {issuer:"https://identity.other.example"},
    {audience:"laylaty-api"},
    {issuedAt:now-7200,expiresAt:now-7100},
    {issuedAt:now-3600,expiresAt:now+300},
  ]) {
    await assert.rejects(identity.authenticate(req(await token(values))),NabeehAuthenticationRejected);
  }
});

test("rejects tenant claim outside NABEEH UUID namespace",async()=>{
  const {identity,token,req}=await setup();
  for(const tenantId of ["tenant-rose","../escape","","AAAAAAAA-AAAA-4AAA-8AAA-AAAAAAAAAAAA"]){
    await assert.rejects(identity.authenticate(req(await token({tenantId}))),NabeehAuthenticationRejected);
  }
});

test("rejects invalid subject and never derives authorization from a JWT role claim",async()=>{
  const {identity,token,req}=await setup();
  await assert.rejects(identity.authenticate(req(await token({subject:"../../admin"}))),NabeehAuthenticationRejected);
  const principal=await identity.authenticate(req(await token({tenantId:cake,subject:"owner-cake"})));
  assert.equal(principal.tenantId,cake);
  assert.equal(principal.actorId,"owner-cake");
  assert.equal(Object.hasOwn(principal,"role"),false);
});

test("requires exact trusted HTTPS issuer and a same-origin JWKS location",async()=>{
  assert.throws(()=>createNabeehRemoteJwtIdentity({
    issuer:"http://identity.nabeeh.example",audience,jwksUrl:"https://identity.nabeeh.example/.well-known/jwks.json",
  }),TypeError);
  assert.throws(()=>createNabeehRemoteJwtIdentity({
    issuer,jwksUrl:"https://attacker.example/keys",audience,
  }),TypeError);
  assert.throws(()=>createNabeehRemoteJwtIdentity({
    issuer,audience,jwksUrl:"http://127.0.0.1:3000/keys",
  }),TypeError);
  // This only constructs a trusted verifier, no live JWKS network call.
  const identity=createNabeehRemoteJwtIdentity({
    issuer,audience,jwksUrl:"https://identity.nabeeh.example/.well-known/jwks.json",
  });
  assert.ok(identity instanceof NabeehJwtIdentity);
});
