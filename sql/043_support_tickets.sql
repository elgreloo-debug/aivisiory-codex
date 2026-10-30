-- Customer support inbox with tenant-scoped ownership and platform audit identity.
CREATE TABLE IF NOT EXISTS support_tickets (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 tenant_id BIGINT UNSIGNED NOT NULL,
 user_id BIGINT UNSIGNED NOT NULL,
 subject VARCHAR(160) NOT NULL,
 status ENUM('open','in_progress','waiting_customer','resolved','closed') NOT NULL DEFAULT 'open',
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 UNIQUE KEY uq_support_ticket_identity(id,tenant_id,user_id),
 KEY idx_support_ticket_customer(tenant_id,user_id,updated_at,id),
 KEY idx_support_ticket_queue(status,updated_at,id),
 CONSTRAINT fk_support_ticket_member FOREIGN KEY(tenant_id,user_id) REFERENCES tenant_memberships(tenant_id,user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS support_ticket_messages (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 ticket_id BIGINT UNSIGNED NOT NULL,
 tenant_id BIGINT UNSIGNED NOT NULL,
 customer_user_id BIGINT UNSIGNED NOT NULL,
 author_type ENUM('customer','platform') NOT NULL,
 platform_admin_id BIGINT UNSIGNED NULL,
 body TEXT NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 KEY idx_support_message_thread(ticket_id,created_at,id),
 CONSTRAINT fk_support_message_ticket FOREIGN KEY(ticket_id,tenant_id,customer_user_id) REFERENCES support_tickets(id,tenant_id,user_id),
 CONSTRAINT fk_support_message_admin FOREIGN KEY(platform_admin_id) REFERENCES platform_administrators(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
