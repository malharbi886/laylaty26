/**
 * Production-shaped, persistent single-use nonce storage in a NABEEH-owned DB.
 * Supply a limited-privilege service pool. No tenant or Laylaty database access.
 */
import { createHash } from "node:crypto";
import type { PgPool } from "./postgres-tenant.ts";
import type { SingleUseNonceStore } from "../core/installation-proof.ts";

export class PgSingleUseNonceStore implements SingleUseNonceStore {
  private readonly pool: PgPool;
  constructor(pool: PgPool) { this.pool=pool; }

  async consume(issuer: string, nonce: string, expiresAt: number): Promise<boolean> {
    if (issuer !== "LAYLATY" || !/^[a-zA-Z0-9-]{16,100}$/.test(nonce)
      || !Number.isSafeInteger(expiresAt) || expiresAt <= 0) return false;
    // Never persist original single-use bearer values; store a SHA-256 digest.
    const digest=createHash("sha256").update(issuer + ":" + nonce).digest("hex");
    const client=await this.pool.connect();
    try {
      // Unique constraint on digest is the atomic replay lock across processes.
      // Ensure the proof is still unexpired according to the DATABASE clock.
      const result=await client.query(
        "INSERT INTO nabeeh_installation_nonces (nonce_digest, issuer, audience, expires_at, consumed_at) "+
        "SELECT $1, $2, 'NABEEH', to_timestamp($3), now() WHERE to_timestamp($3) > now() "+
        "ON CONFLICT (nonce_digest) DO NOTHING RETURNING nonce_digest",
        [digest,issuer,expiresAt],
      );
      return result.rows.length===1;
    } finally {
      client.release();
    }
  }
}
