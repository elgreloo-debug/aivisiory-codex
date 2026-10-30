# Остаток до клиентского запуска — состояние v505

**Статус: NOT READY FOR CLIENTS.** v505 включает статическую сверку источников по 349 строкам, вложенные input contracts для 35 сервисов, acceptance cases `NOT_RUN`, новые импортные формы и inventory оценок. Это не сквозная сертификация и не acceptance целевой среды.

## Остаток работ

Статическая v505 разработка также добавила переключение ветвей форм `search_intent`, `mobile`, `monitoring` и контекстные схемы для project-owned baseline. Наличие этих UI/JSON схем не считается принятой работоспособностью: браузер и целевой рантайм не запускались. Перечень ниже остаётся обязательным.

1. Построчно провести содержательную проверку факторов A–P: данные → алгоритм → evidence → ограничения → рекомендации → сохранение/чтение → UI/export → повторный анализ → project ACL → цена. Для каждого фактора, требующего внешних/межстраничных данных, оставить `NOT_MEASURED`, пока источник не появится. Сейчас 0/349 certified.
2. Для всех 35 сервисов закончить вложенные output/error/empty/timeout контракты, проверить уникальные ветви, права, стоимость, источники, периоды, сохранение и повторную проверку. Сейчас 0/35 certified.
3. В v505 добавлены bounded same-origin internal-link graph для выбранного 2–20 page set, sample delta и кандидатный PDF export; acceptance UI/PDF остаётся `NOT_RUN`. Остались SERP import/analysis, импортируемые link graph bundles, provider-native GSC/GA4 JSON, content-gap/cannibalization provenance и comparison envelopes с period/source/method. Ни одна из этих ветвей не объявляется готовой до acceptance.
4. Объединить DOM/evidence/version contract между локальными HTML pipelines. Общая проверка URL/байтов не обеспечивает одинаковые извлечённые данные.
5. Свести прочие recommendation producers; проверить status transitions, dates, confidence, effort, dependencies, unknown cost, source evidence и verification method во всех выходах.
6. Проверить все score-like формулы и UI: versioning, thresholds, period comparability, missing-data states, deterministic ordering, distinction readiness/measured outcome. Не добавлять общий score.
7. Принять клиентские страницы и экспорт в EN/RU/UA, клавиатурную доступность, фокус/ошибки/status, мобильные размеры и соответствие утверждённому прототипу V8.13.
8. Выполнить runtime fail-closed acceptance для OAuth, providers, SMTP, PayPal и worker; secret presence не должно становиться статусом connected.
9. Применить projects-only Table API allowlist в MySQL HTTP acceptance; остальные dataset закрыты.
10. Установить в отдельной XAMPP среде совместимые PHP/MySQL/Apache/phpMyAdmin компоненты; проверить все реальные миграции, повторное применение, backup/restore и worker recovery. Не создавать 033–038.
11. Провести безопасность на целевой среде: auth/session, RBAC, CSRF, IDOR, SQLi/XSS, project/user isolation, export, queues и admin routes.
12. Проверить финансовый workflow, price/cost/margin, reservation, charge/release/refund, idempotency, concurrency, budgets и reconciliation. Реальные цены/списания выключены до принятой себестоимости и отдельного разрешения интеграций.
13. Проверить весь цикл всех 35 сервисов и каждой из 349 строк с evidence IDs; только после этого обновить acceptance matrix и launch gate.
14. Production операционка: домен/TLS, secrets, monitoring/alerts, backup/recovery, cron/worker, log retention, incident runbook и privacy/legal review.

## Ограничения текущей сверки

- 349 строк в v505 имеют буквальный кодовый индекс и source-scope ориентир; категория и совпадение ID не доказывают соответствующий алгоритм.
- Вложенные input contracts v505 сопоставлены со статическими validators, но output/error shapes остаются частично кандидатными.
- Page-set CSV может передавать только сохранённые в проекте URL ID и HTML; полного сайта не обходит.
- SERP, внешние APIs и реальные billing dispatch не подключены.

Тесты и целевая среда не запускались для кода v505. v492 и более старые аудиты — исторические результаты и не подтверждают v493–v505. Текущая сертификация: **0/35 сервисов, 0/349 факторов**.
