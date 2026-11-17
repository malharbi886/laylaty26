-- NABEEH-only receipts for retries within the signed proof's validity.
CREATE TABLE nabeeh_installation_receipts (
    tenant_id UUID NOT NULL,
    actor_id TEXT NOT NULL CHECK (char_length(actor_id) BETWEEN 3 AND 80),
    proof_digest CHAR(64) NOT NULL,
    connection_id UUID NOT NULL,
    expires_at TIMESTAMPTZ NOT NULL,
    PRIMARY KEY (tenant_id, actor_id, proof_digest),
    FOREIGN KEY (tenant_id, connection_id)
        REFERENCES nabeeh_connector_installations(tenant_id, id) ON DELETE RESTRICT
);
CREATE INDEX nabeeh_receipts_expiry ON nabeeh_installation_receipts(expires_at);
ALTER TABLE nabeeh_installation_receipts ENABLE ROW LEVEL SECURITY;
ALTER TABLE nabeeh_installation_receipts FORCE ROW LEVEL SECURITY;
CREATE POLICY nabeeh_receipts_tenant ON nabeeh_installation_receipts
    USING (tenant_id = NULLIF(current_setting('nabeeh.tenant_id', TRUE), '')::UUID)
    WITH CHECK (tenant_id = NULLIF(current_setting('nabeeh.tenant_id', TRUE), '')::UUID);
