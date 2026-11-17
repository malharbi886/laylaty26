-- Synthetic applications in the disposable pilot database.
CREATE TABLE nabeeh_pilot_applications (
    tenant_id UUID PRIMARY KEY REFERENCES nabeeh_organizations(id),
    id UUID NOT NULL UNIQUE DEFAULT gen_random_uuid(),
    source TEXT NOT NULL CHECK (source IN ('laylaty','external')),
    state TEXT NOT NULL DEFAULT 'pending' CHECK (state IN ('pending','changes','approved')),
    revision INTEGER NOT NULL DEFAULT 1,
    file_name TEXT,
    attachment BYTEA,
    note TEXT,
    CHECK ((source = 'external') = (attachment IS NOT NULL)),
    CHECK ((file_name IS NULL) = (attachment IS NULL)),
    CHECK (attachment IS NULL OR octet_length(attachment) BETWEEN 1 AND 1048576)
);
ALTER TABLE nabeeh_pilot_applications ENABLE ROW LEVEL SECURITY;
ALTER TABLE nabeeh_pilot_applications FORCE ROW LEVEL SECURITY;
CREATE POLICY nabeeh_pilot_applications_tenant ON nabeeh_pilot_applications
USING (tenant_id = NULLIF(current_setting('nabeeh.tenant_id', true), '')::uuid)
WITH CHECK (tenant_id = NULLIF(current_setting('nabeeh.tenant_id', true), '')::uuid);
GRANT SELECT, INSERT ON nabeeh_pilot_applications TO nabeeh_runtime;
GRANT UPDATE(state, revision, file_name, attachment, note) ON nabeeh_pilot_applications TO nabeeh_runtime;
