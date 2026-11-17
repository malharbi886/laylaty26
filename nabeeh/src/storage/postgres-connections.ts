import type { ApprovedProductSource } from "../core/product-knowledge.ts";
import { answerFromSnapshot, isValidProduct } from "../core/product-knowledge.ts";
/**
 * NABEEH independent PostgreSQL connector repository.
 *
 * This stores merchant link state in NABEEH's OWN database. It never queries
 * Laylaty SQL or accepts merchant approval booleans from a browser.
 */
import { createHash } from "node:crypto";
import { ProofRejected } from "../core/installation-proof.ts";
import { consumeInstallationNonce } from "./postgres-nonces.ts";
import { ConnectorDenied } from "../core/connectors.ts";
import { LaylatyInstallProofVerifier } from "../core/installation-proof.ts";
import { NabeehTenantDb } from "./postgres-tenant.ts";
import type { TenantTransaction } from "./postgres-tenant.ts";

const TENANT_UUID=/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/;
const STORE_ID=/^[a-z0-9][a-z0-9-]{2,79}$/;
const USER_ID=/^[a-z0-9][a-z0-9-]{2,79}$/;

export type PersistentConnection = Readonly<{
  id:string;
  external_store_id:string;
  status:"ACTIVE"|"REVOKED";
}>;
export class ReauthorizationRequired extends ConnectorDenied {}
export class CatalogSyncUnavailable extends Error {}
export class FollowUpAlreadyClosed extends Error {}

export type PersistentContext = Readonly<{
  tenantId:string;actorId:string;externalStoreId:string;
}>;

function valid(ctx:PersistentContext):void {
  if (!TENANT_UUID.test(ctx.tenantId) ||
      !USER_ID.test(ctx.actorId) || !STORE_ID.test(ctx.externalStoreId)) {
    throw new ConnectorDenied("Invalid connection context");
  }
}
async function assertMember(tx:TenantTransaction,ctx:PersistentContext,manage:boolean):Promise<string> {
  const result=await tx.query<{role:string}>(
    "SELECT role FROM nabeeh_memberships WHERE tenant_id=$1 AND user_id=$2 AND active=true",
    [ctx.tenantId,ctx.actorId],
  );
  const role=result.rows[0]?.role;
  if (!role || (manage && role!=="owner" && role!=="admin")) {
    throw new ConnectorDenied("Merchant role denied");
  }
  return role;
}

async function assertStaff(tx: TenantTransaction, ctx: PersistentContext): Promise<void> {
  const role = await assertMember(tx, ctx, false);
  if (role !== "owner" && role !== "admin" && role !== "agent") {
    throw new ConnectorDenied("Inbox unavailable");
  }
}

type ConversationRow = {
  id: string;
  question: string;
  outcome: "ANSWERED" | "CLARIFY" | "HUMAN_HANDOFF";
  reply: string;
  source_version: string | null;
  staff_reply?: string | null;
  closed_at?: Date | null;
};
const turnFields = "id,question,outcome,reply,source_version";
const handoff = "تعذّر تقديم إجابة موثّقة. سُجّل طلب متابعة لفريق المتجر.";
const filler = new Set(["كم","بكم","ما","هو","هي","سعر","اسعار","هل","في","عن","عندكم","موجود","موجوده","متوفر","متوفره","توفر","مخزون","كميه","ابي","ابغي","اريد","اعرف","معرفه","لو","سمحت","عندك","من","فضلك","ان","حاليا","حين"]);
function normalize(text: string): string {
  return text.toLowerCase().replace(/[\u064B-\u065F\u0670ـ]/g,"")
    .replace(/[أإآ]/g,"ا").replace(/ى/g,"ي").replace(/ة/g,"ه")
    .replace(/[^\p{L}\p{N}_-]+/gu," ").trim();
}
function significant(text: string): string[] {
  return normalize(text).split(/\s+/).map(word => word.replace(/^ال(?=.{2})/u,""))
    .filter(word => word && !filler.has(word));
}

/**
 * Every operation checks real NABEEH memberships inside a tenant-local SQL
 * transaction. JWT/session identity MUST have been established beforehand.
 */
export class NabeehPgConnections {
  private readonly db:NabeehTenantDb;
  private readonly verifier:LaylatyInstallProofVerifier;
  constructor(db:NabeehTenantDb,verifier:LaylatyInstallProofVerifier) {
    this.db=db;this.verifier=verifier;
  }

  async status(ctx:PersistentContext):Promise<PersistentConnection|null> {
    valid(ctx);
    return this.db.withinTenant(ctx.tenantId,async tx=>{
      await assertMember(tx,ctx,false);
      const result=await tx.query<PersistentConnection>(
        "SELECT id, external_store_id, status FROM nabeeh_connector_installations "+
        "WHERE tenant_id=$1 AND provider='LAYLATY' AND external_store_id=$2",
        [ctx.tenantId,ctx.externalStoreId],
      );
      return result.rows[0]??null;
    });
  }

  async syncProduct(ctx: PersistentContext, sku: string, source: ApprovedProductSource) {
    valid(ctx);
    if (typeof sku !== "string" || !/^[a-zA-Z0-9_-]{1,80}$/.test(sku)) {
      throw new ConnectorDenied("Invalid product identifier");
    }
    const readActive = async (tx: TenantTransaction, lock = false) => {
      await assertMember(tx, ctx, true);
      const {rows} = await tx.query<{id: string}>(
        "SELECT id FROM nabeeh_connector_installations " +
        "WHERE tenant_id=$1 AND provider='LAYLATY' AND external_store_id=$2 " +
        "AND status='ACTIVE' AND scopes @> ARRAY['catalog.read','stock.read']::text[]" +
        (lock ? " FOR SHARE" : ""), [ctx.tenantId, ctx.externalStoreId],
      );
      if (!rows[0]) throw new ConnectorDenied("Catalog synchronization unavailable");
      return rows[0].id;
    };
    const id = await this.db.withinTenant(ctx.tenantId, tx => readActive(tx));
    let snapshot: unknown;
    try {
      snapshot = await source.fetchApprovedProduct(Object.freeze({
        id, tenantId: ctx.tenantId, externalStoreId: ctx.externalStoreId,
        provider: "LAYLATY", status: "ACTIVE", scopes: ["catalog.read","stock.read"] as const,
      }), sku);
    } catch {
      throw new CatalogSyncUnavailable();
    }
    return this.db.withinTenant(ctx.tenantId, async tx => {
      if (id !== await readActive(tx, true)) throw new ConnectorDenied("Catalog connection changed");
      if (!isValidProduct(snapshot, ctx.externalStoreId, sku, Date.now())) throw new CatalogSyncUnavailable();
      const {rows} = await tx.query<{source_version: string}>(
        "INSERT INTO nabeeh_catalog_products " +
        "(tenant_id,connection_id,sku,name,price_halalas,currency,stock,source_version,source_observed_at) " +
        "VALUES($1,$2,$3,$4,$5,$6,$7,$8,$9) " +
        "ON CONFLICT (tenant_id,connection_id,sku) DO UPDATE SET " +
        "name=EXCLUDED.name,price_halalas=EXCLUDED.price_halalas,currency=EXCLUDED.currency," +
        "stock=EXCLUDED.stock,source_version=EXCLUDED.source_version,source_observed_at=EXCLUDED.source_observed_at,updated_at=now() " +
        "WHERE nabeeh_catalog_products.source_version < EXCLUDED.source_version " +
        "AND nabeeh_catalog_products.source_observed_at <= EXCLUDED.source_observed_at RETURNING source_version",
        [ctx.tenantId, id, sku, snapshot.name, snapshot.priceHalalas, snapshot.currency,
          snapshot.stock, snapshot.sourceVersion, new Date(snapshot.updatedAtMs)],
      );
      return {updated: rows.length === 1};
    });
  }

  async answerProduct(ctx: PersistentContext, sku: string) {
    valid(ctx);
    if (!/^[a-zA-Z0-9_-]{1,80}$/.test(sku)) throw new ConnectorDenied("Invalid product identifier");
    return this.db.withinTenant(ctx.tenantId, async tx => {
      await assertMember(tx, ctx, false);
      const result = await tx.query<{
        sku: string | null; name: string; price_halalas: string; stock: string;
        currency: string; source_observed_at: Date; source_version: string;
      }>(
        "SELECT p.sku,p.name,p.price_halalas,p.stock,p.currency,p.source_observed_at,p.source_version " +
        "FROM nabeeh_connector_installations c LEFT JOIN nabeeh_catalog_products p " +
        "ON (p.tenant_id,p.connection_id)=(c.tenant_id,c.id) AND p.sku=$3 " +
        "WHERE c.tenant_id=$1 AND c.provider='LAYLATY' AND c.external_store_id=$2 " +
        "AND c.status='ACTIVE' AND c.scopes @> ARRAY['catalog.read','stock.read']::text[]",
        [ctx.tenantId, ctx.externalStoreId, sku],
      );
      const row = result.rows[0];
      if (!row) throw new ConnectorDenied("Product access unavailable");
      const snapshot = row.sku === null ? null : {
        externalStoreId: ctx.externalStoreId, sku: row.sku, name: row.name,
        priceHalalas: Number(row.price_halalas), stock: Number(row.stock), currency: row.currency,
        updatedAtMs: row.source_observed_at.getTime(), sourceVersion: Number(row.source_version),
      };
      return answerFromSnapshot(snapshot, ctx.externalStoreId, sku, "NABEEH_CATALOG_SNAPSHOT");
    });
  }

  async conversation(ctx: PersistentContext, inbox = false): Promise<ConversationRow[]> {
    valid(ctx);
    return this.db.withinTenant(ctx.tenantId, async tx => {
      if (inbox) await assertStaff(tx, ctx);
      else await assertMember(tx, ctx, false);
      const result = await tx.query<ConversationRow>(
        "SELECT t.id,t.question,t.outcome,t.reply,t.source_version,f.message AS staff_reply,f.created_at AS closed_at " +
        "FROM nabeeh_conversation_turns t " +
        "JOIN nabeeh_connector_installations c ON (t.tenant_id,t.connection_id)=(c.tenant_id,c.id) " +
        "LEFT JOIN nabeeh_follow_up_replies f ON (t.tenant_id,t.id)=(f.tenant_id,f.turn_id) " +
        "WHERE t.tenant_id=$1 AND c.provider='LAYLATY' AND c.external_store_id=$2 " +
        "AND (($4 AND t.outcome='HUMAN_HANDOFF') OR (NOT $4 AND t.actor_id=$3)) " +
        "ORDER BY t.created_at DESC, t.id DESC LIMIT 50",
        [ctx.tenantId, ctx.externalStoreId, ctx.actorId, inbox],
      );
      return result.rows;
    });
  }

  async closeFollowUp(ctx: PersistentContext, turnId: string, message: string) {
    valid(ctx);
    if (typeof turnId !== "string" || !TENANT_UUID.test(turnId) || typeof message !== "string") {
      throw new ConnectorDenied("Invalid follow-up");
    }
    message = message.trim();
    if (!message || [...message].length > 1000 || message.includes("\0")) throw new ConnectorDenied("Invalid follow-up reply");
    return this.db.withinTenant(ctx.tenantId, async tx => {
      await assertStaff(tx, ctx);
      const target =
        "FROM nabeeh_conversation_turns t JOIN nabeeh_connector_installations c " +
        "ON (t.tenant_id,t.connection_id)=(c.tenant_id,c.id) ";
      const scope =
        "WHERE t.tenant_id=$1 AND c.provider='LAYLATY' AND c.external_store_id=$2 " +
        "AND t.id=$3 AND t.outcome='HUMAN_HANDOFF'";
      const key = [ctx.tenantId, ctx.externalStoreId, turnId];
      const inserted = await tx.query<{id: string; staff_reply: string; closed_at: Date}>(
        "INSERT INTO nabeeh_follow_up_replies(tenant_id,turn_id,staff_actor_id,message) " +
        "SELECT t.tenant_id,t.id,$4,$5 " + target + scope +
        " ON CONFLICT (tenant_id,turn_id) DO NOTHING " +
        "RETURNING turn_id AS id,message AS staff_reply,created_at AS closed_at",
        [...key, ctx.actorId, message],
      );
      if (inserted.rows[0]) return inserted.rows[0];

      const {rows} = await tx.query<{id: string; staff_reply: string; closed_at: Date; staff_actor_id: string}>(
        "SELECT f.turn_id AS id,f.message AS staff_reply,f.created_at AS closed_at,f.staff_actor_id " + target +
        "JOIN nabeeh_follow_up_replies f ON (t.tenant_id,t.id)=(f.tenant_id,f.turn_id) " + scope, key,
      );
      const previous = rows[0];
      if (!previous) throw new ConnectorDenied("Follow-up unavailable");
      if (previous.staff_actor_id !== ctx.actorId || previous.staff_reply !== message) throw new FollowUpAlreadyClosed();
      return {id: previous.id, staff_reply: previous.staff_reply, closed_at: previous.closed_at};
    });
  }

  async previewCatalog(ctx: PersistentContext, question: string) {
    valid(ctx);
    if (typeof question !== "string" || !question.trim() || [...question].length > 500 || question.includes("\0")) {
      throw new ConnectorDenied("Invalid question");
    }
    return this.db.withinTenant(ctx.tenantId, async tx => {
      await assertMember(tx, ctx, true);
      const {rows} = await tx.query<{id: string}>(
        "SELECT id FROM nabeeh_connector_installations WHERE tenant_id=$1 AND provider='LAYLATY' AND external_store_id=$2 " +
        "AND status='ACTIVE' AND scopes @> ARRAY['catalog.read','stock.read']::text[]",
        [ctx.tenantId, ctx.externalStoreId],
      );
      if (!rows[0]) {
        return {outcome: "HUMAN_HANDOFF", reply: "اربط الكتالوج التجريبي لاختبار الإجابة عن المنتجات.",
          version: null, reason: "CATALOG_UNAVAILABLE"};
      }
      return this.catalogReply(tx, ctx, rows[0].id, question.trim());
    });
  }

  private async catalogReply(tx: TenantTransaction, ctx: PersistentContext, connectionId: string, question: string) {
    const words = significant(question);
    const catalog = await tx.query<{
      sku:string;name:string;price_halalas:string;stock:string;currency:string;source_observed_at:Date;source_version:string;
    }>(
      "SELECT p.sku,p.name,p.price_halalas,p.stock,p.currency,p.source_observed_at,p.source_version " +
      "FROM nabeeh_catalog_products p JOIN nabeeh_connector_installations c " +
      "ON (p.tenant_id,p.connection_id)=(c.tenant_id,c.id) " +
      "WHERE p.tenant_id=$1 AND p.connection_id=$2 AND c.status='ACTIVE' " +
      "AND c.scopes @> ARRAY['catalog.read','stock.read']::text[] LIMIT 501",
      [ctx.tenantId, connectionId],
    );
    const requiresStaff = /(?:^| )(?:ال)?(?:حجز|دفع|استرجاع|ارجاع|فاتوره|طلب|توصيل|الغاء|الغ|اشتر|شراء|موعد)(?: |$)/u.test(normalize(question));
    const matches = requiresStaff || catalog.rows.length > 500 || !words.length ? [] : catalog.rows.flatMap(row => {
      const productWords = significant(row.name);
      const partial = words.every(word => productWords.includes(word));
      const fullName = partial && productWords.every(word => words.includes(word));
      const sku = normalize(row.sku);
      const exactSku = words.includes(sku) && words.every(word => word === sku || productWords.includes(word));
      const score = exactSku ? 3 : fullName ? 2 : partial ? 1 : 0;
      return score ? [{row, score}] : [];
    }).sort((a,b) => b.score-a.score);
    const best = matches.filter(match => match.score === matches[0].score);
    let outcome: ConversationRow["outcome"] = "HUMAN_HANDOFF";
    let reply = "ستُحال هذه المسألة إلى فريق المتجر.";
    let reason = requiresStaff ? "REQUIRES_STAFF" : "NO_MATCH";
    let version: number | null = null;
    if (best.length > 1) {
      outcome = "CLARIFY";
      reason = "AMBIGUOUS";
      reply = "أي منتج تقصد؟ " + best.slice(0,5).map(({row}) => row.name + " (" + row.sku + ")").join("، ");
    } else if (best.length === 1) {
      const {row} = best[0];
      const answer = answerFromSnapshot({
        externalStoreId:ctx.externalStoreId, sku:row.sku, name:row.name, currency:row.currency,
        priceHalalas:Number(row.price_halalas), stock:Number(row.stock),
        updatedAtMs:row.source_observed_at.getTime(), sourceVersion:Number(row.source_version),
      }, ctx.externalStoreId, row.sku, "NABEEH_CATALOG_SNAPSHOT");
      reason = "UNVERIFIED_SNAPSHOT";
      if (answer.outcome === "ANSWERED") {
        reason = "CATALOG_SNAPSHOT";
        outcome = answer.outcome;
        reply = answer.text;
        version = answer.sourceVersion;
      }
    }
    return {outcome, reply, version, reason};
  }

  async ask(ctx: PersistentContext, requestId: string, question: string): Promise<ConversationRow> {
    valid(ctx);
    if (typeof requestId !== "string" || !TENANT_UUID.test(requestId) ||
        typeof question !== "string" || !question.trim() || [...question].length > 500 || question.includes("\0")) {
      throw new ConnectorDenied("Invalid conversation turn");
    }
    question = question.trim();
    return this.db.withinTenant(ctx.tenantId, async tx => {
      if (await assertMember(tx, ctx, false) === "viewer") throw new ConnectorDenied("Conversation unavailable");
      const links = await tx.query<{id: string; allowed: boolean}>(
        "SELECT id, (status='ACTIVE' AND scopes @> ARRAY['catalog.read','stock.read']::text[]) AS allowed " +
        "FROM nabeeh_connector_installations WHERE tenant_id=$1 AND provider='LAYLATY' AND external_store_id=$2",
        [ctx.tenantId, ctx.externalStoreId],
      );
      const link = links.rows[0];
      if (!link) throw new ConnectorDenied("Conversation unavailable");
      const key = [ctx.tenantId, link.id, ctx.actorId, requestId];
      const find = async () => {
        const {rows} = await tx.query<ConversationRow>(
          "SELECT " + turnFields + " FROM nabeeh_conversation_turns " +
          "WHERE tenant_id=$1 AND connection_id=$2 AND actor_id=$3 AND request_id=$4", key,
        );
        const turn = rows[0];
        if (turn && turn.question !== question) throw new ConnectorDenied("Request ID already used");
        return turn;
      };
      const existing = await find();
      if (existing) return existing;
      if (!link.allowed) throw new ConnectorDenied("Conversation unavailable");

      const {outcome, reply, version} = await this.catalogReply(tx, ctx, link.id, question);
      const saved = await tx.query<ConversationRow>(
        "INSERT INTO nabeeh_conversation_turns(tenant_id,connection_id,actor_id,request_id,question,outcome,reply,source_version) " +
        "SELECT $1,$2,$3,$4,$5,$6,$7,$8 FROM nabeeh_connector_installations " +
        "WHERE tenant_id=$1 AND id=$2 AND status='ACTIVE' AND scopes @> ARRAY['catalog.read','stock.read']::text[] " +
        "ON CONFLICT (tenant_id,connection_id,actor_id,request_id) DO NOTHING RETURNING " + turnFields,
        [...key,question,outcome,outcome === "HUMAN_HANDOFF" ? handoff : reply,version],
      );
      const turn = saved.rows[0] ?? await find();
      if (!turn) throw new ConnectorDenied("Conversation unavailable");
      return turn;
    });
  }

  async install(ctx: PersistentContext, signedProof: string): Promise<PersistentConnection> {
    return (await this.installWithOutcome(ctx, signedProof)).connection;
  }

  async installWithOutcome(ctx: PersistentContext, signedProof: string): Promise<{
    connection: PersistentConnection;
    created: boolean;
  }> {
    valid(ctx);
    return this.db.withinTenant(ctx.tenantId, async tx => {
      await assertMember(tx, ctx, true);
      const claim = this.verifier.verifyClaim(signedProof, ctx);
      const digest = createHash("sha256").update(signedProof).digest("hex");
      if (!(await consumeInstallationNonce(tx, claim.iss, claim.nonce, claim.exp))) {
        const receipt = await tx.query<PersistentConnection>(
          "SELECT c.id,c.external_store_id,c.status FROM nabeeh_installation_receipts r " +
          "JOIN nabeeh_connector_installations c ON (c.tenant_id,c.id)=(r.tenant_id,r.connection_id) " +
          "WHERE r.tenant_id=$1 AND r.actor_id=$2 AND r.proof_digest=$3 " +
          "AND c.provider='LAYLATY' AND c.external_store_id=$4 AND r.expires_at > clock_timestamp()",
          [ctx.tenantId, ctx.actorId, digest, ctx.externalStoreId],
        );
        const previous = receipt.rows[0];
        if (!previous) throw new ProofRejected();
        if (previous.status !== "ACTIVE") throw new ReauthorizationRequired("Connection revoked");
        return {connection: previous, created: false};
      }

      const inserted = await tx.query<PersistentConnection>(
        "INSERT INTO nabeeh_connector_installations " +
        "(tenant_id,provider,external_store_id,approved_at,consented_at) " +
        "VALUES ($1,'LAYLATY',$2,now(),now()) " +
        "ON CONFLICT (provider,external_store_id) DO NOTHING " +
        "RETURNING id,external_store_id,status",
        [ctx.tenantId, ctx.externalStoreId],
      );
      const created = inserted.rows[0];
      let connection: PersistentConnection | undefined = created;
      if (created) {
        await tx.query(
          "INSERT INTO nabeeh_audit_events(tenant_id,actor_id,action,subject_id) " +
          "VALUES($1,$2,'connector.created',$3)",
          [ctx.tenantId, ctx.actorId, created.id],
        );
      } else {
        const owned = await tx.query<PersistentConnection>(
          "SELECT id,external_store_id,status FROM nabeeh_connector_installations " +
          "WHERE tenant_id=$1 AND provider='LAYLATY' AND external_store_id=$2",
          [ctx.tenantId, ctx.externalStoreId],
        );
        connection = owned.rows[0];
        if (!connection) throw new ConnectorDenied("Store unavailable");
        if (connection.status !== "ACTIVE") throw new ReauthorizationRequired("Connection revoked");
      }
      await tx.query(
        "INSERT INTO nabeeh_installation_receipts(tenant_id,actor_id,proof_digest,connection_id,expires_at) " +
        "VALUES($1,$2,$3,$4,to_timestamp($5))",
        [ctx.tenantId, ctx.actorId, digest, connection.id, claim.exp],
      );
      return {connection, created: Boolean(created)};
    });
  }

  async disconnect(ctx:PersistentContext):Promise<PersistentConnection> {
    valid(ctx);
    return this.db.withinTenant(ctx.tenantId,async tx=>{
      await assertMember(tx,ctx,true);
      const result=await tx.query<PersistentConnection>(
        "UPDATE nabeeh_connector_installations "+
        "SET status='REVOKED',revoked_at=now(),updated_at=now() "+
        "WHERE tenant_id=$1 AND provider='LAYLATY' AND external_store_id=$2 "+
        "AND status='ACTIVE' RETURNING id,external_store_id,status",
        [ctx.tenantId,ctx.externalStoreId],
      );
      const record=result.rows[0];
      if(!record) throw new ConnectorDenied("Active connection unavailable");
      await tx.query(
        "INSERT INTO nabeeh_audit_events(tenant_id,actor_id,action,subject_id) "+
        "VALUES($1,$2,'connector.revoked',$3)",
        [ctx.tenantId,ctx.actorId,record.id],
      );
      return record;
    });
  }
}
