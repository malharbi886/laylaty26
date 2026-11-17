/**
 * NABEEH's independent authentication boundary. Validates JWTs from a
 * NABEEH-controlled identity provider; Laylaty sessions are NEVER accepted.
 * This is a verifier, not yet a registration/login or identity service.
 */
import { createRemoteJWKSet, jwtVerify } from "jose";
import type { SessionIdentity, NabeehPrincipal } from "./server.ts";
import type { IncomingMessage } from "node:http";

const ID=/^[a-z0-9][a-z0-9-]{2,79}$/;
const UUID=/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/;

export class NabeehAuthenticationRejected extends Error {
  constructor(){super("Independent NABEEH authentication required");this.name="NabeehAuthenticationRejected";}
}
export type JwkProvider = Parameters<typeof jwtVerify>[1];

/**
 * A JWT tenant claim is only an input to NABEEH's own membership checks.
 * Database access MUST check user_id+tenant_id+active=true before any query.
 */
export class NabeehJwtIdentity implements SessionIdentity {
  private readonly issuer: string;
  private readonly audience: string;
  private readonly keyProvider: JwkProvider;

  constructor(input: {
    issuer: string; audience: string; keyProvider: JwkProvider;
  }) {
    if(!input.issuer || !input.audience || !input.keyProvider) throw new TypeError("OIDC identity configuration required");
    const issuer = new URL(input.issuer);
    if (issuer.protocol !== "https:" || issuer.username || issuer.password || issuer.hash || issuer.search) {
      throw new TypeError("HTTPS identity issuer required");
    }
    if(!/^[a-zA-Z0-9._:-]{3,160}$/.test(input.audience)) throw new TypeError("Invalid API audience");
    // Issuer comparison must preserve the provider's exact configured string.
    this.issuer=input.issuer;
    this.audience=input.audience;
    this.keyProvider=input.keyProvider;
  }

  async authenticate(req:IncomingMessage):Promise<NabeehPrincipal> {
    const authorization=req.headers.authorization;
    if(typeof authorization!=="string") throw new NabeehAuthenticationRejected();
    const match=/^Bearer ([A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+)$/.exec(authorization);
    if(!match || match[1].length>8192) throw new NabeehAuthenticationRejected();
    try {
      const {payload}=await jwtVerify(match[1],this.keyProvider,{
        issuer:this.issuer,audience:this.audience,
        algorithms:["RS256","ES256","EdDSA"],
        clockTolerance:"5s",
        maxTokenAge:"15m",
        requiredClaims:["sub","exp","iat"],
      });
      const tenant=payload.nabeeh_tenant_id;
      const subject=payload.sub;
      if(typeof tenant!=="string" || !UUID.test(tenant)
          || typeof subject!=="string" || !ID.test(subject)) {
        throw new NabeehAuthenticationRejected();
      }
      // Token claims alone do NOT convey "owner"/"admin" status.
      return Object.freeze({tenantId:tenant,actorId:subject});
    }catch{throw new NabeehAuthenticationRejected();}
  }
}

/**
 * Configure from NABEEH-owned trusted deployment settings. Same-origin HTTPS
 * avoids accidentally fetching attacker-controlled JWKS endpoints (SSRF).
 */
export function createNabeehRemoteJwtIdentity(input:{
  issuer:string;audience:string;jwksUrl:string;
}):NabeehJwtIdentity {
  const issuer=new URL(input.issuer);
  const jwks=new URL(input.jwksUrl);
  if (issuer.protocol!=="https:" || jwks.protocol!=="https:"
      || jwks.origin!==issuer.origin || jwks.username || jwks.password
      || jwks.hash || jwks.search) throw new TypeError("Trusted HTTPS JWKS endpoint required");
  return new NabeehJwtIdentity({
    issuer:input.issuer,audience:input.audience,
    keyProvider:createRemoteJWKSet(jwks,{timeoutDuration:3000,cooldownDuration:30000}),
  });
}
