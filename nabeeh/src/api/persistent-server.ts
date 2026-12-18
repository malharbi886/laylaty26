/**
 * NABEEH independent data-backed HTTP interface.
 * No public listener, login issuer, credentials, or production deployment is
 * configured in this file. Callers MUST supply NABEEH JWT auth + owned DB.
 */
import { createServer } from "node:http";
import type { IncomingMessage, Server, ServerResponse } from "node:http";
import type { SessionIdentity } from "./server.ts";
import { ConnectorDenied } from "../core/connectors.ts";
import { ProofRejected } from "../core/installation-proof.ts";
import { NabeehAuthenticationRejected } from "./jwt-identity.ts";
import { NabeehPgConnections } from "../storage/postgres-connections.ts";
import { TenantStorageDenied } from "../storage/postgres-tenant.ts";
import { TokenBucketRateLimiter, rateLimitKey } from "./rate-limit.ts";
import type { RateLimitOptions } from "./rate-limit.ts";

export type PersistentApiDeps=Readonly<{
  identity:SessionIdentity;
  connections:NabeehPgConnections;
  rateLimit?:RateLimitOptions;
}>;

function response(res:ServerResponse,status:number,body:unknown,extra:Record<string,string>={}):void {
  res.writeHead(status,{
    ...extra,
    "Content-Type":"application/json; charset=utf-8",
    "Cache-Control":"no-store",
    "X-Content-Type-Options":"nosniff",
    "Content-Security-Policy":"default-src 'none'",
    "Referrer-Policy":"no-referrer",
  });
  res.end(JSON.stringify(body));
}
class InputRejected extends Error {}
async function json(req:IncomingMessage):Promise<Record<string,unknown>> {
  if(req.headers["content-type"]?.split(";")[0]?.trim()!=="application/json")
    throw new InputRejected();
  const chunks:Buffer[]=[];let bytes=0;
  for await(const chunk of req) {
    const buf=Buffer.isBuffer(chunk)?chunk:Buffer.from(chunk);
    bytes+=buf.length;
    if(bytes>16_384)throw new InputRejected();
    chunks.push(buf);
  }
  let parsed:unknown;
  try{parsed=JSON.parse(Buffer.concat(chunks).toString("utf8"));}
  catch{throw new InputRejected();}
  if(!parsed || typeof parsed!=="object" || Array.isArray(parsed))throw new InputRejected();
  return parsed as Record<string,unknown>;
}
function storeId(path:string):string|null{
  const m=/^\/v1\/laylaty\/connections\/([a-z0-9][a-z0-9-]{2,79})$/.exec(path);
  return m?.[1]??null;
}
export function createNabeehPersistentApi(deps:PersistentApiDeps):Server {
  if(!deps?.identity || !deps?.connections)throw new TypeError("Authentication and independent DB are required");
  const limiter=new TokenBucketRateLimiter(deps.rateLimit);
  const server=createServer(async(req,res)=>{
    try {
      const url=new URL(req.url??"/","http://nabeeh.internal");
      if(url.pathname==="/healthz" && req.method==="GET"){
        response(res,200,{ok:true,service:"nabeeh-persistent-api-prototype"});return;
      }
      const retryAfter=limiter.take(rateLimitKey(req,url.pathname));
      if(retryAfter>0){
        response(res,429,{error:"RATE_LIMITED"},{"Retry-After":String(retryAfter)});return;
      }
      if(url.search || url.hash || url.pathname.includes("%"))throw new InputRejected();
      const id=storeId(url.pathname);
      const isInstall=url.pathname==="/v1/laylaty/connections" && req.method==="POST";
      if(!isInstall && !(id && (req.method==="GET" || req.method==="DELETE"))){
        response(res,404,{error:"NOT_FOUND"});return;
      }
      // JWT identity is provided by NABEEH (separate from Laylaty).
      let principal;
      try{principal=await deps.identity.authenticate(req);}
      catch{throw new NabeehAuthenticationRejected();}
      if(!principal || typeof principal.tenantId!=="string" || typeof principal.actorId!=="string")
        throw new NabeehAuthenticationRejected();
      if(id && req.method==="GET") {
        const existing=await deps.connections.status({...principal,externalStoreId:id});
        response(res,200,{
          state:existing?.status??"NOT_CONNECTED",
          connectionId:existing?.id??null,
          externalStoreId:id,
        });return;
      }
      if(id && req.method==="DELETE"){
        const ended=await deps.connections.disconnect({...principal,externalStoreId:id});
        response(res,200,{state:ended.status,connectionId:ended.id});return;
      }
      const body=await json(req);
      const externalStoreId=body.externalStoreId;
      const installationProof=body.installationProof;
      if(typeof externalStoreId!=="string" ||
          !/^[a-z0-9][a-z0-9-]{2,79}$/.test(externalStoreId) ||
          typeof installationProof!=="string" || installationProof.length>6000)
        throw new InputRejected();
      const created=await deps.connections.install(
        {...principal,externalStoreId},installationProof,
      );
      response(res,201,{
        state:created.status,connectionId:created.id,
        externalStoreId:created.external_store_id,
      });
    }catch(err){
      if(err instanceof InputRejected)response(res,400,{error:"INVALID_REQUEST"});
      else if(err instanceof NabeehAuthenticationRejected)response(res,401,{error:"AUTHENTICATION_REQUIRED"});
      else if(err instanceof ProofRejected || err instanceof ConnectorDenied || err instanceof TenantStorageDenied)
        response(res,403,{error:"NOT_AUTHORIZED"});
      else response(res,500,{error:"INTERNAL_ERROR"});
    }
  });
  // Hard bounds for a future trusted reverse proxy deployment.
  server.requestTimeout=15_000;
  server.headersTimeout=10_000;
  return server;
}
