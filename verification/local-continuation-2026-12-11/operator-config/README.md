# №21. Чтение конфигурации и состояние сессии

Проверенная база — e0c4b831, с расширением HTTP-теста в этом пакете. На одноразовой MySQL пройдено 75 проверок, включая 12 новых сочетаний раздела и роли и 8 проверок отказа для прежней сессии после смены роли.

| Раздел | owner | operator | auditor |
|---|---|---|---|
| Тарифы | 200 | 403 | 403 |
| Провайдеры | 200 | 403 | 403 |
| Статус PayPal | 200 | 403 | 200 |
| Разбор Groq | 200 | 200 | 403 |

Для PayPal дополнительно проверено штатное перенаправление прежней сессии на вход. Проверены HTTP GET и доступ после смены роли. Вызовов платежных и иных провайдеров не было. Для полного критерия нужны доказательства разрешённых изменений, запретов записи и аудита. [Результаты](platform_admin_http.json)

Для повтора применить миграции к одноразовой MySQL aivisiory_integration_test и запустить с PHP 8.3 и локальными AIVISIORY_DSN, AIVISIORY_DB_USER, AIVISIORY_DB_PASSWORD, AIVISIORY_DISPOSABLE_DB=YES:

```sh
python3 -m py_compile tests/integration/platform_admin_http_v486.py
AIVISIORY_AUDIT_DIR=verification/новый-каталог python3 tests/integration/platform_admin_http_v486.py
```
