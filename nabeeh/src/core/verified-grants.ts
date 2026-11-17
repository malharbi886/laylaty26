/**
 * Short-lived verified grants for a NABEEH-owned API.
 * All approval comes from a verified Laylaty Ed25519 assertion, never a client flag.
 * In-memory ONLY. Real deployments require a transactionally consumed durable
 * nonce/grant design with separately authenticated Laylaty identity mapping.
 */
import { ConnectorDenied } from "./connectors.ts";
import type { InstallationAuthority } from "./connectors.ts";
import type { InstallContext } from "./installation-proof.ts";
import { LaylatyInstallProofVerifier } from "./installation-proof.ts";

export class VerifiedInstallationGrants implements InstallationAuthority {
  private readonly verifier: LaylatyInstallProofVerifier;
  private readonly grantExpiry = new Map<string, number>();
  private readonly clock: () => number;

  constructor(verifier: LaylatyInstallProofVerifier, clock: () => number = () => Date.now()) {
    this.verifier = verifier;
    this.clock = clock;
  }

  private key(ctx: InstallContext): string {
    return JSON.stringify([ctx.tenantId, ctx.actorId, ctx.externalStoreId]);
  }

  /** Consume verified single-use proof; create a narrowly scoped, short-lived grant. */
  async acceptProof(token: string, ctx: InstallContext): Promise<void> {
    const claim = await this.verifier.verifyOnce(token, ctx);
    const key = this.key(ctx);
    // A grant lives for only 10 seconds and cannot outlive its signed approval.
    this.grantExpiry.set(key, Math.min(claim.exp * 1000, this.clock() + 10_000));
  }

  async assertApprovedInstallation(tenantId: string, actorId: string, storeId: string): Promise<void> {
    const key = this.key({tenantId, actorId, externalStoreId:storeId});
    const expiry = this.grantExpiry.get(key);
    // Delete first: a grant must never be accepted twice.
    this.grantExpiry.delete(key);
    if (expiry === undefined || expiry <= this.clock()) {
      throw new ConnectorDenied("A new trusted Laylaty authorization is required");
    }
  }
}
