import test from "node:test";
import assert from "node:assert/strict";
import { generateKeyPairSync, sign } from "node:crypto";
import {
  LaylatyInstallProofVerifier, DemoMemoryNonceStore, ProofRejected,
  issueSyntheticLaylatyProof,
} from "../src/core/installation-proof.ts";

import { VerifiedInstallationGrants } from "../src/core/verified-grants.ts";

const now = 1794950000;
const { privateKey, publicKey } = generateKeyPairSync("ed25519");
const publicPem = publicKey.export({ type: "spki", format: "pem" });
const context = {
  tenantId: "tenant-rose",
  actorId: "owner-rose",
  externalStoreId: "store-rose",
};
function issue(overrides = {}) {
  return issueSyntheticLaylatyProof({privateKey, ...context, nowSeconds: now, ...overrides});
}
function verifier(clock = () => now, store = new DemoMemoryNonceStore()) {
  return new LaylatyInstallProofVerifier(publicPem, store, clock);
}
test("accepts approved, explicit-consent and short-lived issuer proof exactly once", async () => {
  const check = verifier();
  const token = issue();
  const signed = await check.verifyOnce(token, context);
  assert.equal(signed.iss, "LAYLATY");
  assert.equal(signed.aud, "NABEEH");
  assert.equal(signed.approved, true);
  assert.equal(signed.consented, true);
  await assert.rejects(check.verifyOnce(token, context), ProofRejected);
});
test("rejects expired and future-dated assertions", async () => {
  await assert.rejects(verifier(() => now + 121).verifyOnce(issue(),context),ProofRejected);
  await assert.rejects(verifier(() => now - 30).verifyOnce(issue(),context),ProofRejected);
});
test("rejects cross-tenant, cross-owner and cross-store proof reuse", async () => {
  for (const changed of [
    {tenantId:"tenant-cake"}, {actorId:"owner-cake"}, {externalStoreId:"store-other"},
  ]) await assert.rejects(verifier().verifyOnce(issue(), {...context,...changed}),ProofRejected);
});
test("rejects body or signature tampering", async () => {
  const token=issue();
  const [prefix,payload,sig]=token.split(".");
  const parsed=JSON.parse(Buffer.from(payload,"base64url").toString());
  parsed.approved=false;
  const altered=Buffer.from(JSON.stringify(parsed)).toString("base64url");
  await assert.rejects(verifier().verifyOnce([prefix,altered,sig].join("."),context),ProofRejected);
  const corrupt=sig.slice(0,-1)+(sig.at(-1)==="A"?"B":"A");
  await assert.rejects(verifier().verifyOnce([prefix,payload,corrupt].join("."),context),ProofRejected);
});
test("rejects signed approval when NABEEH service was not separately activated", async () => {
  const [prefix, payload] = issue().split(".");
  const claim = JSON.parse(Buffer.from(payload, "base64url").toString("utf8"));
  claim.service_enabled = false;
  const replacement = Buffer.from(JSON.stringify(claim)).toString("base64url");
  const signature = sign(null, Buffer.from(prefix + "." + replacement), privateKey).toString("base64url");
  await assert.rejects(verifier().verifyOnce(
    [prefix, replacement, signature].join("."), context,
  ), ProofRejected);
});

test("rejects wrong issuer key even when signed correctly", async () => {
  const keys=generateKeyPairSync("ed25519");
  const stranger=issueSyntheticLaylatyProof({privateKey:keys.privateKey,...context,nowSeconds:now});
  await assert.rejects(verifier().verifyOnce(stranger,context),ProofRejected);
});
test("rejects malformed tokens and invalid identities", async () => {
  for (const token of ["","foo","a.b.c","nabeeh-laylaty-v1.xx.x","x".repeat(7000)]) {
    await assert.rejects(verifier().verifyOnce(token,context),ProofRejected);
  }
  await assert.rejects(verifier().verifyOnce(issue(),{...context,tenantId:"../bad"}),ProofRejected);
});
test("two concurrent proof uses have exactly one winner", async () => {
  const token=issue();
  const check=verifier();
  const results=await Promise.allSettled([
    check.verifyOnce(token,context),check.verifyOnce(token,context),
  ]);
  assert.equal(results.filter(r=>r.status==="fulfilled").length,1);
  assert.equal(results.filter(r=>r.status==="rejected").length,1);
});

test("an in-memory grant cannot outlive its signed approval", async () => {
  let timestamp = (now + 119) * 1000;
  const grants = new VerifiedInstallationGrants(verifier(() => Math.floor(timestamp / 1000)), () => timestamp);
  await grants.acceptProof(issue(), context);
  timestamp += 1000;
  await assert.rejects(
    grants.assertApprovedInstallation(context.tenantId, context.actorId, context.externalStoreId),
    /new trusted Laylaty authorization/,
  );
});
