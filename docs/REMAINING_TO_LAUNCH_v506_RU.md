# Остаток до запуска клиентам — handoff v506

**Статус: NOT READY FOR CLIENTS.** Статическая разработка v506 уточнила ограниченные CSV-нормализаторы и создала triage-профиль для 349 факторов. Ни один фактор или сервис не получил сквозную приёмку.

## P0 — продуктовая точность

1. Содержательно разобрать 349 факторов построчно: точный источник, алгоритм/порог, evidence, применимость, ограничения, recommendation, persist/read, UI/PDF, recheck, ACL и стоимость. Использовать triage только как список кандидатов.
2. Проследить все 35 сервисов до точных выходных, пустых, ошибочных и timeout ветвей; добавить реальные принятые примеры только после исполнения producer. Сейчас 35 кандидатов, 0 принятых примеров.
3. Реализовать нормализацию provider-native GSC/GA4 JSON, полного SERP, import graph bundle и report comparison. v506 покрывает только ограниченные CSV и помечает provenance как импортированный.
4. Принять новые CSV ветви после реального запуска, включая rank context, GSC period/position, cannibalization и competitor/content-gap period. Acceptance-файл содержит 13 `NOT_RUN` сценариев.
5. Выравнять HTML pipeline: `LocalPageAnalyzer`, `LocalPageBundle`, `PageReportPipeline`, `PageFeatures`. Не считать одинаковый input validator общим extraction algorithm.
6. Сверить все recommendation producers, legacy bridges, score consumers, сравнение истории и recheck; неизвестные source/cost/impact должны оставаться неизвестными.

## P1 — платформа и UX

7. Подтвердить статические и runtime-потребители cost assumptions и fail-closed статусов providers, SMTP, OAuth, PayPal, queues/workers; наличие секретов не равно connected.
8. Подтвердить projects-only Table API ACL и пользовательскую/проектную изоляцию; новые dataset не открывать без tenant ACL.
9. Продолжить EN/RU/UA, доступность, labels/focus/live errors, адаптивную верстку и сравнение с утверждённым V8.13.
10. Завершить XAMPP/PHP/MySQL/phpMyAdmin/Apache инструкции и runbooks. Миграции 033–038 не создавать фиктивно.

## Обязательные проверки перед клиентским запуском

Приёмка новых изменений и предыдущих незакрытых требований: PHP/JS статическая проверка и регрессия, MySQL миграции и restore, HTTP security/auth/RBAC/CSRF/IDOR/SQLi/XSS, финансы/идемпотентность/сверка, весь цикл 35 сервисов и 349 факторов, браузер EN/RU/UA/мобильный, фоновые задачи и production operations. Эти проверки не выполнялись в v506.

Текущая сертификация остаётся **0/35 сервисов и 0/349 факторов**. Архивная целостность не означает готовность проекта; клиентский запуск пока не обоснован.
