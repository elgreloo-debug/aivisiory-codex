-- NULL preserves existing wallet behaviour. Zero blocks new reservations.
ALTER TABLE wallet_accounts ADD COLUMN monthly_limit_cents BIGINT UNSIGNED NULL;
