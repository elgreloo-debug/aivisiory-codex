# Полный список работ до клиентского запуска — v508

**Текущий статус: NOT READY FOR CLIENTS.** Список отсортирован по зависимостям; выполнение начинается с базовой среды и затем последовательно закрывает продуктовую приёмку. В текущем этапе тесты были отложены.

## P0 — среда и выпуск изменений

1. Развернуть отдельную чистую PHP 8.x + MySQL (не MariaDB) БД с phpMyAdmin/XAMPP, Apache rewrite/vhost, DOM, mbstring и PDO MySQL. Сохранить версии, env template и отсутствие секретов в архиве.
2. Разобрать миграционный runner и файлы 001–032, 039–045: выяснить, почему отсутствуют 033–038, не создавая фиктивные миграции. Выполнить на disposable MySQL clean apply, повторный запуск, проверку ключей/FK/indexes, backup/restore и runbook частично выполненного DDL.
3. Запустить PHP/JS/SQL/JSON статические проверки и существующий regression suite на текущем v508; исторические результаты v492 не переносить на этот код.
4. Повторно принять исправления v508 для `FormSchemas`, GSC/GA4 unknown/duplicate dimensions и metric headers; закрыть ошибки, найденные при запуске.

## P0 — защита аккаунта, проектов и денег

5. На реальном HTTP с двумя пользователями/tenant/project проверить login/logout, session rotation/expiry, RBAC, CSRF, IDOR, SQL injection, XSS, SSRF, upload parsing, report/PDF/CSV links, exports, admin routes, queue/worker и rate limits.
6. В MySQL проверить wallet quote→reserve→run→charge/release/cancel/failure/refund/reconciliation, concurrent requests, duplicate callbacks/events, idempotency conflict/replay, rounding, negative-balance guard, ledger integrity и восстановление после падения.
7. Подтвердить unit cost/uncertainty/TTL/markup для каждого тарифицируемого действия; проверить минимум top-up $10, target margin 70%, estimate display, budgets и запрет платного dispatch при неизвестной себестоимости. Не использовать demo price как cost evidence.
8. Проверить PayPal только в безопасном sandbox после отдельного этапа разрешения; live payment не включать до отдельного согласования.

## P0 — пользовательская ценность и корректность анализов

9. Закрыть все 35 сервисов сквозными проверками: профильный ввод/импорт, источник, алгоритм, границы и пустые/ошибочные/timeout состояния, evidence, рекомендации, сохранение и повторное чтение, экран/PDF, ACL, цена/себестоимость, повторный запуск. Сохранить данные, но не реальные секреты.
10. Для всех 349 факторов сделать содержательную строку матрицы: точный source/profile; measured vs not-measured; применимость; конкретный algorithm и threshold; evidence; ограничение/confidence; recommendation; save/read/UI/PDF; recheck; user/project ACL; cost. Отдельно классифицировать локальные, импортные и внешние источники.
11. Реализовать недостающие ограниченные provider/import форматы: полный SERP, GSC/GA4 JSON профили, конкурентные ряды, content gaps, cannibalization, internal link graph и report comparisons. Проверить schema/date/unit/duplicates/limits/encoding и отделить `USER_IMPORTED` от `DEMO`. Никаких live providers без отдельного разрешения.
12. Объединить `LocalPageAnalyzer`, `LocalPageBundle`, `PageReportPipeline`, `PageFeatures` extraction: одинаковые правила видимого текста, title/H1/meta/canonical/JSON-LD, URL, provenance, version, limits и error shape.
13. Довести page set до явного scope/coverage; проверить duplicate/text compare, internal links, content gap и cannibalization на переданном наборе. Не называть выборку полным crawl.
14. Унифицировать клиентское представление findings/recommendations в кабинете и PDF на одном экране результата: краткая сводка, метрика/единица/период, source/trust, evidence, limitation, recommendation, cost/effort/confidence, status и recheck. Сохранить требование показывать результат и рекомендации вместе.
15. Сверить recommendation producers/consumers, lifecycle, IDs, evidence, persistence, legacy bridge, project ownership, history/recheck and PDF. Удалить только обещания/шаблоны, которые не обеспечены данными; не гарантировать uplift.
16. Зафиксировать score methodologies и все consumers: formulas/weights/version/missing data; readiness отдельно от measured outcome; не создавать общий SEO score без спецификации.
17. Проверить saved baseline/new report comparisons: same source/method/version/period/scope; changed/unchanged/not measured; доступ к собственному проекту; отсутствие данных не считать исправлением.

## P1 — интерфейсы, интеграции и операции

18. Browser acceptance публичного сайта, клиентского кабинета и админки: EN/RU/UA, forms, validation, errors, no-data/loading states, navigation, single result+recommendation page, PDF/export and keyboard/accessibility/mobile.
19. Визуально сравнить сайт с `docs/design/AIVisiory_PUBLIC_SITE_DESIGN_PROTOTYPE_v8_13.html`; сохранить screenshots/evidence and deviations. Прототип есть в архиве, но сравнение не выполнено.
20. Проследить fail-closed конфигурацию всех integrations: Google OAuth/sign-in/GSC/GA4, Groq, Claude, DataForSEO, PageSpeed, PayPal, SMTP, queues. Credential presence не равна подключению; ошибки без утечки secrets. OAuth scopes read-only.
21. Отдельно согласовать и затем проверить реальные sandbox/external integrations и безопасные расходы; до этого только моки/DEMO data и no live calls.
22. Проверить deduplication, cache freshness/TTL, batching, budgets, rate/time/memory limits, retries/backoff/circuit break, worker locking, idempotency и отсутствие повторного платного вызова.
23. Завершить runbooks: install, deploy, environment validation, secrets, migration/rollback/recovery, backup/restore drill, cron/worker, health checks, monitoring/alerts, log retention/redaction, incident response.
24. Проверить юридические/public flows: privacy, terms, contact/support, consent/cookies, account deletion/data retention/export and locale consistency.
25. Пройти итоговую регрессию и сформировать release evidence: source version, migration state, acceptance matrices, 35-service/349-factor decisions, security/finance/performance reports, known blockers, clean package and SHA.

## P2 — запуск и наблюдение

26. Запускать production только после обязательных gate: MySQL migration/recovery; security; finance; 35/35 service acceptance; factor matrix без ложных PASS (все обязательные строки измерены или корректно NOT_MEASURED с обоснованием); browser/locale/accessibility; monitoring and rollback.
27. После ограниченного запуска контролировать ошибок/очереди/затраты/маржу/пользовательские результаты, иметь rollback и process для клиентских reports, refunds, incidents and data requests.

**В v508 остаётся:** 35/35 сервисов и 349/349 факторов не сертифицированы; новая логика не протестирована.
