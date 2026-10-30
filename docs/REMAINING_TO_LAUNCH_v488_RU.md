# AIVisiory — оставшиеся задачи до клиентского запуска (v488)

Статус: **NOT READY FOR PRODUCTION**.

## P0

1. Поднять воспроизводимую среду MySQL 8 + PHP/Apache + phpMyAdmin и повторить migrations, backup/restore и authenticated HTTP. v488 смог подтвердить offline/SQLite/guest HTTP; текущий sandbox блокирует MySQL socket и Apache config.
2. Для всех 35 сервисов пройти индивидуальный цикл source/input → algorithm → evidence → persistence → customer render → recommendation → changed-input recheck → ACL/cost/errors. Текущий generic pipeline — 35/35 контрактных случаев, но E2E сертификация 0/35.
3. Для всех 349 факторов отдельно подтвердить источник, применимость, вычисление, доказательства, ограничения, сохранение, customer output, рекомендацию, recheck, ACL и стоимость. Сертификация 0/349.
4. Утвердить allowlist/контракт дополнительных dataset для `/api/tables/{dataset}`. Сейчас endpoint безопасно поддерживает только `projects`; неизвестные наборы закрыты.
5. Провести свежие DB-backed security tests на MySQL/Apache для tenant/IDOR/CSRF/XSS/SSRF, exports, jobs и admin.

## P1

6. Browser/mobile EN/RU/UA E2E сайта, кабинета и админки; проверка доступности, пустых/error states и security headers.
7. Сравнить реальные страницы с сохранённым оригиналом V8.13.
8. Проверить DB-backed blog locales и отдельные статьи.
9. Завершить operational admin actions и локализацию EN/RU/UA.

## P2

10. Проверить production finance: quote/reserve/settle/release, $10 top-up minimum, idempotency, concurrency, refunds, reconciliation, cost accounting и target margin 70%. Live payments и providers выключены до отдельного разрешения.
11. Проверить очереди, cron, retry/backoff, deduplication, limits, monitoring, backups/recovery, TLS/secrets и нагрузку.
12. После закрытия обязательных пунктов прогнать release regression и подготовить production runbook.

## Текущее evidence v488

- PHP 393/393, offline gate 25/25, PHP lint 730/730.
- SqlPager isolation/pagination: SQLite 12 assertions PASS.
- `/api/tables/{dataset}` anonymous HTTP: 3/3 PASS; route map 85.
- Public static pages: 75 PASS, 0 FAIL, 3 blog routes blocked without DB.
- MySQL/Apache/browser integration не выполнена в текущем окружении; DB evidence v486 — историческое.
- 35 сервисов: 0 E2E-certified; 349 SEO факторов: 0 E2E-certified.
