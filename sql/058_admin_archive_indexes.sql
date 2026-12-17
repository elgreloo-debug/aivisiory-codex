-- Match the tenant cursor and the operator inbox's mixed sort order.
ALTER TABLE login_events ADD KEY idx_login_tenant_cursor (tenant_id,id);
ALTER TABLE support_tickets ADD KEY idx_ticket_priority_time (status,updated_at DESC,id DESC);
