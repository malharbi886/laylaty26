ALTER TABLE nabeeh_conversation_turns ADD CONSTRAINT nabeeh_turn_tenant_id_unique UNIQUE (tenant_id, id);

CREATE TABLE nabeeh_follow_up_replies (
    tenant_id UUID NOT NULL,
    turn_id UUID NOT NULL,
    staff_actor_id TEXT NOT NULL CHECK (char_length(staff_actor_id) BETWEEN 3 AND 80),
    message TEXT NOT NULL CHECK (char_length(message) BETWEEN 1 AND 1000),
    created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    PRIMARY KEY (tenant_id, turn_id),
    FOREIGN KEY (tenant_id, turn_id) REFERENCES nabeeh_conversation_turns(tenant_id, id)
);

ALTER TABLE nabeeh_follow_up_replies ENABLE ROW LEVEL SECURITY;
ALTER TABLE nabeeh_follow_up_replies FORCE ROW LEVEL SECURITY;
CREATE POLICY nabeeh_follow_up_replies_tenant ON nabeeh_follow_up_replies FOR ALL
USING (tenant_id = NULLIF(current_setting('nabeeh.tenant_id', TRUE), '')::UUID)
WITH CHECK (tenant_id = NULLIF(current_setting('nabeeh.tenant_id', TRUE), '')::UUID);
