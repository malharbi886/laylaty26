/**
 * NABEEH staging API adapter.
 *
 * This is an injectable HTTP handler, NOT a runnable production server.
 * It deliberately ships with NO fake login, NO default user, NO issuer key,
 * NO database connection, and NO public listener. A secure independent
 * identity/session verifier and persistence must be supplied by the host.
 */
import { createServer } from "node:http";
import type { IncomingMessage, Server, ServerResponse } from "node:http";
import { ConnectorDenied } from "../core/connectors.ts";
import { ProofRejected } from "../core/installation-proof.ts";
import type { NabeehQuickConnect } from "../core/quick-connect.ts";
import type { VerifiedInstallationGrants } from "../core/verified-grants.ts";

export type NabeehPrincipal = Readonly<{ tenantId: string; actorId: string }>;
export interface SessionIdentity {
  /** Validate an independently authenticated NABEEH session or access token. */
  authenticate(req: IncomingMessage): Promise<NabeehPrincipal>;
}

export interface NabeehApiDeps {
  identity: SessionIdentity;
  quickConnect: NabeehQuickConnect;
  grants: VerifiedInstallationGrants;
}
function respond(res: ServerResponse, code: number, data: unknown): void {
  res.writeHead(code, {
    "Content-Type": "application/json; charset=utf-8",
    "Cache-Control": "no-store",
    "X-Content-Type-Options": "nosniff",
    "Content-Security-Policy": "default-src 'none'",
  });
  res.end(JSON.stringify(data));
}
async function readJson(req: IncomingMessage): Promise<Record<string, unknown>> {
  if (req.headers["content-type"]?.split(";")[0]?.trim() !== "application/json") {
    throw new ClientInputError("Expected application/json");
  }
  let bytes=0; const chunks: Buffer[]=[];
  for await (const chunk of req) {
    const data=Buffer.isBuffer(chunk)?chunk:Buffer.from(chunk);
    bytes += data.length;
    if (bytes > 16_384) throw new ClientInputError("Request body too large");
    chunks.push(data);
  }
  let parsed: unknown;
  try { parsed=JSON.parse(Buffer.concat(chunks).toString("utf8")); }
  catch { throw new ClientInputError("Malformed JSON"); }
  if (!parsed || typeof parsed !== "object" || Array.isArray(parsed)) {
    throw new ClientInputError("Expected an object");
  }
  return parsed as Record<string, unknown>;
}
class ClientInputError extends Error {}
class SessionRejected extends Error {}
function validatePrincipal(p: NabeehPrincipal): NabeehPrincipal {
  const id=/^[a-z0-9][a-z0-9-]{2,79}$/;
  if (!p || typeof p.tenantId !== "string" || !id.test(p.tenantId)
       || typeof p.actorId !== "string" || !id.test(p.actorId)) throw new SessionRejected();
  return p;
}
function storeId(path: string): string | null {
  const match=/^\/v1\/laylaty\/connections\/([a-z0-9][a-z0-9-]{2,79})$/.exec(path);
  return match?.[1] ?? null;
}

/** No cross-origin access is enabled: wire a trusted, CSRF-protected UI gateway. */
export function createNabeehApi(deps: NabeehApiDeps): Server {
  if (!deps?.identity || !deps?.quickConnect || !deps?.grants) {
    throw new TypeError("Trusted dependencies are required");
  }
  return createServer(async (req,res) => {
    try {
      const url = new URL(req.url ?? "/", "http://nabeeh.internal");
      if (url.pathname === "/healthz" && req.method === "GET") {
        respond(res,200,{ok:true,service:"nabeeh-api-prototype"});return;
      }
      if (url.search || url.hash || url.pathname.includes("%")) {
        throw new ClientInputError("Unsupported URL");
      }
      const isCreate=url.pathname==="/v1/laylaty/connections" && req.method==="POST";
      const requestedStore=storeId(url.pathname);
      const isStatus=requestedStore && req.method==="GET";
      const isDelete=requestedStore && req.method==="DELETE";
      if (!isCreate && !isStatus && !isDelete) {respond(res,404,{error:"NOT_FOUND"});return;}
      // Identity is resolved from trusted server session, NOT from JSON/query.
      let principal: NabeehPrincipal;
      try { principal=validatePrincipal(await deps.identity.authenticate(req)); }
      catch { throw new SessionRejected(); }
      if (isStatus) {
        const state=await deps.quickConnect.status({
          ...principal,externalStoreId:requestedStore,
        });
        // API domain uses actorId; identity object contains no untrusted roles.
        respond(res,200,state);return;
      }
      if (isDelete) {
        const state=await deps.quickConnect.disconnect({
          ...principal,externalStoreId:requestedStore,
        });
        respond(res,200,{state:"REVOKED",connectionId:state.id});return;
      }
      const body=await readJson(req);
      if (typeof body.externalStoreId!=="string"
          || !/^[a-z0-9][a-z0-9-]{2,79}$/.test(body.externalStoreId)) {
        throw new ClientInputError("Invalid externalStoreId");
      }
      const context={...principal,externalStoreId:body.externalStoreId};
      const existing=await deps.quickConnect.status(context);
      if (existing.state==="REVOKED") {
        respond(res,409,{error:"REAUTHORIZATION_REQUIRED"});return;
      }
      if (existing.state==="CONNECTED") {
        // Existing connection is idempotent only if the authenticated user
        // still has manager rights and the service remains enabled.
        const unchanged=await deps.quickConnect.connect(context);
        respond(res,200,{state:"CONNECTED",connectionId:unchanged.id,externalStoreId:context.externalStoreId});return;
      }
      if (typeof body.installationProof!=="string") {
        throw new ClientInputError("Installation proof missing");
      }
      await deps.quickConnect.assertCanConnect(context);
      await deps.grants.acceptProof(body.installationProof,context);
      const created=await deps.quickConnect.connect(context);
      respond(res,201,{state:"CONNECTED",connectionId:created.id,externalStoreId:context.externalStoreId});
    } catch (err) {
      if (err instanceof ClientInputError) {
        respond(res,400,{error:"INVALID_REQUEST"});return;
      }
      if (err instanceof SessionRejected) {
        respond(res,401,{error:"UNAUTHENTICATED"});return;
      }
      if (err instanceof ConnectorDenied || err instanceof ProofRejected) {
        respond(res,403,{error:"NOT_AUTHORIZED"});return;
      }
      respond(res,500,{error:"INTERNAL_ERROR"});
    }
  });
}
