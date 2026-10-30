# Осталось до тестовой приемки и запуска — v475

## P0 — сначала тестовая среда
1. В Codex открыть zip v475; подтвердить MySQL 8.x и PHP 8.x + PDO MySQL/DOM/mbstring/cURL/OpenSSL, не MariaDB. Создать отдельную пустую тестовую базу и резервную копию.
2. Прочитать API protocol guide и проверить schema/manifests, затем запускать тесты только в отдельной согласованной Codex-фазе. Новые изменения v475 сейчас не прошли lint/test.
3. Применить миграции с чистой базы и повторным прогоном только согласно миграционной политике проекта; проверить rollback/backup. Не создавать поддельные migrations 033–038.
4. Проверить контрактные mock сценарии: положительный/пустой/ошибочный JSON, 401/403/404/409/413/429/5xx, timeout, malformed response, duplicated event/callback, provider price unknown. Фикстуры маркировать DEMO.

## P1 — безопасность, деньги, сервисы
5. Проверить MySQL-backed RBAC/CSRF/IDOR/tenant isolation, URL SSRF, session/OAuth state/PKCE, секреты, административные и фоновые маршруты через реальные локальные HTTP запросы.
6. Сквозно проверить кошелек и ledger: quote → reserve → execute → settle/release/refund, идемпотентность и параллельность; минимум пополнения $10, округление, reconciliation; расход DataForSEO/LLM отделить от комиссий платежа; подтвердить целевую 70% маржу актуальными тарифами.
7. Для каждого 35 сервисов пройти вход → алгоритм → source/evidence → recommendations → tenant-scoped save/read → клиентский экран → recheck. Текущие сервисы PARTIAL_UNVERIFIED.
8. Для всех 349 факторов создать и заполнить факторную матрицу PASS/FAIL/BLOCKED по данным, применимости, algorithm, evidence, limitations, persistence, UI, recommendations, recheck, RBAC, price. Критерий сквозной PASS обязателен; сейчас 0/349.
9. Проверить очередь/дедупликацию/cache/batch/timeouts/provider quota/cost limits без лишнего тарифицируемого retry; платные провайдеры сначала тестировать только контрактными моками.

## P2 — интерфейс и production
10. Браузерная приемка единого кабинета, сайта и админки на EN/RU/UA, мобильных размерах, формах, ошибках, публичном SEO и доступности. Оригинальный V8.13 прототип должен быть доступен для проверки визуальной идентичности.
11. Экспорт, PDF/CSV, история, monitoring, уведомления и восстановление фоновых задач.
12. После отдельного разрешения: подключать sandbox/live Groq/Anthropic/DataForSEO/Google/PayPal по одному провайдеру; начать с read-only и лимитированного бюджета. Перед реальным приемом ввести alert/kill switch, сверку счета и ограничение затрат.
13. Проверить deployment secrets, HTTPS, backup/restore, monitoring/log retention, incident/rollback и юридические материалы; после acceptance лишь тогда принимать production-ready решение.

**Не запускать live API, PayPal sandbox/live или OAuth клиентов без отдельного разрешения владельца. Тесты были намеренно оставлены Codex-фазе.**
