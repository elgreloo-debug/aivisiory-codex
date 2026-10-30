# Порядок завершения AIVisiory — после разработки v478

## P0 — среда и обязательная приемка

1. Зафиксировать чистую копию текущего v478 и развернуть отдельную PHP 8.x + MySQL 8.x/PDO MySQL среду с DOM, mbstring, pdo_mysql и phpMyAdmin. В MariaDB/Oracle результаты не переносить как доказательство MySQL.
2. Прочитать фактический migration inventory. Проверить применение, повторное применение, ограничения, restore и rollback в disposable DB; отсутствующие 033–038 оставить отсутствующими, пока source-of-truth не объяснит разрывы.
3. Провести API и HTTP security acceptance: session, auth, RBAC, CSRF, IDOR, SSRF/DNS/redirect, SQLi, XSS, tenant/project isolation, exports, jobs и admin маршруты.
4. Пройти проверку результата локального анализа: HTML input → factor observations → recommendation evidence → DB tenant scope → unified page → исправленный HTML → recheck. Проверить весь цикл как минимум для каждого фактически используемого пути; факторное принятие вести отдельно.
5. Исполнить 35 сервисов как request → real algorithm/source → evidence → recommendation → persistence → customer display → recheck. Отдельно проверять нет данных, malformed, error, timeout, permission denied и повторную операцию.
6. Для всех 349 canonical факторов заполнить уникальную запись PASS/FAIL/BLOCKED с входом, источником, алгоритмом, доказательством, клиентским результатом, ACL/стоимостью и перепроверкой. Сейчас все BLOCKED.

## P1 — стоимость и интеграционная готовность

7. Проверить финансовый цикл в конкурентной MySQL среде: quote, explicit consent, reserve, run, settle/release, возврат, повторные события, crash recovery, manual reconciliation и ledger. Подтвердить минимум пополнения $10 и целевую маржу 70% через актуальные закупочные цены и зафиксированные версии цен.
8. Проверить дедупликацию, кеш/TTL, ресурсные лимиты, батчи, rate limits, неизвестный исход платного вызова и отсутствие слепых повторов.
9. AI mentions: согласовать бизнес-контракт. Агрегированный entity/platform мониторинг и prompt-by-prompt измерение — разные продукты; выбрать источник/вывод до раскрытия функции клиенту.
10. После отдельного разрешения подключать реальные Groq, Anthropic, DataForSEO, Google OAuth/GSC/GA4 и PayPal в sandbox/staging по одному поставщику. Пока не подключать.

## P2 — клиентский запуск

11. Провести браузерный walkthrough публичного сайта, одного клиентского интерфейса и админки: EN/RU/UA, mobile, ошибки, формы, exports, клавиатура/доступность; сопоставить с оригинальным V8.13.
12. Утвердить privacy/terms, возвраты, условия оплаты, описание ограничений отчетов, support процесс и локализацию юридических текстов.
13. Подготовить production secrets management, HTTPS, backup/restore, мониторинг, alerting, rate limit, release rollback, incident runbook и доступы операторов.
14. Только после gates выше подготовить launch candidate и финальное решение о production.

## Ограничение текущей версии

v478 содержит непроверенные изменения кода. Тесты/lint/HTTP/browser/MySQL/API не запускались по указанию отложить проверки. В платформенной админке добавлена read-only `/admin/readiness`; маршрут, роли, языки и браузерный вывод требуют HTTP/browser acceptance. 35 сервисов: 0 E2E certified; 349 факторов: 0 E2E certified. Production/client launch: NOT READY.
