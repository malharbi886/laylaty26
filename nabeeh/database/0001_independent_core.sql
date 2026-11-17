-- NABEEH AI — independent PostgreSQL data foundation (DRAFT, NOT EXECUTED)
-- This schema is for the future NABEEH-owned database ONLY. NEVER run on Laylaty.
-- Assumes separately authenticated application identity and a dedicated DB role
-- that is NOT the table owner, NOT superuser and has no BYPASSRLS.
-- Assign transaction-scoped context only after verifying the server-side session:
--   BEGIN;
--   SELECT set_config('nabeeh.tenant_id', :trusted_tenant_uuid, true);
--   ... verified tenant-scoped queries ...
--   COMMIT;
-- Session/tenant IDs must NEVER be taken directly from request JSON.
--
-- Manual DBA review is required for grants, roles, migrations, auditing,
-- encryption, backups, recovery, and production before any execution.

CREATE EXTENSION IF NOT EXISTS pgcrypto;

CREATE TABLE IF NOT EXISTS nabeeh_organizations (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    display_name TEXT NOT NULL CHECK (char_length(display_name) BETWEEN 1 AND 160),
    created_at TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE TABLE IF NOT EXISTS nabeeh_memberships (
    tenant_id UUID NOT NULL REFERENCES nabeeh_organizations(id) ON DELETE RESTRICT,
    user_id TEXT NOT NULL CHECK (char_length(user_id) BETWEEN 3 AND 160),
    role TEXT NOT NULL CHECK (role IN ('owner','admin','agent','viewer')),
    active BOOLEAN NOT NULL DEFAULT TRUE,
    created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    PRIMARY KEY(tenant_id, user_id)
);

CREATE TABLE IF NOT EXISTS nabeeh_connector_installations (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id UUID NOT NULL REFERENCES nabeeh_organizations(id) ON DELETE RESTRICT,
    provider TEXT NOT NULL CHECK (provider IN ('LAYLATY')),
    external_store_id TEXT NOT NULL CHECK (external_store_id ~ '^[a-z0-9][a-z0-9-]{2,79}$'),
    status TEXT NOT NULL DEFAULT 'ACTIVE' CHECK (status IN ('ACTIVE','REVOKED')),
    scopes TEXT[] NOT NULL DEFAULT ARRAY['catalog.read','stock.read']::TEXT[]
      CHECK (scopes <@ ARRAY['catalog.read','stock.read']::TEXT[]),
    approved_at TIMESTAMPTZ NOT NULL,
    consented_at TIMESTAMPTZ NOT NULL,
    revoked_at TIMESTAMPTZ,
    created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    CHECK ((status = 'ACTIVE' AND revoked_at IS NULL) OR
           (status = 'REVOKED' AND revoked_at IS NOT NULL)),
    -- Keep even revoked binding reserved to prevent silent cross-tenant takeover.
    UNIQUE(provider, external_store_id),
    UNIQUE(tenant_id, id)
);

CREATE TABLE IF NOT EXISTS nabeeh_catalog_products (
    tenant_id UUID NOT NULL,
    connection_id UUID NOT NULL,
    sku TEXT NOT NULL CHECK (sku ~ '^[a-zA-Z0-9_-]{1,80}$'),
    name TEXT NOT NULL CHECK (char_length(name) BETWEEN 1 AND 200),
    price_halalas BIGINT NOT NULL CHECK (price_halalas >= 0),
    currency CHAR(3) NOT NULL DEFAULT 'SAR' CHECK(currency = 'SAR'),
    stock BIGINT NOT NULL CHECK(stock >= 0),
    source_version BIGINT NOT NULL CHECK(source_version > 0),
    source_observed_at TIMESTAMPTZ NOT NULL,
    updated_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    PRIMARY KEY(tenant_id, connection_id, sku),
    FOREIGN KEY(tenant_id, connection_id)
      REFERENCES nabeeh_connector_installations(tenant_id, id) ON DELETE RESTRICT
);

CREATE TABLE IF NOT EXISTS nabeeh_installation_nonces (
    nonce_digest CHAR(64) PRIMARY KEY,
    issuer TEXT NOT NULL CHECK(char_length(issuer) BETWEEN 3 AND 128),
    audience TEXT NOT NULL CHECK(char_length(audience) BETWEEN 3 AND 128),
    expires_at TIMESTAMPTZ NOT NULL,
    consumed_at TIMESTAMPTZ,
    created_at TIMESTAMPTZ NOT NULL DEFAULT now()
);
-- The nonce table is an INTERNAL security table; no tenant-facing DB grants.
-- Atomically consume before provisioning:
-- UPDATE nabeeh_installation_nonces
-- SET consumed_at = now() WHERE nonce_digest=$1
--   AND consumed_at IS NULL AND expires_at > now()
-- RETURNING nonce_digest;

CREATE TABLE IF NOT EXISTS nabeeh_audit_events (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id UUID NOT NULL REFERENCES nabeeh_organizations(id) ON DELETE RESTRICT,
    actor_id TEXT NOT NULL,
    action TEXT NOT NULL CHECK(char_length(action) BETWEEN 3 AND 100),
    subject_id TEXT NOT NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    metadata JSONB NOT NULL DEFAULT '{}'::JSONB
);
CREATE INDEX IF NOT EXISTS nabeeh_audit_tenant_time
  ON nabeeh_audit_events(tenant_id, created_at DESC);

-- FORCE RLS even for table owners (never execute app queries as owner).
ALTER TABLE nabeeh_organizations ENABLE ROW LEVEL SECURITY;
ALTER TABLE nabeeh_organizations FORCE ROW LEVEL SECURITY;
ALTER TABLE nabeeh_memberships ENABLE ROW LEVEL SECURITY;
ALTER TABLE nabeeh_memberships FORCE ROW LEVEL SECURITY;
ALTER TABLE nabeeh_connector_installations ENABLE ROW LEVEL SECURITY;
ALTER TABLE nabeeh_connector_installations FORCE ROW LEVEL SECURITY;
ALTER TABLE nabeeh_catalog_products ENABLE ROW LEVEL SECURITY;
ALTER TABLE nabeeh_catalog_products FORCE ROW LEVEL SECURITY;
ALTER TABLE nabeeh_audit_events ENABLE ROW LEVEL SECURITY;
ALTER TABLE nabeeh_audit_events FORCE ROW LEVEL SECURITY;

CREATE POLICY nabeeh_org_tenant ON nabeeh_organizations
  FOR ALL USING (id = NULLIF(current_setting('nabeeh.tenant_id', TRUE), '')::UUID)
  WITH CHECK (id = NULLIF(current_setting('nabeeh.tenant_id', TRUE), '')::UUID);
CREATE POLICY nabeeh_memberships_tenant ON nabeeh_memberships
  FOR ALL USING (tenant_id = NULLIF(current_setting('nabeeh.tenant_id', TRUE), '')::UUID)
  WITH CHECK (tenant_id = NULLIF(current_setting('nabeeh.tenant_id', TRUE), '')::UUID);
CREATE POLICY nabeeh_connections_tenant ON nabeeh_connector_installations
  FOR ALL USING (tenant_id = NULLIF(current_setting('nabeeh.tenant_id', TRUE), '')::UUID)
  WITH CHECK (tenant_id = NULLIF(current_setting('nabeeh.tenant_id', TRUE), '')::UUID);
CREATE POLICY nabeeh_products_tenant ON nabeeh_catalog_products
  FOR ALL USING (tenant_id = NULLIF(current_setting('nabeeh.tenant_id', TRUE), '')::UUID)
  WITH CHECK (tenant_id = NULLIF(current_setting('nabeeh.tenant_id', TRUE), '')::UUID);
CREATE POLICY nabeeh_audit_tenant ON nabeeh_audit_events
  FOR SELECT USING (tenant_id = NULLIF(current_setting('nabeeh.tenant_id', TRUE), '')::UUID);

-- Audit appends are scoped to the verified tenant; no tenant UPDATE/DELETE policy.
CREATE POLICY nabeeh_audit_insert ON nabeeh_audit_events
  FOR INSERT WITH CHECK (
    tenant_id = NULLIF(current_setting('nabeeh.tenant_id', TRUE), '')::UUID
  );

-- Data modifications, security tables, and audit writes must only use approved
-- dedicated service transactions; do not grant direct tenant write access.
-- PostgreSQL RLS is defense in depth, not a replacement for membership RBAC.
