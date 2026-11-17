-- Draft knowledge for approved fixture merchants in the disposable pilot database.
CREATE TABLE nabeeh_pilot_setup (
    tenant_id UUID PRIMARY KEY REFERENCES nabeeh_pilot_applications(tenant_id),
    revision INTEGER NOT NULL DEFAULT 1,
    policy TEXT NOT NULL CHECK (char_length(policy) <= 1500),
    faqs JSONB NOT NULL CHECK (jsonb_typeof(faqs) = 'array' AND jsonb_array_length(faqs) <= 12),
    tested BOOLEAN NOT NULL DEFAULT false
);
ALTER TABLE nabeeh_pilot_setup ENABLE ROW LEVEL SECURITY;
ALTER TABLE nabeeh_pilot_setup FORCE ROW LEVEL SECURITY;
CREATE POLICY nabeeh_pilot_setup_tenant ON nabeeh_pilot_setup
USING (tenant_id = NULLIF(current_setting('nabeeh.tenant_id', true), '')::uuid)
WITH CHECK (tenant_id = NULLIF(current_setting('nabeeh.tenant_id', true), '')::uuid);
GRANT SELECT, INSERT ON nabeeh_pilot_setup TO nabeeh_runtime;
GRANT UPDATE (revision, policy, faqs, tested) ON nabeeh_pilot_setup TO nabeeh_runtime;
