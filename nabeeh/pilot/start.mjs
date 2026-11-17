import { createMerchantSetup } from './setup.mjs';
import { createOnboarding } from './onboarding.mjs';
import { execFile } from 'node:child_process';
import { promisify } from 'node:util';
import { setTimeout as delay } from 'node:timers/promises';
import { randomBytes, generateKeyPairSync } from 'node:crypto';
import { readFile } from 'node:fs/promises';
import { createServer } from 'node:http';
import { createLocalJWKSet, exportJWK, generateKeyPair, SignJWT } from 'jose';
import pg from 'pg';
import { NabeehJwtIdentity } from '../src/api/jwt-identity.ts';
import { createNabeehPersistentHandler } from '../src/api/persistent-server.ts';
import { DemoMemoryNonceStore, issueSyntheticLaylatyProof, LaylatyInstallProofVerifier } from '../src/core/installation-proof.ts';
import { NabeehPgConnections } from '../src/storage/postgres-connections.ts';
import { NabeehTenantDb } from '../src/storage/postgres-tenant.ts';

const docker = promisify(execFile);
const host = '127.0.0.1';
const database = 'nabeeh_ci';
const suffix = randomBytes(8).toString('hex');
const container = 'nabeeh-pilot-' + suffix;
const issuer = 'https://identity.nabeeh-pilot.example';
const audience = 'nabeeh-pilot';
const stores = new Map([
  ['store-rose', { tenantId: 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', actorId: 'owner-rose', name: 'روز المدينة' }],
  ['store-cake', { tenantId: 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb', actorId: 'owner-cake', name: 'حلويات القمر' }],
]);
const [html, script, css] = await Promise.all(['index.html', 'app.js', 'style.css'].map(
  file => readFile(new URL(file, import.meta.url)),
));
let admin, app, server;
let stopping = false;
const stopped = Promise.withResolvers();
for (const signal of ['SIGINT', 'SIGTERM']) {
  process.on(signal, () => {
    stopping = true;
    stopped.resolve();
  });
}

function send(res, status, value, type = 'application/json; charset=utf-8', headers = {}) {
  res.writeHead(status, {
    'Content-Type': type,
    'Cache-Control': 'no-store',
    'X-Content-Type-Options': 'nosniff',
    'Content-Security-Policy': "default-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'none'",
    'Referrer-Policy': 'no-referrer',
    ...headers,
  });
  res.end(Buffer.isBuffer(value) ? value : JSON.stringify(value));
}

try {
  const adminPassword = randomBytes(24).toString('hex');
  const appPassword = randomBytes(24).toString('hex');
  await docker('docker', [
    'run', '--rm', '--detach', '--name', container, '--label', 'nabeeh.local-pilot=' + suffix,
    '-e', 'POSTGRES_DB=' + database, '-e', 'POSTGRES_PASSWORD=' + adminPassword,
    '-p', host + '::5432', 'postgres:17',
  ]);
  if (stopping) throw new Error('Pilot stopped');
  const { stdout } = await docker('docker', ['port', container, '5432/tcp']);
  const match = /^127\.0\.0\.1:(\d+)\s*$/.exec(stdout);
  if (!match) throw new Error('Pilot PostgreSQL must be bound to loopback');
  const config = { host, port: Number(match[1]), database, connectionTimeoutMillis: 1500 };
  admin = new pg.Pool({ ...config, user: 'postgres', password: adminPassword });
  for (let attempt = 0; ; attempt++) {
    if (stopping) throw new Error('Pilot stopped');
    try {
      await admin.query('SELECT 1');
      break;
    } catch (error) {
      if (attempt === 29) throw error;
      await delay(500);
    }
  }
  for (const file of ['0001_independent_core.sql', '0002_installation_receipts.sql', '0003_conversation_turns.sql', '0004_follow_up_replies.sql']) {
    await admin.query(await readFile(new URL('../database/' + file, import.meta.url), 'utf8'));
  }
  await admin.query('CREATE ROLE nabeeh_runtime NOLOGIN NOSUPERUSER NOBYPASSRLS');
  await admin.query("CREATE ROLE nabeeh_pilot LOGIN PASSWORD '" + appPassword + "'");
  await admin.query('GRANT nabeeh_runtime TO nabeeh_pilot');
  await admin.query(await readFile(new URL('../database/runtime-grants.sql', import.meta.url), 'utf8'));
  for (const store of stores.values()) {
    await admin.query('INSERT INTO nabeeh_organizations(id,display_name) VALUES($1,$2)', [store.tenantId, store.name]);
    await admin.query("INSERT INTO nabeeh_memberships(tenant_id,user_id,role) VALUES($1,$2,'owner'),($1,$3,'agent')",
      [store.tenantId, store.actorId, 'agent-' + store.actorId.slice('owner-'.length)]);
  }
  await admin.query(await readFile(new URL('catalog.sql', import.meta.url), 'utf8'));
  await admin.query(await readFile(new URL('onboarding.sql', import.meta.url), 'utf8'));
  await admin.query(await readFile(new URL('setup.sql', import.meta.url), 'utf8'));
  await admin.end();
  admin = undefined;

  app = new pg.Pool({ ...config, user: 'nabeeh_pilot', password: appPassword });
  const jwtKeys = await generateKeyPair('RS256');
  const proofKeys = generateKeyPairSync('ed25519');
  const jwk = await exportJWK(jwtKeys.publicKey);
  const identity = new NabeehJwtIdentity({ issuer, audience, keyProvider: createLocalJWKSet({ keys: [jwk] }) });
  const verifier = new LaylatyInstallProofVerifier(
    proofKeys.publicKey.export({ format: 'pem', type: 'spki' }), new DemoMemoryNonceStore(),
  );
  const productSource = {
    async fetchApprovedProduct(connection, sku) {
      const store = stores.get(connection.externalStoreId);
      if (!store || store.tenantId !== connection.tenantId || sku !== 'featured-01') return null;
      const rose = connection.externalStoreId === 'store-rose';
      return {
        externalStoreId: connection.externalStoreId, sku, currency: 'SAR', sourceVersion: 2,
        name: rose ? 'باقة ورد' : 'كيكة الفانيلا',
        priceHalalas: rose ? 17950 : 10900, stock: rose ? 2 : 5, updatedAtMs: Date.now(),
      };
    },
  };
  const db = new NabeehTenantDb(app);
  const connections = new NabeehPgConnections(db, verifier);
  const api = createNabeehPersistentHandler({identity, productSource, connections});
  const onboarding = createOnboarding({identity, stores, db, send});
  const merchantSetup = createMerchantSetup({identity, stores, db, connections, send});
  const assets = new Map([
    ['/', [html, 'text/html; charset=utf-8']],
    ['/app.js', [script, 'text/javascript; charset=utf-8']],
    ['/style.css', [css, 'text/css; charset=utf-8']],
    ['/onboarding', [await readFile(new URL('onboarding.html', import.meta.url)), 'text/html; charset=utf-8']],
    ['/onboarding.js', [await readFile(new URL('onboarding.js', import.meta.url)), 'text/javascript; charset=utf-8']],
    ['/setup', [await readFile(new URL('setup.html', import.meta.url)), 'text/html; charset=utf-8']],
    ['/setup.js', [await readFile(new URL('setup.js', import.meta.url)), 'text/javascript; charset=utf-8']],
  ]);
  server = createServer(async (req, res) => {
    const expectedHost = host + ':' + server.address().port;
    if (req.headers.host !== expectedHost || (req.headers.origin && req.headers.origin !== 'http://' + expectedHost)) {
      send(res, 403, { error: 'LOCAL_ONLY' });
      return;
    }
    const assetPath = req.url?.startsWith('/setup?') ? '/setup' : req.url;
    const asset = req.method === 'GET' && assets.get(assetPath);
    if (asset) {
      send(res, 200, ...asset);
      return;
    }
    const setup = /^\/pilot\/setup\/(store-[a-z]+)(?:\/(simulate))?$/.exec(req.url ?? '');
    if (setup) {
      if (req.method === 'POST' && (req.headers.origin !== 'http://' + expectedHost || req.headers['x-nabeeh-pilot'] !== '1')) {
        send(res, 403, {error:'LOCAL_ONLY'});
        return;
      }
      return merchantSetup(req, res, setup);
    }
    const application = /^\/pilot\/applications\/(store-[a-z]+)(?:\/(replace|review|document)(?:\/([1-9][0-9]{0,8}))?)?$/.exec(req.url ?? '');
    if (application && (application[2] === 'document') === Boolean(application[3])) {
      if (req.method === 'POST' && (req.headers.origin !== 'http://' + expectedHost || req.headers['x-nabeeh-pilot'] !== '1')) {
        send(res, 403, {error: 'LOCAL_ONLY'});
        return;
      }
      return onboarding(req, res, application);
    }
    const route = /^\/pilot\/(session|staff|proof)\/(store-[a-z]+)$/.exec(req.url ?? '');
    if (req.method !== 'POST' || !route) return api(req, res);

    // Fixture credentials are available only to the same-origin local UI.
    if (req.headers.origin !== 'http://' + expectedHost || req.headers['x-nabeeh-pilot'] !== '1') {
      send(res, 403, { error: 'LOCAL_ONLY' });
      return;
    }
    const [, action, storeId] = route;
    const store = stores.get(storeId);
    if (!store) {
      send(res, 404, { error: 'NOT_FOUND' });
      return;
    }
    try {
      if (action === 'session' || action === 'staff') {
        const actorId = action === 'staff' ? 'agent-' + store.actorId.slice('owner-'.length) : store.actorId;
        const token = await new SignJWT({ nabeeh_tenant_id: store.tenantId })
          .setProtectedHeader({ alg: 'RS256' }).setIssuer(issuer).setAudience(audience)
          .setSubject(actorId).setIssuedAt().setExpirationTime('5m').sign(jwtKeys.privateKey);
        send(res, 200, { token });
        return;
      }
      const principal = await identity.authenticate(req).catch(() => null);
      if (principal?.tenantId !== store.tenantId || principal?.actorId !== store.actorId) {
        send(res, 403, { error: 'NOT_AUTHORIZED' });
        return;
      }
      send(res, 200, { installationProof: issueSyntheticLaylatyProof({
        privateKey: proofKeys.privateKey, ...principal, externalStoreId: storeId,
        nowSeconds: Math.floor(Date.now() / 1000),
      }) });
    } catch {
      send(res, 500, { error: 'INTERNAL_ERROR' });
    }
  });
  server.requestTimeout = 15_000;
  server.headersTimeout = 10_000;
  await new Promise((resolve, reject) => server.once('error', reject).listen(0, host, resolve));
  console.log('http://' + host + ':' + server.address().port);
  await stopped.promise;
} catch {
  if (!stopping) {
    console.error('تعذّر تشغيل تجربة نبيه المحلية. تحقّق من Docker وتوفّر صورة postgres:17.');
    process.exitCode = 1;
  }
} finally {
  if (server?.listening) {
    server.closeAllConnections();
    await new Promise(resolve => server.close(resolve));
  }
  await Promise.all([app?.end(), admin?.end()]);
  const owned = await docker('docker', ['ps', '-aq', '--filter', 'label=nabeeh.local-pilot=' + suffix])
    .catch(() => null);
  if (owned?.stdout.trim()) await docker('docker', ['stop', container]).catch(() => null);
}
