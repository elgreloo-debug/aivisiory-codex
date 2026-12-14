# №21. Проверка роли при изменении тарифов и профилей провайдеров

База `d88e36ea`. Обновление черновика тарифа, сохранение и удаление профиля теперь повторно проверяют действующую роль владельца внутри транзакции под блокировкой строки администратора. Изменение и запись аудита выполняются в той же транзакции.

Для повтора применить миграции к новой одноразовой MySQL 8.4 с именем aivisiory_integration_test, настроить тестовый DSN, AIVISIORY_DISPOSABLE_DB=YES и локальный случайный AIVISIORY_PLATFORM_ENCRYPTION_KEY. Ни провайдер, ни платёжная система при этом не вызываются.

```sh
php -d zend.assertions=1 tests/platform_auth_v117.php
php -d zend.assertions=1 tests/test_platform_session_expiry_v384.php
php -d zend.assertions=1 tests/platform_price_drafts_v123.php
php -d zend.assertions=1 tests/provider_diagnostic_invalidation_v131.php
php tests/integration/platform_owner_writes.php
AIVISIORY_AUDIT_DIR=verification/новый-каталог python3 tests/integration/platform_admin_http_v486.py
```

[Целевой прогон](targeted.log) подтверждает четыре синтаксические проверки, тесты черновиков и диагностик провайдера, 13 проверок владельца и 75 HTTP-проверок. [Тесты авторизации](auth.log) отдельно подтверждают базовую аутентификацию и истечение сессии. Первая попытка нового теста потребовала явного подключения ProviderVault в оснастке. Повтор прошёл после добавления зависимости.

[Объединённая локальная регрессия](combined-local.log) — 40/40 шагов двух локально воспроизведённых workflow. Проверен синтаксис 1197 отслеживаемых PHP-файлов. [Браузерная регрессия P05](p05-browser.log) прошла со всеми четырьмя сценариями. Отдельный [тест разбора Groq](groq-review.log) подтвердил 17 проверок с локальной подстановкой ответа и без внешних вызовов.
