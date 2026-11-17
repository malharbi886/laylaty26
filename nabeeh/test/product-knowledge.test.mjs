import test from "node:test";
import assert from "node:assert/strict";
import { ConnectorRegistry, ConnectorDenied } from "../src/core/connectors.ts";
import { NabeehProductKnowledge } from "../src/core/product-knowledge.ts";

async function setup() {
  const membership = new Set([
    "tenant-flower:owner-flower:integration.manage",
    "tenant-flower:owner-flower:integration.read",
    "tenant-cake:owner-cake:integration.manage",
    "tenant-cake:owner-cake:integration.read",
  ]);
  const registry = new ConnectorRegistry({
    async authorize(tenant, actor, permission) {
      if (!membership.has(`${tenant}:${actor}:${permission}`)) {
        throw new ConnectorDenied("Unauthorized");
      }
    },
  }, {
    async assertApprovedInstallation() {}, // synthetic approved fixture
  });
  const conn = await registry.connectLaylaty({
    tenantId: "tenant-flower", actorId: "owner-flower",
    connectionId: "connection-flower", externalStoreId: "store-flower",
  });
  const product = {
    externalStoreId: "store-flower", sku: "rose-01", name: "باقة ورد تجريبية",
    priceHalalas: 15950, currency: "SAR", stock: 4,
    updatedAtMs: Date.now(), sourceVersion: 2,
  };
  let reads = 0;
  const source = {
    async fetchApprovedProduct() {
      reads++;
      return product;
    },
  };
  const knowledge = new NabeehProductKnowledge(registry, source);
  const ctx = {
    tenantId: "tenant-flower", actorId: "owner-flower",
    connectionId: conn.id, sku: "rose-01",
  };
  return { registry, product, source, knowledge, ctx, conn, getReads: () => reads };
}

test("answers only approved product price and verified stock with provenance", async () => {
  const { knowledge, ctx } = await setup();
  const result = await knowledge.answer(ctx);
  assert.equal(result.outcome, "ANSWERED");
  assert.equal(result.source, "LAYLATY_APPROVED_PRODUCT");
  assert.equal(result.sourceVersion, 2);
  assert.match(result.text, /159\.50/);
  assert.match(result.text, /4/);
  assert.doesNotMatch(result.text, /تم تأكيد الطلب/);
});

test("out of stock is reported without inventing replenishment or order confirmation", async () => {
  const { knowledge, ctx, source, product } = await setup();
  source.fetchApprovedProduct = async () => ({ ...product, stock: 0 });
  const result = await knowledge.answer(ctx);
  assert.equal(result.outcome, "ANSWERED");
  assert.match(result.text, /غير متوفر/);
});

test("stale product prices cause human handoff with no numeric quote", async () => {
  const { knowledge, ctx, source, product } = await setup();
  source.fetchApprovedProduct = async () => ({ ...product, updatedAtMs: Date.now() - 16 * 60_000 });
  const result = await knowledge.answer(ctx);
  assert.equal(result.outcome, "HUMAN_HANDOFF");
  assert.equal(result.sourceVersion, null);
  assert.doesNotMatch(result.text, /159\.50/);
});

test("invalid price, store, currency, version and future timestamps never get quoted", async () => {
  const { knowledge, ctx, source, product } = await setup();
  for (const change of [
    { externalStoreId: "store-other" },
    { currency: "USD" },
    { priceHalalas: -1 },
    { priceHalalas: 10.5 },
    { stock: -1 },
    { sourceVersion: 0 },
    { updatedAtMs: Date.now() + 10 * 60_000 },
    { sku: "another-sku" },
  ]) {
    source.fetchApprovedProduct = async () => ({ ...product, ...change });
    const result = await knowledge.answer(ctx);
    assert.equal(result.outcome, "HUMAN_HANDOFF");
  }
});

test("unknown or failing product provider requires human escalation", async () => {
  const { knowledge, ctx, source } = await setup();
  source.fetchApprovedProduct = async () => null;
  assert.equal((await knowledge.answer(ctx)).outcome, "HUMAN_HANDOFF");
  source.fetchApprovedProduct = async () => { throw new Error("Provider unavailable"); };
  assert.equal((await knowledge.answer(ctx)).outcome, "HUMAN_HANDOFF");
});

test("cross tenant cannot retrieve product nor cause provider reads", async () => {
  const { knowledge, ctx, getReads } = await setup();
  await assert.rejects(knowledge.answer({
    ...ctx, tenantId: "tenant-cake", actorId: "owner-cake",
  }), ConnectorDenied);
  assert.equal(getReads(), 0);
});

test("revoked connection cannot read product", async () => {
  const { knowledge, ctx, registry, getReads } = await setup();
  await registry.revoke({
    tenantId: ctx.tenantId, actorId: ctx.actorId, connectionId: ctx.connectionId,
  });
  await assert.rejects(knowledge.answer(ctx), ConnectorDenied);
  assert.equal(getReads(), 0);
});

test("invalid SKU is denied, provider is not called", async () => {
  const { knowledge, ctx, getReads } = await setup();
  await assert.rejects(knowledge.answer({ ...ctx, sku: "../other-store" }), ConnectorDenied);
  assert.equal(getReads(), 0);
});

test("revocation during a provider read prevents returning product data", async () => {
  const { registry, product, ctx } = await setup();
  const started = Promise.withResolvers();
  const fetched = Promise.withResolvers();
  const knowledge = new NabeehProductKnowledge(registry, {
    fetchApprovedProduct() {
      started.resolve();
      return fetched.promise;
    },
  });
  const answer = knowledge.answer(ctx);
  await started.promise;
  await registry.revoke(ctx);
  fetched.resolve(product);
  await assert.rejects(answer, ConnectorDenied);
});
