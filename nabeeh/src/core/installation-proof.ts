/**
 * NABEEH independent SaaS: verification of a short-lived Laylaty installation
 * statement. PROTOTYPE: use a real tenant-bound, durable nonce store in production.
 * Do not ship Laylaty's issuer private key inside NABEEH.
 */
import { createPublicKey, sign, verify, randomUUID } from "node:crypto";
import type { KeyObject } from "node:crypto";

export class ProofRejected extends Error {
  constructor() { super("Installation proof rejected"); this.name = "ProofRejected"; }
}
export type InstallClaim = Readonly<{
  iss: "LAYLATY";
  aud: "NABEEH";
  tenant: string;
  actor: string;
  store: string;
  approved: true;
  consented: true;
  service_enabled: true;
  scopes: readonly ["catalog.read", "stock.read"];
  iat: number;
  exp: number;
  nonce: string;
}>;
export type InstallContext = Readonly<{ tenantId: string; actorId: string; externalStoreId: string }>;

function validId(id: unknown): id is string {
  return typeof id === "string" && /^[a-z0-9][a-z0-9-]{2,79}$/.test(id);
}
function fromBase64Url(value: string): Buffer {
  if (!/^[a-zA-Z0-9_-]+$/.test(value) || value.length > 4096) throw new ProofRejected();
  const decoded = Buffer.from(value, "base64url");
  if (decoded.toString("base64url") !== value) throw new ProofRejected();
  return decoded;
}

/** This helper represents the OUTSIDE Laylaty issuer, for tests only. */
export function issueSyntheticLaylatyProof(input: {
  privateKey: KeyObject;
  tenantId: string;
  actorId: string;
  externalStoreId: string;
  nowSeconds: number;
  nonce?: string;
}): string {
  if (![input.tenantId, input.actorId, input.externalStoreId].every(validId)
      || !Number.isSafeInteger(input.nowSeconds) || input.nowSeconds <= 0) throw new ProofRejected();
  const claim: InstallClaim = {
    iss: "LAYLATY", aud: "NABEEH",
    tenant: input.tenantId, actor: input.actorId, store: input.externalStoreId,
    approved: true, consented: true, service_enabled: true, scopes: ["catalog.read", "stock.read"],
    iat: input.nowSeconds, exp: input.nowSeconds + 120,
    nonce: input.nonce ?? randomUUID(),
  };
  const payload = Buffer.from(JSON.stringify(claim), "utf8").toString("base64url");
  const signedInput = "nabeeh-laylaty-v1." + payload;
  const signature = sign(null, Buffer.from(signedInput), input.privateKey).toString("base64url");
  return signedInput + "." + signature;
}

/** Atomically consume a nonce in a database in production. */
export interface SingleUseNonceStore {
  consume(issuer: string, nonce: string, expiresAt: number): Promise<boolean>;
}
export class DemoMemoryNonceStore implements SingleUseNonceStore {
  private readonly used = new Set<string>();
  async consume(issuer: string, nonce: string): Promise<boolean> {
    const key = issuer + ":" + nonce;
    if (this.used.has(key)) return false;
    this.used.add(key);
    return true;
  }
}
export class LaylatyInstallProofVerifier {
  private readonly key: KeyObject;
  private readonly nonces: SingleUseNonceStore;
  private readonly clock: () => number;
  constructor(publicKeyPem: string, nonces: SingleUseNonceStore, clock: () => number = () => Math.floor(Date.now()/1000)) {
    const key = createPublicKey(publicKeyPem);
    if (key.asymmetricKeyType !== "ed25519") throw new ProofRejected();
    this.key = key;
    this.nonces = nonces;
    this.clock = clock;
  }
  verifyClaim(token: string, context: InstallContext): InstallClaim {
    if (typeof token !== "string" || token.length > 6000
        || !validId(context.tenantId) || !validId(context.actorId) || !validId(context.externalStoreId)) {
      throw new ProofRejected();
    }
    const parts = token.split(".");
    if (parts.length !== 3 || parts[0] !== "nabeeh-laylaty-v1") throw new ProofRejected();
    const [prefix, payload, sig] = parts;
    const signature = fromBase64Url(sig);
    if (signature.length !== 64 || !verify(null, Buffer.from(prefix + "." + payload), this.key, signature)) {
      throw new ProofRejected();
    }
    let claim: unknown;
    try { claim = JSON.parse(fromBase64Url(payload).toString("utf8")); }
    catch { throw new ProofRejected(); }
    if (!claim || typeof claim !== "object" || Array.isArray(claim)) throw new ProofRejected();
    const p = claim as Record<string, unknown>;
    const t = this.clock();
    if (p.iss !== "LAYLATY" || p.aud !== "NABEEH"
        || p.tenant !== context.tenantId || p.actor !== context.actorId
        || p.store !== context.externalStoreId
        || p.approved !== true || p.consented !== true || p.service_enabled !== true
        || !Array.isArray(p.scopes) || p.scopes.length !== 2
        || p.scopes[0] !== "catalog.read" || p.scopes[1] !== "stock.read"
        || !Number.isSafeInteger(p.iat) || !Number.isSafeInteger(p.exp)
        || (p.iat as number) > t + 15 || (p.iat as number) < t - 135
        || (p.exp as number) <= t || (p.exp as number) <= (p.iat as number)
        || (p.exp as number) - (p.iat as number) > 120
        || !validId(p.tenant) || !validId(p.actor) || !validId(p.store)
        || typeof p.nonce !== "string" || !/^[a-zA-Z0-9-]{16,100}$/.test(p.nonce)) {
      throw new ProofRejected();
    }
    return p as InstallClaim;
  }

  async verifyOnce(token: string, context: InstallContext): Promise<InstallClaim> {
    const claim = this.verifyClaim(token, context);
    if (!(await this.nonces.consume(claim.iss, claim.nonce, claim.exp))) throw new ProofRejected();
    return claim;
  }
}
