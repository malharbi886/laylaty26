/**
 * Persistent single-use nonce storage in a NABEEH-owned database.
 */
import { createHash } from "node:crypto";
import type { PgPool, TenantTransaction } from "./postgres-tenant.ts";
import type { SingleUseNonceStore } from "../core/installation-proof.ts";

export async function consumeInstallationNonce(
  tx: TenantTransaction, issuer: string, nonce: string, expiresAt: number,
): Promise<boolean> {
  if (issuer !== "LAYLATY" || !/^[a-zA-Z0-9-]{16,100}$/.test(nonce)
      || !Number.isSafeInteger(expiresAt) || expiresAt <= 0) return false;
  const digest = createHash("sha256").update(issuer + ":" + nonce).digest("hex");
  const result = await tx.query(
    "INSERT INTO nabeeh_installation_nonces (nonce_digest, issuer, audience, expires_at, consumed_at) "+
    "SELECT $1, $2, 'NABEEH', to_timestamp($3), clock_timestamp() WHERE to_timestamp($3) > clock_timestamp() "+
    "ON CONFLICT (nonce_digest) DO NOTHING RETURNING nonce_digest",
    [digest, issuer, expiresAt],
  );
  return result.rows.length === 1;
}

export class PgSingleUseNonceStore implements SingleUseNonceStore {
  private readonly pool: PgPool;

  constructor(pool: PgPool) { this.pool = pool; }

  async consume(issuer: string, nonce: string, expiresAt: number): Promise<boolean> {
    const client = await this.pool.connect();
    try {
      return await consumeInstallationNonce(client, issuer, nonce, expiresAt);
    } finally {
      client.release();
    }
  }
}
