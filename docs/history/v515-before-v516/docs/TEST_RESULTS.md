# Текущие проверки — v515

- 402 root PHP suites: PASS, FAIL=0, BLOCKED_ENV=0.
- 35 индивидуальных bounded local service integration cases: valid/save/read/replay/recheck/empty/secret rejection/revoked access и PDF EN/RU/UK.
- 38 hand-expected local HTML observations, 20 negative cases, 38 missing-evidence cases.
- 28 проверок mock financial workflow: confirmation/settlement concurrency, expiry/replay/refunds/cancel/uncertain RUNNING/recovery; точное число в paid-workflow.json.
- Ограниченная очередь 50 локальных заданий: успешный drain, повторный drain=0; это не production capacity test.
- Existing offline и MySQL/HTTP integration gates, account/wallet races и PDO logical restore: PASS; см. gates.json и integration_runs.json.
- Публичный браузер: 479 assertions EN/RU/UA × 390/768/1280, keyboard navigation, locale path, без неожиданных console errors. Клиентский сценарий:219 PASS, включая подготовку/отмену задания через UI; точные итоги: browser-authenticated.json. Отдельно фиксируется ожидаемый отказ неподтверждённой цены.
- Lint PHP/parse Python+JSON, immutable hashes,35/349 registry counts,39 migrations и349-row MySQL persistence: final-checks.json/release-checks.json.

Evidence: verification/v515/. Исторические evidence сохранены. Ошибочный gate-1.log и gates-before-test-correction.json сохранены вместе с успешным корректирующим прогоном; browser JSON содержит финальные результаты. Полная service/factor/provider/production сертификация отсутствует. Ограничения и незавершённые ветви подробно перечислены в AUDIT_v515_RU.md, раздел3.
