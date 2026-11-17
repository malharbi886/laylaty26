-- Apply as owner on the dedicated NABEEH database after the migrations.
-- Provision nabeeh_runtime separately as NOLOGIN, NOSUPERUSER, NOBYPASSRLS.
-- Grant membership only to the dedicated backend login, never tenant users.
GRANT USAGE ON SCHEMA public TO nabeeh_runtime;
GRANT SELECT ON nabeeh_organizations, nabeeh_memberships, nabeeh_catalog_products TO nabeeh_runtime;
GRANT SELECT, INSERT ON nabeeh_connector_installations TO nabeeh_runtime;
GRANT UPDATE (status, revoked_at, updated_at) ON nabeeh_connector_installations TO nabeeh_runtime;
GRANT INSERT ON nabeeh_audit_events, nabeeh_installation_nonces, nabeeh_installation_receipts TO nabeeh_runtime;
GRANT SELECT (nonce_digest) ON nabeeh_installation_nonces TO nabeeh_runtime;
GRANT SELECT ON nabeeh_installation_receipts TO nabeeh_runtime;

GRANT SELECT, INSERT ON nabeeh_conversation_turns TO nabeeh_runtime;
GRANT INSERT (tenant_id, connection_id, sku, name, price_halalas, currency, stock, source_version, source_observed_at)
  ON nabeeh_catalog_products TO nabeeh_runtime;
GRANT UPDATE (name, price_halalas, currency, stock, source_version, source_observed_at, updated_at)
  ON nabeeh_catalog_products TO nabeeh_runtime;

GRANT SELECT, INSERT ON nabeeh_follow_up_replies TO nabeeh_runtime;
