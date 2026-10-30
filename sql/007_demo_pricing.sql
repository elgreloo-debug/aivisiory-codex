-- v61 DEMO prices, scoped to tenant. Not a payment authorization.
CREATE TABLE IF NOT EXISTS demo_service_prices (
 tenant_id BIGINT UNSIGNED NOT NULL,
 service_id VARCHAR(64) NOT NULL,
 cost_microusd BIGINT UNSIGNED NOT NULL,
 enabled TINYINT(1) NOT NULL DEFAULT 1,
 updated_by BIGINT UNSIGNED NOT NULL,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY(tenant_id,service_id),
 FOREIGN KEY(tenant_id) REFERENCES tenants(id),
 FOREIGN KEY(updated_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
