# Продолжение разработки AIVisiory — v467

## Исправление

Расширен read-only аудит USD-кошелька: он сверяет текущий доступный баланс с суммой `available_delta_cents` по всему ledger, проверяет числовые значения и защищает суммирование от переполнения. До этого аудит уже сверял зарезервированную сумму с активными операциями и completed top-up с платёжной записью, но мог не заметить независимое расхождение `wallet_accounts.available_cents` и истории изменений.

Добавлен [тест v467](../../tests/test_wallet_available_ledger_reconciliation_v467.php): на временном SQLite fixture согласованная последовательность top-up → reserve → settle проходит; изменение баланса и подмена ledger-события выявляются. SQLite здесь проверяет логику audit snapshot, не MySQL-транзакции.

## Регрессия

- Полный набор standalone PHP-тестов: **386 PASS, 1 PARTIAL, 0 SKIP, 0 FAIL**.
- Финансовые regression/hardening: PASS; release gates: **20/20**.
- 35 сервисных локальных сценариев: **35/35** positive, negative и oversized.
- Реальные HTTP loopback-проверки на PHP built-in server: публичные EN/RU/UA страницы и формы регистрации **9/9**; unauthenticated API auth **5/5**, дополнительные API method/auth boundaries **8/8**, security smoke v250 **3/3**. Это не проверка авторизованного RBAC/IDOR через MySQL.
- Apache 2.4.58 custom isolated config: `apache2 -t` — PASS. Запустить запросы через Apache не удалось: worker не может выполнить `setgid(www-data)` в sandbox (`Invalid argument`). Выполнение PHP под root не использовал.
- Реестр факторов: **349 уникальных записей**, structural integrity PASS. Индивидуальная полная сквозная сертификация остаётся **0/349**.
- Migration plan (read-only): **35 SQL-файлов** в порядке 001–032 и 039–041; статическая проверка — 63 SQL-оператора, 59 таблиц, 56 ссылок FK, статических ошибок нет. Пропуски 033–038 не заполнялись. Выполнение/повторное выполнение миграций на MySQL — NOT TESTED.
- Частичный тест — безопасный сетевой fetch: static guards PASS, live cURL в этой среде не выполнялся.

Полный машинный результат: `all_root_php_tests_v467.json`. Изменение финансового аудита описано также в `docs/BILLING_AUDIT.md`.
HTTP evidence: `http_smoke_v174.json`, `http_security_smoke_v250.json`, `api_auth_http_v265.log`, `api_boundary_http_v266.log`.

## Незакрытые работы

- MySQL 8.0.46 datadir инициализируется, но сервер завершает запуск из-за `UNIX Socket: Operation not permitted`; Docker daemon недоступен из-за запрета доступа к `/var/run/docker.sock`. MySQL-миграции и транзакции в этом прогоне не запускались.
- Повторные HTTP/RBAC/CSRF/IDOR, Apache/браузерные сценарии, V8.13 visual comparison и production restore/load tests не пройдены.
- Paid lifecycle, пользовательские возвраты после списания, лимиты расходов и полная сверка на MySQL остаются не принятыми. Платёжный адаптер и внешние интеграции не включались; целевая маржа 70% не подтверждена себестоимостью.
- У проекта сохраняются 35 сервисов и 349 факторов. Локальные тесты не повышают индивидуальные статусы факторов до PASS.

**Статус:** разработка продолжается; проект не готов к клиентскому production-запуску.
