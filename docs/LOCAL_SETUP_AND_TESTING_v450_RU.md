# Локальная установка и тестирование AIVisiory

Инструкция предназначена для отдельного локального XAMPP-совместимого окружения. Не применяйте миграции к рабочей базе при первом запуске.

## Требования

- PHP 8.x с `dom`, `mbstring`, `pdo_mysql`, `openssl`, `curl` и `zip`.
- Apache и MySQL/PDO; phpMyAdmin используется для администрирования, а не как тип СУБД.
- Bootstrap 5.3 и vanilla JavaScript уже используются проектом.
- Сверьте реальный vendor/version через `SELECT VERSION(), @@version_comment`; поддерживаемые варианты задаются `src/MySqlServerPolicy.php`. Для окончательной приёмки нужен именно MySQL-вариант фактической среды пользователя.

## Подготовка

1. Распакуйте архив в отдельную директорию XAMPP `htdocs/aivisiory`.
2. Создайте вручную отдельную пустую БД `aivisiory_integration_test` с `utf8mb4`; для прикладного локального запуска используйте отдельную базу, не production.
3. Создайте DB пользователя с минимальными правами на эту БД. Не используйте root для приложения.
4. Задайте DSN и необходимые секреты через переменные окружения процесса Apache/PHP. Секреты, реальные ключи и пароли не сохраняйте в проекте, тестовых отчётах или ZIP.
5. Проверьте веб-root/Apache rewrite и публичный URL для своей XAMPP конфигурации; точное имя каталога и базовый путь могут отличаться от `htdocs/aivisiory`.

## Миграции

Сначала проверьте точный DSN и БД: подключитесь через PDO, запросите `SELECT DATABASE(), VERSION(), @@version_comment`. Затем выполните CLI из корня проекта:

```bash
php scripts/migrate.php --plan
php scripts/assert_disposable_mysql_v228.php
php scripts/migrate.php --status
```

Сделайте и проверьте backup до изменений. Только для тестовой БД с `AIVISIORY_DISPOSABLE_DB=YES` выполните:

```bash
php scripts/migrate.php --apply
php scripts/migrate.php --apply
php scripts/migrate.php --status
php scripts/mysql_integration_smoke_v177.php
php scripts/mysql_wallet_tenant_v225.php
```

Повторный `--apply` должен пропускать уже отмеченные migration filenames. Номера 033–038 в v449 отсутствуют. Не добавляйте пустые миграции ради непрерывной нумерации. MySQL DDL часто делает implicit commit, поэтому runner не может обещать транзакционный rollback: после ошибки сначала остановитесь и осмотрите частично созданные таблицы/ограничения и историю `schema_migrations`; повторяйте только после восстановления согласованного состояния из проверенного backup или ручного безопасного исправления.

## Локальные проверки

Сначала проверьте расширения и PHP syntax:

```bash
php -v
php -m
php -l scripts/migrate.php
php tests/test_release_gates_v423.php
php tests/test_service_pipeline_v422.php
php tests/test_factor_matrix_integrity_v410.php
```

HTTP/PDO, конкурентный кошелёк, восстановление аккаунта и workflow-скрипты находятся в `tests/integration/`. Запускайте их только при подключённой disposable DB и выставленных тестовых секретах. Не выполняйте backup/restore тест без явно disposable source и пустой restore target: скрипт `backup_restore_v278.py` требует отдельный флаг разрешения и удаляет только собственную тестовую БД/таблицу.

## Не подключать до отдельного согласования

Не включайте live Groq, Claude, DataForSEO, Google OAuth/GSC/GA4 или PayPal. Не совершайте реальные платежи. До отдельного этапа используйте только локальные данные, mock/fixture и provider-contract тесты.
