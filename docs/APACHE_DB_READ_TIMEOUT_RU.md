# Предел бездействия MySQL-ответа в Apache

Локальный этап **3/3**,[receipt](../verification/apache-db-read-timeout-2026-11-16/receipt.json). В PHP CLI используемого image mysqlnd.net_read_timeout=86400, PDO::MYSQL_ATTR_READ_TIMEOUT отсутствует. Db::connect использует ATTR_TIMEOUT2 для подключения; это не ограничение ожидания SQL-ответа.

Кандидат infra/apache-pilot-budget.conf теперь задаёт `php_admin_value mysqlnd.net_read_timeout 10` внутри php_module. Это касается Apache/mod_php, не worker/CLI. Действующие контейнеры не перезапускались. Для другого image/SAPI нужна отдельная приёмка.

Собственный Apache прочитал фактическое значение10. Read-only SELECT SLEEP(14) дал безопасный тестовый HTTP503 за10.009s; новый Db::connect и readiness восстановились. Здоровые максимальные отчёты EN/RU/UA/save/read/replay прошли в том же контейнере.39Apache/35policy-negative checksPASS; CLI по-прежнему86400. Это не отключение MySQL и не сетевой blackhole, а управляемая задержка ответа SELECT.

SQL-probe хранится в tests/fixtures и подмонтирован **только** в собственном test-контейнере поверх существующего public/logout.php. Рабочий файл logout.php на диске не меняется. Fixture требует apache2handler,ENV=test,явный drill-flag и точную disposable schema; CLI/обычный runtime отказывает до подключения. Production endpoints, credentials и COMMIT не тестировались этим probe. Первая попытка с отсутствующим mount-target не запустила контейнер; setupFAIL/cleanup сохранены, после смены только test-mountpoint профильPASS.

Ограничения: timeout относится к бездействию чтения, не абсолютному времени запроса. Непрерывная передача пакетов, CPU-расчёты, lock wait, сеть и потеря подтверждения COMMIT требуют отдельной проверки. При timeout нельзя автоматически повторять изменяющую транзакцию: её результат может быть неопределён. Этот этап не меняет retry-код и финансовую логику. Для rollout ещё нужны workload-лимиты и эксплуатационная приёмка. Production/API/billingoff,0/35,0/349,NO_GO.
