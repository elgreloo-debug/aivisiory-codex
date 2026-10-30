# Установка AIVisiory в XAMPP: MySQL 8 и phpMyAdmin

Это инструкция для локального Windows XAMPP, а не запись о реально выполненной установке. Проект использует **MySQL 8**; phpMyAdmin — клиент управления базой, а не СУБД. MariaDB не является целевой базой этого handoff.

## Требования

- Apache 2.4 из XAMPP с `mod_rewrite`; `AllowOverride All` только для каталога проекта.
- PHP 8.x с `DOM`, `mbstring`, `PDO`, `pdo_mysql`, `curl`, `openssl`, `json`, `fileinfo` и `zip` согласно используемым маршрутам.
- MySQL Server 8.x и совместимая версия phpMyAdmin, настроенная на этот сервер.
- Не устанавливать Composer, Node, Laravel, Symfony, WordPress, React, Vue, Angular, Tailwind или jQuery.

## Установка и схема

1. Резервировать исходники и дамп существующей базы; распаковать проект в `C:\xampp\htdocs\aivisiory` (или согласованный document root).
2. В phpMyAdmin создать отдельную базу `aivisiory_dev` в `utf8mb4` и отдельного пользователя с правами только на эту базу. До принятой backup/restore процедуры не подключать production data.
3. Через локальный терминал проверить `SELECT VERSION(), @@version_comment;`; подтвердить MySQL 8, а не MariaDB. Включить нужные PHP extensions в `php.ini`, перезапустить Apache и проверить их в локальной панели.
4. Создать приватный env/config за пределами `public/`; заполнить DSN, DB user/password, encryption keys и base URL. Не включать реальные secrets в ZIP, web root или git.
5. Текущий порядок файлов перечислен в `config/migration_inventory_v501.json`: `001_foundation.sql` → последовательность `002`–`032` → `039_page_text_snapshots.sql` → `040_page_link_snapshots.sql` → `041_wallet_topups.sql` → `042_project_comparison_reports.sql` → `043_support_tickets.sql` → `044_user_notifications.sql` → `045_notification_membership_cascade.sql`. В реальном запуске авторитетен вывод `php scripts/migrate.php --plan`, который сортирует имена файлов; зависимости нужно сверить с каждым SQL до apply. Версий 033–038 в каталоге нет; не создавать и не перенумеровывать их.
6. Для отката восстановить snapshot до миграции; не полагаться на условный down migration. Сохранять перед применением дамп с датой/версией приложения, проверять восстановление на отдельной базе.
7. Для локального Apache установить `DocumentRoot`/Alias и rewrite base так, чтобы `/aivisiory/` маршрутизировался корректно; запретить HTTP доступ к `config`, `src`, `sql`, `tests`, `verification`, `docs`, env-файлам и backup.
8. Перед расписанием процессов отдельно согласовать worker/cron: определить lock/lease, таймаут, batch limit, повторный запуск, DLQ/recovery и мониторинг. До приёмки не считать наличие worker-кода работающим расписанием.
9. Health endpoints должны показывать состояние приложения, DB и миграций без credentials, SQL, stack traces или персональных данных. Если DB/secret недоступны, ответ должен быть fail-closed и не обещать готовность.
10. Проверить процедуру резервного копирования, восстановления, очистки тестовых данных и переключения environment до любых клиентских данных.

## Запрещённые предположения

- `phpMyAdmin` не заменяет MySQL Server и не доказывает его версию.
- Наличие env-переменной/credential не доказывает успешную OAuth/API/SMTP/PayPal связь.
- `migration --plan` не равен фактическому применению, повторному применению или rollback acceptance.
- Запуск PHP built-in server не равен Apache/rewrite/XAMPP acceptance.

На момент этого handoff установка MySQL/phpMyAdmin, применение миграций, recovery и Apache acceptance **не выполнялись**.

