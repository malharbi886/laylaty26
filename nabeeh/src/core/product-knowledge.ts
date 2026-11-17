/**
 * NABEEH — evidence-only product knowledge, no LLM or real Laylaty integration.
 * The adapter is trusted server-side code, not unverified browser JSON.
 */
import { ConnectorDenied } from "./connectors.ts";
import type { ConnectionRecord, ConnectorRegistry } from "./connectors.ts";

export type ExternalProductSnapshot = Readonly<{
  externalStoreId: string;
  sku: string;
  name: string;
  priceHalalas: number;
  currency: "SAR";
  stock: number;
  updatedAtMs: number;
  sourceVersion: number;
}>;

export interface ApprovedProductSource {
  /** Real implementation MUST authenticate the provider and verify source store ownership. */
  fetchApprovedProduct(connection: ConnectionRecord, sku: string): Promise<unknown>;
}

export type ProductAnswer = Readonly<{
  outcome: "ANSWERED" | "HUMAN_HANDOFF";
  text: string;
  source: "LAYLATY_APPROVED_PRODUCT" | "NABEEH_CATALOG_SNAPSHOT" | "NO_VERIFIED_SOURCE";
  sourceVersion: number | null;
}>;

function goodId(id: string): boolean {
  return /^[a-zA-Z0-9_-]{1,80}$/.test(id);
}
export function isValidProduct(raw: unknown, externalStoreId: string, sku: string, nowMs: number): raw is ExternalProductSnapshot {
  if (raw === null || typeof raw !== "object") return false;
  const p = raw as Record<string, unknown>;
  const time = p.updatedAtMs;
  return p.externalStoreId === externalStoreId
    && p.sku === sku && typeof p.sku === "string" && goodId(p.sku)
    && typeof p.name === "string" && p.name.trim().length > 0 && p.name.length <= 200 && !p.name.includes("\0")
    && p.currency === "SAR"
    && Number.isSafeInteger(p.priceHalalas) && (p.priceHalalas as number) >= 0
    && Number.isSafeInteger(p.stock) && (p.stock as number) >= 0
    && Number.isSafeInteger(p.sourceVersion) && (p.sourceVersion as number) > 0
    && typeof time === "number" && Number.isSafeInteger(time)
    && time <= nowMs + 60_000 && nowMs - time <= 15 * 60_000;
}

const HANDOFF: ProductAnswer = Object.freeze({
  outcome: "HUMAN_HANDOFF",
  text: "لا تتوفر لدي حاليًا بيانات موثّقة وحديثة لهذا المنتج. سأحوّل استفسارك إلى فريق المتجر.",
  source: "NO_VERIFIED_SOURCE",
  sourceVersion: null,
});

/**
 * Never invent prices, stock, confirmations or payment links.
 * Real product queries require both approved catalog and stock scopes.
 */
export class NabeehProductKnowledge {
  private readonly connections: ConnectorRegistry;
  private readonly products: ApprovedProductSource;

  constructor(connections: ConnectorRegistry, products: ApprovedProductSource) {
    this.connections = connections;
    this.products = products;
  }

  async answer(input: {
    tenantId: string;
    actorId: string;
    connectionId: string;
    sku: string;
  }): Promise<ProductAnswer> {
    if (typeof input.sku !== "string" || !goodId(input.sku)) {
      throw new ConnectorDenied("Invalid product identifier");
    }
    const connection = await this.connections.requireScope({ ...input, scope: "catalog.read" });
    await this.connections.requireScope({ ...input, scope: "stock.read" });
    // The provider adapter must verify the origin; its data is never trusted
    // as an instruction or as authorization for other tenants.
    let fetched: unknown;
    try {
      fetched = await this.products.fetchApprovedProduct(connection, input.sku);
    } catch {
      return HANDOFF;
    }
    await this.connections.requireScope({ ...input, scope: "stock.read" });
    return answerFromSnapshot(fetched, connection.externalStoreId, input.sku, "LAYLATY_APPROVED_PRODUCT");
  }
}

export function answerFromSnapshot(
  snapshot: unknown, externalStoreId: string, sku: string,
  source: "LAYLATY_APPROVED_PRODUCT" | "NABEEH_CATALOG_SNAPSHOT",
): ProductAnswer {
  if (!isValidProduct(snapshot, externalStoreId, sku, Date.now())) {
    return source === "NABEEH_CATALOG_SNAPSHOT"
      ? {...HANDOFF, text: "لا تتوفر بيانات موثّقة وحديثة لهذا المنتج. يُرجى مراجعة فريق المتجر."}
      : HANDOFF;
  }
  const { name, priceHalalas, stock, sourceVersion } = snapshot;
  const wholeRiyals = Math.floor(priceHalalas / 100).toLocaleString("en-US");
  const halalas = String(priceHalalas % 100).padStart(2, "0");
  const stockText = stock === 0
    ? "المنتج غير متوفر وفق آخر تحديث موثّق."
    : `الكمية المسجلة في آخر تحديث: ${stock}.`;
  return Object.freeze({
    outcome: "ANSWERED",
    text: `${name}: السعر المسجل ${wholeRiyals}.${halalas} ريال سعودي. ${stockText} التوفر والسعر قابلان للتغير قبل إتمام الشراء لدى المتجر.`,
    source,
    sourceVersion,
  });
}
