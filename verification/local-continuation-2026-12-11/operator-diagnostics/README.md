# №21. Запись результатов диагностики провайдера

База `ebd425a38ec1a41bf37fb5c5f89c9db399b8bf37`. Запись теперь проверяет действующую роль владельца под блокировкой строки администратора внутри транзакции. Идентификатор проверявшего владельца сохраняется в checked_by. Удаление профиля удаляет его диагностику.

Проверка использует неполный синтетический профиль. Статус incomplete описывает локальную конфигурацию. Сетевых запросов и реальных подключений к провайдерам нет.

| Область №21 | Доказательство |
|---|---|
| Возвраты, отзыв прав, аудит и повтор | [HTTP и MySQL](../operator-21/README.md) |
| Операционные разделы | [Матрица по ролям](../operator-routes/README.md) |
| Поддержка и удержание данных | [HTTP и интеграционные проверки](../operator-holds/README.md) |
| Тарифы, профили, статус PayPal и разбор Groq | [Матрица доступа](../operator-config/README.md), [запись, отказ и аудит](../operator-writes/README.md) |
| Запись локальной диагностики | [Целевой журнал](targeted.log), [HTTP-регрессия](platform_admin_http.json) |

Для повтора применить миграции к одноразовой MySQL aivisiory_integration_test, предоставить PHP 8.3, локальный DSN, AIVISIORY_DISPOSABLE_DB=YES и тестовый AIVISIORY_PLATFORM_ENCRYPTION_KEY.

```sh
php -l src/Platform/ProviderDiagnostics.php
php -d zend.assertions=1 tests/provider_diagnostic_invalidation_v131.php
php tests/integration/platform_owner_writes.php
AIVISIORY_AUDIT_DIR=verification/новый-каталог python3 tests/integration/platform_admin_http_v486.py
```

Результат — 18/18 интеграционных проверок записи, включая пять новых проверок диагностики, и 75/75 административных HTTP-проверок. Синтаксис и целевые тесты черновиков и диагностик также прошли. Публичный CI не запускался. №21 остаётся PARTIAL до CI и окончательной сверки применимости доказательств по всему критерию.
