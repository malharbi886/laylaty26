CREATE TABLE nabeeh_conversation_turns (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id UUID NOT NULL,
    connection_id UUID NOT NULL,
    actor_id TEXT NOT NULL,
    request_id UUID NOT NULL,
    question TEXT NOT NULL CHECK (char_length(question) BETWEEN 1 AND 500),
    outcome TEXT NOT NULL CHECK (outcome IN ('ANSWERED','CLARIFY','HUMAN_HANDOFF')),
    reply TEXT NOT NULL,
    source_version BIGINT,
    created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    UNIQUE (tenant_id, connection_id, actor_id, request_id),
    FOREIGN KEY (tenant_id, connection_id) REFERENCES nabeeh_connector_installations(tenant_id, id)
);
CREATE INDEX nabeeh_turns_inbox ON nabeeh_conversation_turns(tenant_id, connection_id, created_at DESC);
ALTER TABLE nabeeh_conversation_turns ENABLE ROW LEVEL SECURITY;
ALTER TABLE nabeeh_conversation_turns FORCE ROW LEVEL SECURITY;
CREATE POLICY nabeeh_turns_tenant ON nabeeh_conversation_turns FOR ALL
USING (tenant_id = NULLIF(current_setting('nabeeh.tenant_id', TRUE), '')::UUID)
WITH CHECK (tenant_id = NULLIF(current_setting('nabeeh.tenant_id', TRUE), '')::UUID);
