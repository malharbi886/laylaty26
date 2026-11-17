import test from "node:test";
import assert from "node:assert/strict";
import { ConnectorRegistry, ConnectorDenied } from "../src/core/connectors.ts";
import { NabeehQuickConnect } from "../src/core/quick-connect.ts";

function setup() {
  const permissions = new Set([
    "tenant-rose:rose-owner:integration.manage",
    "tenant-rose:rose-owner:integration.read",
    "tenant-rose:rose-agent:integration.read",
    "tenant-cake:cake-owner:integration.manage",
    "tenant-cake:cake-owner:integration.read",
  ]);
  const approvals = new Set(["tenant-rose:rose-owner:store-rose", "tenant-cake:cake-owner:store-rose"]);
  const enabled = new Set(["tenant-rose:store-rose", "tenant-cake:store-rose"]);
  const registry = new ConnectorRegistry({
    async authorize(tenant, actor, permission) {
      if (!permissions.has(`${tenant}:${actor}:${permission}`)) {
        throw new ConnectorDenied("No permission");
      }
    },
  }, {
    async assertApprovedInstallation(tenant, actor, store) {
      if (!approvals.has(`${tenant}:${actor}:${store}`)) {
        throw new ConnectorDenied("No trusted merchant consent");
      }
    },
  });
  const quick = new NabeehQuickConnect(registry, {
    async assertNabeehEnabled(tenant, store) {
      if (!enabled.has(`${tenant}:${store}`)) {
        throw new ConnectorDenied("Nabeeh service not activated");
      }
    },
  });
  const rose = { tenantId: "tenant-rose", actorId: "rose-owner", externalStoreId: "store-rose" };
  return { registry, quick, rose, permissions, approvals, enabled };
}

test("merchant sees one-click, unconnected state before setup", async () => {
  const { quick, rose } = setup();
  assert.deepEqual(await quick.status(rose), {
    state: "NOT_CONNECTED", connectionId: null, provider: "LAYLATY",
    externalStoreId: rose.externalStoreId,
  });
});

test("a single authorized click connects the independent SaaS", async () => {
  const { quick, rose } = setup();
  const record = await quick.connect(rose);
  assert.equal(record.provider, "LAYLATY");
  assert.equal(record.tenantId, rose.tenantId);
  assert.equal(record.externalStoreId, rose.externalStoreId);
  assert.notEqual(record.tenantId, record.externalStoreId);
  assert.deepEqual(record.scopes, ["catalog.read", "stock.read"]);
  assert.equal((await quick.status(rose)).state, "CONNECTED");
});

test("second click is idempotent, not a second connection", async () => {
  const { registry, quick, rose } = setup();
  const first = await quick.connect(rose);
  const second = await quick.connect(rose);
  assert.equal(second.id, first.id);
  assert.equal((await registry.listForManagement({
    tenantId: rose.tenantId, actorId: rose.actorId,
  })).length, 1);
});

test("browser-approved flag cannot override disabled service", async () => {
  const { quick, rose, enabled } = setup();
  enabled.clear();
  await assert.rejects(quick.connect({ ...rose, approved: true, active: true }), ConnectorDenied);
  assert.equal((await quick.status(rose)).state, "NOT_CONNECTED");
});

test("unapproved Laylaty merchant consent cannot be bypassed", async () => {
  const { quick, rose, approvals } = setup();
  approvals.clear();
  await assert.rejects(quick.connect({ ...rose, approved: true }), ConnectorDenied);
  assert.equal((await quick.status(rose)).state, "NOT_CONNECTED");
});

test("view-only staff cannot connect or disconnect even after connection exists", async () => {
  const { quick, rose } = setup();
  await quick.connect(rose);
  const agent = { ...rose, actorId: "rose-agent" };
  assert.equal((await quick.status(agent)).state, "CONNECTED");
  await assert.rejects(quick.connect(agent), ConnectorDenied);
  await assert.rejects(quick.disconnect(agent), ConnectorDenied);
});

test("cross-tenant store takeover is rejected", async () => {
  const { quick, rose } = setup();
  await quick.connect(rose);
  const other = { tenantId: "tenant-cake", actorId: "cake-owner", externalStoreId: rose.externalStoreId };
  assert.equal((await quick.status(other)).state, "NOT_CONNECTED");
  await assert.rejects(quick.connect(other), ConnectorDenied);
});

test("disconnect revokes access; reconnect needs new verified authorization", async () => {
  const { registry, quick, rose } = setup();
  const record = await quick.connect(rose);
  const ended = await quick.disconnect(rose);
  assert.equal(ended.status, "REVOKED");
  assert.equal((await quick.status(rose)).state, "REVOKED");
  await assert.rejects(registry.requireScope({
    tenantId: rose.tenantId, actorId: rose.actorId,
    connectionId: record.id, scope: "catalog.read",
  }), ConnectorDenied);
  await assert.rejects(quick.connect(rose), ConnectorDenied);
  await assert.rejects(quick.disconnect(rose), ConnectorDenied);
});

test("concurrent double-click does not create two connections", async () => {
  const { registry, quick, rose } = setup();
  const [one, two] = await Promise.all([quick.connect(rose), quick.connect(rose)]);
  assert.equal(one.id, two.id);
  assert.equal((await registry.listForManagement({
    tenantId: rose.tenantId, actorId: rose.actorId,
  })).length, 1);
});

test("malformed external IDs are denied before authorization or linking", async () => {
  const { quick, rose } = setup();
  for (const externalStoreId of ["..", "⚠️", "/etc/passwd", "Z", ""]) {
    await assert.rejects(quick.connect({ ...rose, externalStoreId }), ConnectorDenied);
  }
});
