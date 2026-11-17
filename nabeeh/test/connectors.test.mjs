import test from "node:test";
import assert from "node:assert/strict";
import { ConnectorRegistry, ConnectorDenied } from "../src/core/connectors.ts";

function fixture() {
  const memberships = new Set([
    "tenant-flowers:owner-flowers:integration.manage",
    "tenant-flowers:owner-flowers:integration.read",
    "tenant-flowers:viewer-flowers:integration.read",
    "tenant-cakes:owner-cakes:integration.manage",
    "tenant-cakes:owner-cakes:integration.read",
  ]);
  const approved = new Set([
    "tenant-flowers:owner-flowers:store-flowers",
    "tenant-cakes:owner-cakes:store-cakes",
    "tenant-cakes:owner-cakes:store-flowers",
  ]);
  const membership = {
    async authorize(tenant, actor, permission) {
      if (!memberships.has(`${tenant}:${actor}:${permission}`)) {
        throw new ConnectorDenied("No tenant permission");
      }
    },
  };
  const installation = {
    async assertApprovedInstallation(tenant, actor, store) {
      if (!approved.has(`${tenant}:${actor}:${store}`)) {
        throw new ConnectorDenied("Missing trusted approval and consent");
      }
    },
  };
  const registry = new ConnectorRegistry(membership, installation);
  const flowers = {
    tenantId: "tenant-flowers", actorId: "owner-flowers",
    connectionId: "connection-flowers", externalStoreId: "store-flowers",
  };
  return { registry, flowers, approved, memberships };
}

test("only an approved and consented Laylaty store can connect", async () => {
  const { registry, flowers } = fixture();
  const connection = await registry.connectLaylaty(flowers);
  assert.equal(connection.tenantId, "tenant-flowers");
  assert.notEqual(connection.tenantId, connection.externalStoreId);
  assert.equal(connection.provider, "LAYLATY");
  assert.deepEqual(connection.scopes, ["catalog.read", "stock.read"]);
  assert.equal(connection.status, "ACTIVE");
});

test("unapproved installation is denied and cannot reserve a store", async () => {
  const { registry, flowers, approved } = fixture();
  approved.clear();
  await assert.rejects(registry.connectLaylaty(flowers), ConnectorDenied);
  approved.add("tenant-flowers:owner-flowers:store-flowers");
  assert.equal((await registry.connectLaylaty(flowers)).status, "ACTIVE");
});

test("one store cannot be connected to two independent SaaS tenants", async () => {
  const { registry, flowers } = fixture();
  await registry.connectLaylaty(flowers);
  await assert.rejects(registry.connectLaylaty({
    tenantId: "tenant-cakes", actorId: "owner-cakes",
    connectionId: "connection-other", externalStoreId: "store-flowers",
  }), ConnectorDenied);
});

test("duplicate connection ID is rejected", async () => {
  const { registry, flowers } = fixture();
  await registry.connectLaylaty(flowers);
  await assert.rejects(registry.connectLaylaty(flowers), ConnectorDenied);
});

test("cross-tenant reads and revocations are denied", async () => {
  const { registry, flowers } = fixture();
  await registry.connectLaylaty(flowers);
  await assert.rejects(registry.requireScope({
    tenantId: "tenant-cakes", actorId: "owner-cakes",
    connectionId: flowers.connectionId, scope: "catalog.read",
  }), ConnectorDenied);
  await assert.rejects(registry.revoke({
    tenantId: "tenant-cakes", actorId: "owner-cakes",
    connectionId: flowers.connectionId,
  }), ConnectorDenied);
  assert.deepEqual(await registry.list({
    tenantId: "tenant-cakes", actorId: "owner-cakes",
  }), []);
});

test("read-only merchant staff can read but cannot connect or revoke", async () => {
  const { registry, flowers } = fixture();
  await registry.connectLaylaty(flowers);
  const read = await registry.requireScope({
    tenantId: flowers.tenantId, actorId: "viewer-flowers",
    connectionId: flowers.connectionId, scope: "catalog.read",
  });
  assert.equal(read.id, flowers.connectionId);
  await assert.rejects(registry.connectLaylaty({
    ...flowers, actorId: "viewer-flowers", connectionId: "connection-second",
  }), ConnectorDenied);
  await assert.rejects(registry.revoke({
    tenantId: flowers.tenantId,
    actorId: "viewer-flowers", connectionId: flowers.connectionId,
  }), ConnectorDenied);
});

test("tools are read-only: checkout/refunds and arbitrary scopes denied", async () => {
  const { registry, flowers } = fixture();
  await registry.connectLaylaty(flowers);
  for (const scope of ["payment.refund", "order.create", "catalog.write", "order_status.read"]) {
    await assert.rejects(registry.requireScope({
      tenantId: flowers.tenantId, actorId: flowers.actorId,
      connectionId: flowers.connectionId, scope,
    }), ConnectorDenied);
  }
});

test("revoked link is inaccessible and cannot silently transfer ownership", async () => {
  const { registry, flowers } = fixture();
  await registry.connectLaylaty(flowers);
  const revoked = await registry.revoke({
    tenantId: flowers.tenantId, actorId: flowers.actorId, connectionId: flowers.connectionId,
  });
  assert.equal(revoked.status, "REVOKED");
  await assert.rejects(registry.requireScope({
    tenantId: flowers.tenantId, actorId: flowers.actorId,
    connectionId: flowers.connectionId, scope: "stock.read",
  }), ConnectorDenied);
  await assert.rejects(registry.connectLaylaty({
    tenantId: "tenant-cakes", actorId: "owner-cakes",
    connectionId: "connection-third", externalStoreId: flowers.externalStoreId,
  }), ConnectorDenied);
});

test("unknown and malformed identifiers fail closed", async () => {
  const { registry, flowers } = fixture();
  await assert.rejects(registry.connectLaylaty({
    ...flowers, tenantId: "../escape",
  }), ConnectorDenied);
  await assert.rejects(registry.connectLaylaty({
    ...flowers, connectionId: "X",
  }), ConnectorDenied);
});

test("returned records are frozen and detached from mutable internal state", async () => {
  const { registry, flowers } = fixture();
  const result = await registry.connectLaylaty(flowers);
  assert.equal(Object.isFrozen(result), true);
  assert.equal(Object.isFrozen(result.scopes), true);
  assert.throws(() => { result.scopes.push("payment.refund"); }, TypeError);
  const record = await registry.requireScope({
    tenantId: flowers.tenantId, actorId: flowers.actorId,
    connectionId: flowers.connectionId, scope: "stock.read",
  });
  assert.deepEqual(record.scopes, ["catalog.read", "stock.read"]);
});

test("concurrent attempts cannot create two links to the same store", async () => {
  const { registry, flowers } = fixture();
  const attempts = await Promise.allSettled([
    registry.connectLaylaty(flowers),
    registry.connectLaylaty({
      ...flowers, connectionId: "connection-other",
    }),
  ]);
  assert.equal(attempts.filter(x => x.status === "fulfilled").length, 1);
  assert.equal(attempts.filter(x => x.status === "rejected").length, 1);
  assert.equal((await registry.list({
    tenantId: flowers.tenantId, actorId: flowers.actorId,
  })).length, 1);
});
