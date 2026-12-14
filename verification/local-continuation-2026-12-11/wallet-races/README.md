# №22. Конкурентные запросы кошелька и сверка журнала

Проверенная база `67059ce0`. Код продукта не менялся. Проверки выполнены на одноразовой MySQL 8.4, PHP 8.3 и тестовом транспорте.

- [Гонки резерва](wallet_concurrency.json) — 8/8 проверок. Восемь запросов с одним ключом дали один резерв и семь повторов. Из четырёх запросов с разными ключами прошли два в пределах баланса. Независимые SQL-запросы проверили баланс, ключи, остаток резервов и четыре записи журнала.
- [Гонка пополнения](topup-race.json) — восемь обработчиков дали одно зачисление и семь повторов. Доступный остаток составил 1001 тестовый цент, в истории была одна запись.
- [Строгий аудит](targeted.log) — 7 проверок в wallet_audit_strict_v260 и 15 утверждений в test_wallet_audit_cast_guard_v443.

Для повтора применить миграции к одноразовой MySQL и настроить локальный DSN, AIVISIORY_DISPOSABLE_DB=YES и новый каталог AIVISIORY_AUDIT_DIR под verification. Запустить:

```sh
php -d zend.assertions=1 tests/wallet_audit_strict_v260.php
php -d zend.assertions=1 tests/test_wallet_audit_cast_guard_v443.php
python3 tests/integration/wallet_concurrency_v268.py
```

Для повтора гонки пополнения в той же одноразовой среде используются race-setup, восемь параллельных race-complete и race-verify из wallet_topup_v453.php, как в scripts/integration_gate_v453.py. У всех рабочих процессов один AIV_WALLET_FIXTURE. Итоговый критерий №22 остаётся частичным до итоговой сверки и CI. Реальные платежи и API не использовались.
