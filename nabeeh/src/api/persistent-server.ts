import type { ApprovedProductSource } from "../core/product-knowledge.ts";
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
import { CatalogSyncUnavailable, FollowUpAlreadyClosed, ReauthorizationRequired } from "../storage/postgres-connections.ts";
import type { NabeehPgConnections } from "../storage/postgres-connections.ts";

export type PersistentApiDeps=Readonly<{
  identity:SessionIdentity;
  connections:NabeehPgConnections;
  productSource?: ApprovedProductSource;
}>;

function response(res:ServerResponse,status:number,body:unknown):void {
  res.writeHead(status,{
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
export function createNabeehPersistentHandler(deps:PersistentApiDeps) {
  if(!deps?.identity || !deps?.connections)throw new TypeError("Authentication and independent DB are required");
  return async (req: IncomingMessage, res: ServerResponse): Promise<void> => {
    try {
      const url=new URL(req.url??"/","http://nabeeh.internal");
      if(url.pathname==="/healthz" && req.method==="GET"){
        response(res,200,{ok:true,service:"nabeeh-persistent-api-prototype"});return;
      }
      if(url.search || url.hash || url.pathname.includes("%"))throw new InputRejected();
      const id=storeId(url.pathname);
      const product = req.method === "GET"
        ? /^\/v1\/laylaty\/connections\/([a-z0-9][a-z0-9-]{2,79})\/products\/([a-zA-Z0-9_-]{1,80})$/.exec(url.pathname)
        : null;
      const sync = req.method === "POST" && deps.productSource
        ? /^\/v1\/laylaty\/connections\/([a-z0-9][a-z0-9-]{2,79})\/products\/([a-zA-Z0-9_-]{1,80})\/sync$/.exec(url.pathname)
        : null;
      const conversation = /^\/v1\/laylaty\/connections\/([a-z0-9][a-z0-9-]{2,79})\/(conversation|inbox)$/.exec(url.pathname);
      const isConversation = req.method === "GET" || (req.method === "POST" && conversation?.[2] === "conversation")
        ? conversation : null;
      const closeFollowUp = req.method === "POST"
        ? /^\/v1\/laylaty\/connections\/([a-z0-9][a-z0-9-]{2,79})\/inbox\/([a-f0-9-]{36})\/close$/.exec(url.pathname)
        : null;
      const isInstall=url.pathname==="/v1/laylaty/connections" && req.method==="POST";
      if(!closeFollowUp && !sync && !isConversation && !product && !isInstall && !(id && (req.method==="GET" || req.method==="DELETE"))){
        response(res,404,{error:"NOT_FOUND"});return;
      }
      // JWT identity is provided by NABEEH (separate from Laylaty).
      let principal;
      try{principal=await deps.identity.authenticate(req);}
      catch{throw new NabeehAuthenticationRejected();}
      if(!principal || typeof principal.tenantId!=="string" || typeof principal.actorId!=="string")
        throw new NabeehAuthenticationRejected();
      if (closeFollowUp) {
        const [, externalStoreId, turnId] = closeFollowUp;
        const {message} = await json(req);
        if (typeof message !== "string") throw new InputRejected();
        response(res, 200, await deps.connections.closeFollowUp({...principal, externalStoreId}, turnId, message));
        return;
      }
      if (isConversation) {
        const [, externalStoreId, resource] = isConversation;
        const context = {...principal, externalStoreId};
        if (req.method === "GET") {
          response(res, 200, {turns: await deps.connections.conversation(context, resource === "inbox")});
        } else {
          const {requestId, question} = await json(req);
          if (typeof requestId !== "string" || typeof question !== "string") throw new InputRejected();
          response(res, 200, await deps.connections.ask(context, requestId, question));
        }
        return;
      }
      if (sync && deps.productSource) {
        const [, externalStoreId, sku] = sync;
        response(res, 200, await deps.connections.syncProduct({...principal, externalStoreId}, sku, deps.productSource));
        return;
      }
      if (product) {
        const [, externalStoreId, sku] = product;
        response(res, 200, await deps.connections.answerProduct({...principal, externalStoreId}, sku));
        return;
      }
      if(id && req.method==="GET") {
        const existing=await deps.connections.status({...principal,externalStoreId:id});
        response(res,200,{
          state:existing?.status==="ACTIVE" ? "CONNECTED" : existing?.status??"NOT_CONNECTED",
          provider:"LAYLATY",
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
      const { connection, created }=await deps.connections.installWithOutcome(
        {...principal,externalStoreId},installationProof,
      );
      response(res,created ? 201 : 200,{
        state:"CONNECTED",connectionId:connection.id,
      });
    }catch(err){
      if(err instanceof InputRejected)response(res,400,{error:"INVALID_REQUEST"});
      else if(err instanceof NabeehAuthenticationRejected)response(res,401,{error:"UNAUTHENTICATED"});
      else if(err instanceof CatalogSyncUnavailable)response(res,502,{error:"CATALOG_SOURCE_UNAVAILABLE"});
      else if(err instanceof FollowUpAlreadyClosed)response(res,409,{error:"FOLLOW_UP_ALREADY_CLOSED"});
      else if(err instanceof ReauthorizationRequired)response(res,409,{error:"REAUTHORIZATION_REQUIRED"});
      else if(err instanceof ProofRejected || err instanceof ConnectorDenied)
        response(res,403,{error:"NOT_AUTHORIZED"});
      else response(res,500,{error:"INTERNAL_ERROR"});
    }
  };
}

export function createNabeehPersistentApi(deps:PersistentApiDeps):Server {
  const server=createServer(createNabeehPersistentHandler(deps));
  // Hard bounds for a future trusted reverse proxy deployment.
  server.requestTimeout=15_000;
  server.headersTimeout=10_000;
  return server;
}
