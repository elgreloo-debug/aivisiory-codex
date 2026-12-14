# №21. Смена роли в поддержке и удержании данных

База `2c32225df9579551f9fdafda7dbaf053f95d6ea3`. Поддержка возвращает 403, если роль изменилась или учётная запись отключена. Обработчик удержания и его доменная проверка требуют совпадения актуальной роли с ролью в сессии. Повторная аутентификация обновляет роль. Политика доступных действий для действующих ролей сохраняется.

Для повторения настроить PHP 8.3, локальную одноразовую MySQL aivisiory_integration_test с миграциями, AIVISIORY_DISPOSABLE_DB=YES, AIVISIORY_ENV=test и случайные локальные ключи тестовой среды. Использовать новый каталог доказательств для каждой попытки.

```sh
php -l public/platform-admin/support.php
php -l public/platform-admin/data_holds.php
php -l src/DataLifecycle/LegalHold.php
AIVISIORY_AUDIT_DIR=verification/новый-каталог python3 tests/integration/platform_admin_http_v486.py
AIVISIORY_LIFECYCLE_HTTP_OUT=verification/новый-каталог python3 tests/integration/data_lifecycle_http.py
AIVISIORY_LIFECYCLE_OUT=verification/новый-каталог php tests/integration/data_lifecycle.php
```

Прошли [55 административных HTTP-проверок](platform_admin_http.json), [30 HTTP-проверок жизненного цикла](http.json) и [67 интеграционных проверок](integration.json). Первый прогон остановился на статусе поддержки после смены роли. После исправления этот сценарий прошёл. [Журнал](targeted.log)

Права в тарифах, провайдерах, платежном аудите и разборе Groq остаются за пределами этого пакета.
