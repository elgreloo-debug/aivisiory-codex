# Установка и повторение проверок v453

## Обновлённый стенд v465: MySQL + phpMyAdmin + PHP/Apache + Chromium

В проект добавлен воспроизводимый локальный стенд для Windows/WSL или Linux с Docker Desktop/Engine. MySQL — сервер БД; phpMyAdmin — веб-интерфейс к нему. Целевой сервер — MySQL; MariaDB не используется. По умолчанию используется официальный контейнер MySQL 8.4; при необходимости его можно заменить переменной `AIVISIORY_TEST_MYSQL_IMAGE`, например `mysql:8.0`. Политика приложения не ограничивает целевую БД только MySQL 8.4 и отклоняет MariaDB.

В PowerShell из каталога проекта запустить:

```powershell
.\scripts\run_mysql_test_stack.ps1
```

Скрипт создаёт только временные пароли, поднимает отдельную БД `aivisiory_integration_test`, запускает PHP-тесты, миграции, MySQL-интеграционные проверки, Apache и браузерную Chromium-проверку. Тестовые данные БД размещаются во временной файловой системе контейнера. Groq, Claude, DataForSEO, Google и платёжные API не подключаются. Отчёты сохраняются в новой папке `verification/v465/`; предыдущие версии отчётов не перезаписываются.

- Приложение: `http://127.0.0.1:8080/aivisiory/en/`
- phpMyAdmin: `http://127.0.0.1:8081/`; контейнер подключается тестовым пользователем `aivisiory_test`, у которого права только на тестовую БД. Пароль, заданный PowerShell-скриптом, хранится в переменной текущего терминала `$env:AIVISIORY_TEST_DB_PASSWORD` и не записывается в отчёты. Отдельный integration-admin доступен только контейнеру runner для проверок миграций и восстановления; веб-приложение им не пользуется.
- Остановить тестовый стек после просмотра: `docker compose -f infra/compose.integration.yml down`.

Текущая рабочая среда Codex не имеет Docker Engine/Compose и запрещает локальные Unix-сокеты, поэтому новый контейнерный стенд здесь статически проверяется, но запуск тестов MySQL/Apache/Chromium должен выполняться на машине с Docker Desktop/Engine. Не использовать production БД, данные клиентов или рабочие пароли.

Для Bash/Linux/WSL доступен аналогичный запуск `./scripts/run_mysql_test_stack.sh`.

См. текущий статус: `WORK_ACCEPTANCE_v453_2026-10-27.md`. Проект ещё не готов принимать платящих клиентов.

1. PHP 8.x с PDO MySQL, DOM, mbstring и остальными расширениями, указанными существующим preflight. Фактическая проверка здесь выполнена на PHP 8.3.6. Composer/Node для приложения не добавлялись.
2. Узнать фактический сервер через phpMyAdmin: `SELECT VERSION(), @@version_comment;`. phpMyAdmin — интерфейс администрирования. Не подменять целевой MySQL результатами тестов MariaDB.
3. Сохранить существующую БД и файлы конфигурации до обновления. Для проверок создать **отдельную** `aivisiory_integration_test`. Не использовать клиентов/рабочие платежи.
4. Секреты передаются переменными окружения. Не класть их в public или ZIP. Пример для Bash:

```bash
export AIVISIORY_DSN='mysql:host=127.0.0.1;port=3306;dbname=aivisiory_integration_test;charset=utf8mb4'
export AIVISIORY_DB_USER='your_disposable_test_user'
export AIVISIORY_DB_PASSWORD='your_test_password'
export AIVISIORY_DISPOSABLE_DB=YES
php scripts/migrate.php --plan
php scripts/migrate.php --apply
php scripts/migrate.php --status
python3 scripts/offline_gate_v453.py
python3 scripts/integration_gate_v453.py
```

`integration_gate_v453.py` создаёт только тестовые аккаунты и фиксирует результаты. Он не поднимает сервер БД: сервер должен уже работать. Для необязательного локального restore-drill задайте `AIV_TEST_ALLOW_DESTRUCTIVE=YES`; будет создана и удалена только `aivisiory_integration_restore_test`, при её наличии тест откажется продолжать. Пользователь тестовой БД должен иметь соответствующие права. Нужен Python 3 для тестового runner, не для работы SaaS.

Для Windows/XAMPP задайте аналогичные переменные через настройки среды/терминал и используйте фактический путь к `php.exe`. Не копируйте Linux-пути из сырых отчётов. Миграция 041 добавляет таблицу без начального баланса. Пропуски 033–038 преднамеренно не заполнены фиктивными файлами.

Локальная HTTP-проверка:

```bash
php -S 127.0.0.1:8080 -t public scripts/dev_router.php
```

Открыть `/aivisiory/login`, затем `/aivisiory/dashboard/wallet?lang=ru`. Для Apache нужен DocumentRoot `public` с корректным Alias/базовым путём `/aivisiory/`, mod_rewrite и разрешённым `.htaccess`. Не выставлять `docs`, `src`, `sql`, тесты или отчёты в открытый доступ. Настройка production на корне домена требует отдельной проверки базового пути.

Поддерживаются EN/RU/UA (`lang=en`, `lang=ru`, `lang=uk`; `ua` также принимается кошельком). История показывает доступные средства и резерв отдельно. Существующее соглашение проекта о времени — UTC; перед развёртыванием настройте UTC в PHP/сессиях СУБД и проверьте записи дат.

**Оплата намеренно отключена.** Подключение настоящего PayPal не активируется флагом окружения в этой сборке. Сначала нужен серверный адаптер, отдельное разрешение и интеграционная приёмка. Тестовый gateway находится только в tests и не должен становиться доступным через HTTP.

Сырые результаты — `verification/v453`. Для восстановления production необходима штатная проверенная процедура резервного копирования: тест PDO не является такой утилитой.
