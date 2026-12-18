-- NABEEH AI — migration 0002 (DRAFT, NOT EXECUTED). NEVER run on Laylaty.
-- Applies on top of 0001 without editing it (0001 may already be applied).
-- Requires manual DBA review before any non-CI execution.
--
-- 1. nabeeh_installation_nonces: ENABLE + FORCE RLS like every other table.
-- 2. expires_at index + cleanup function for expired nonces.
-- 3. Least-privilege group roles. Login roles are granted membership by the DBA:
--      GRANT nabeeh_app TO <app_login_role>;
--      GRANT nabeeh_maintenance TO <maintenance_login_role>;
--    Neither role may be the table owner, superuser, or have BYPASSRLS.

DO $$
BEGIN
  IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'nabeeh_app') THEN
    CREATE ROLE nabeeh_app NOLOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOBYPASSRLS;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'nabeeh_maintenance') THEN
    CREATE ROLE nabeeh_maintenance NOLOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOBYPASSRLS;
  END IF;
END
$$;

-- ---------------------------------------------------------------- nonces RLS
ALTER TABLE nabeeh_installation_nonces ENABLE ROW LEVEL SECURITY;
ALTER TABLE nabeeh_installation_nonces FORCE ROW LEVEL SECURITY;

-- Not tenant data: policies restrict WHAT can be written/read, grants restrict WHO.
DROP POLICY IF EXISTS nabeeh_nonces_insert ON nabeeh_installation_nonces;
CREATE POLICY nabeeh_nonces_insert ON nabeeh_installation_nonces
  FOR INSERT TO nabeeh_app WITH CHECK (
    issuer = 'LAYLATY' AND audience = 'NABEEH'
    AND consumed_at IS NOT NULL AND expires_at > now()
  );
-- Needed for INSERT ... RETURNING nonce_digest on a still-valid nonce only.
DROP POLICY IF EXISTS nabeeh_nonces_select ON nabeeh_installation_nonces;
CREATE POLICY nabeeh_nonces_select ON nabeeh_installation_nonces
  FOR SELECT TO nabeeh_app USING (expires_at > now());
-- Cleanup reads (WHERE expires_at) only ever see expired rows.
DROP POLICY IF EXISTS nabeeh_nonces_cleanup_select ON nabeeh_installation_nonces;
CREATE POLICY nabeeh_nonces_cleanup_select ON nabeeh_installation_nonces
  FOR SELECT TO nabeeh_maintenance USING (expires_at < now());
-- Only already-expired rows may ever be deleted (cleanup), never live nonces.
DROP POLICY IF EXISTS nabeeh_nonces_cleanup ON nabeeh_installation_nonces;
CREATE POLICY nabeeh_nonces_cleanup ON nabeeh_installation_nonces
  FOR DELETE TO nabeeh_maintenance USING (expires_at < now());

CREATE INDEX IF NOT EXISTS nabeeh_installation_nonces_expires_at
  ON nabeeh_installation_nonces (expires_at);

-- Expired nonces can no longer be replayed (proofs are rejected after expiry),
-- so they are safe to purge after a grace period covering clock skew.
-- SECURITY INVOKER: runs with the caller's grants and RLS (DELETE policy above).
CREATE OR REPLACE FUNCTION nabeeh_purge_expired_installation_nonces(
  grace INTERVAL DEFAULT INTERVAL '1 hour'
) RETURNS BIGINT
LANGUAGE plpgsql SECURITY INVOKER SET search_path = public, pg_temp AS $$
DECLARE purged BIGINT;
BEGIN
  IF grace IS NULL OR grace < INTERVAL '0' THEN
    RAISE EXCEPTION 'grace must be a non-negative interval';
  END IF;
  DELETE FROM nabeeh_installation_nonces WHERE expires_at < now() - grace;
  GET DIAGNOSTICS purged = ROW_COUNT;
  RETURN purged;
END
$$;
-- Scheduled cleanup (maintenance role only), e.g. hourly:
--   SELECT nabeeh_purge_expired_installation_nonces();

-- ---------------------------------------------------------------- grants
REVOKE ALL ON nabeeh_organizations, nabeeh_memberships, nabeeh_connector_installations,
  nabeeh_catalog_products, nabeeh_installation_nonces, nabeeh_audit_events FROM PUBLIC;
REVOKE ALL ON FUNCTION nabeeh_purge_expired_installation_nonces(INTERVAL) FROM PUBLIC;

-- Application role: exactly the operations the NABEEH services perform.
GRANT SELECT ON nabeeh_organizations, nabeeh_memberships, nabeeh_catalog_products TO nabeeh_app;
GRANT SELECT, INSERT ON nabeeh_connector_installations TO nabeeh_app;
GRANT UPDATE (status, revoked_at, updated_at) ON nabeeh_connector_installations TO nabeeh_app;
GRANT INSERT ON nabeeh_audit_events TO nabeeh_app;
GRANT INSERT ON nabeeh_installation_nonces TO nabeeh_app;
GRANT SELECT (nonce_digest) ON nabeeh_installation_nonces TO nabeeh_app;

-- Maintenance role: nonce cleanup only.
GRANT SELECT (expires_at), DELETE ON nabeeh_installation_nonces TO nabeeh_maintenance;
GRANT EXECUTE ON FUNCTION nabeeh_purge_expired_installation_nonces(INTERVAL) TO nabeeh_maintenance;
