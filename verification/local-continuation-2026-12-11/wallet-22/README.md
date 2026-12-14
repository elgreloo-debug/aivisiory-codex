# №22. Финансовые сценарии на тестовых средствах

Проверенная база `a9789dbb1c2d5f326444ce492ff544a3e169c7ff`. PHP 8.3, одноразовая MySQL 8.4 и локальный HTTP. Код продукта не менялся. Пополнения, списания и возвраты использовали синтетические данные и тестовый транспорт.

| Проверенный объём | Протокол |
|---|---|
| Округление, маржа, неизвестная стоимость, сверка доступного остатка | [Четыре автономных теста](unit.log) |
| Резерв, повтор, конфликт, списание и отмена | [Резерв MySQL](reservation.log) |
| Ручная сверка, атомарность и повтор | [Сверка MySQL](reconciliation.log) |
| Возврат, запрет, аудит и откат незавершённой записи при разрыве соединения | [18 сценариев оператора](operator.log) |
| Повтор пополнения, журнал проводок и пагинация | [24 сценария тестового транспорта](topup.json) |
| Чтение кошелька, локализация, история, изоляция и отказ после отзыва сессии | [48 HTTP-проверок](wallet_http.json) |

Для повтора использовать отдельный checkout и одноразовую MySQL с миграциями. Настроить AIVISIORY_DISPOSABLE_DB=YES, AIVISIORY_ENV=test, AIVISIORY_ENABLE_MOCK_WORKFLOW=YES, тестовый AIVISIORY_RATE_SECRET и локальный DSN с именем aivisiory_integration_test. Для двух старых интеграционных тестов передать тот же DSN и тестовую учётную запись через AIV_TEST_MYSQL_DSN, AIV_TEST_MYSQL_USER и AIV_TEST_MYSQL_PASSWORD. Оснастка mock_operator_v517 пишет отдельный локальный протокол. В повторном запуске не перезаписывать исторический файл основного checkout.

```sh
for test in test_finance_v37 test_wallet_topup_v453 test_wallet_available_ledger_reconciliation_v467 wallet_settlement_v140; do
  php -d zend.assertions=1 -d assert.exception=1 "tests/$test.php"
done
php tests/integration/wallet_mysql_v142.php
php tests/integration/wallet_reconciliation_mysql_v143.php
php tests/integration/mock_operator_v517.php
php tests/integration/wallet_topup_v453.php
AIVISIORY_AUDIT_DIR=verification/новый-каталог python3 tests/integration/wallet_http_v453.py
```

Локальный пакет прошёл. Итоговый пункт №22 остаётся PARTIAL до полной сверки карты критериев и CI. Реальные платежи, внешние API и production не использовались.
