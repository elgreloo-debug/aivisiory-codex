# AIVisiory — проверяемый аудит текущей ветки, 2026-11-19

**Срез:** commit `7cd4f57e1a39c203828fd0265421f3e75d1c9a7c`, ветка `work/offline-audit-20261119`. Проверено: реестр `config/authorized_local_31_20261117.json`, `docs/CODEX_PROGRESS.md`, `docs/CURRENT_STATUS_RU.md`, `docs/FIRST_PILOT_ACCEPTANCE_RU.md`, `docs/FULL_AUDIT_v522_RU.md`, `docs/OFFLINE_CI_PROGRESS_2026_11_19_RU.md`, CI run 44488459514. Это evidence-based gap audit, **не** исчерпывающий построчный аудит всех файлов и не ручная браузерная сертификация.

## Факты CI
- Run 44488459514: SUCCESS, три jobs: offline-regression, tenant-scope-mysql, wallet-mysql-integration.
- В этом цикле устранены несовместимые с актуальным строгим контрактом тестовые fixtures `tests/import_comparison_v515.php` и `tests/report_comparison_v514.php`; `tests/report_comparison_reason_text_v522.php` теперь извлекает видимый Unicode из PDF вместо поиска UTF-16 hex в бинарном PDF.
- Подтверждение ограничено сценариями в workflow; не включает полный runtime/production/API/browser/manual/35×349 acceptance.

## Непосредственные блокеры — P0
1. **Полная приёмка 35 сервисов и 349 факторов отсутствует (0/35, 0/349).** Требуются независимые oracle, негативные случаи, evidence→advice→UI/PDF, ACL, storage, recheck по каждому. Наличие bounded smoke не закрывает контракт. Реестр №23/24 OPEN.
2. **Пилот decline/P05 — NO_GO.** Не завершены полная критериальная сверка, ручные Safari/screen-reader/PDF, подтверждение источников; №2 PARTIAL, №12 PARTIAL. `docs/FIRST_PILOT_ACCEPTANCE_RU.md`.
3. **Security review не завершён.** Доказаны отдельные tenant/membership SQL predicates и revocation paths, но не все application authorization/CSRF/import/secrets/cancellation/headers; №5 PARTIAL, №21 OPEN. Нельзя интерпретировать как найденный эксплуатируемый CVE.
4. **Не приняты все входы и семантика импортов.** Схемы/валюты/timezones/corrections, большие datasets, результаты факторов и рекомендаций не прошли полные критерии №7/8/9. Исторический аудит отмечает целиком читаемый браузером JSON до 16MiB и aggregate/preview ограничения; перепроверить на текущем коде перед объявлением активного дефекта.
5. **Реальная финансовая цепочка не принята.** CI MySQL wallet idempotency/reconciliation успешен, но цены/округления/refunds/reporting полным набором не приняты; PayPal Sandbox/webhooks/provider refunds/invoice отдельно. №22 OPEN. Никаких live charges.
6. **Восстановление на разрешённой инфраструктуре не подтверждено.** Restore drill требует отдельной maintenance-конфигурации; app-user не расширять, wildcard ALL PRIVILEGES отклонён. Offsite/PITR/RPO/RTO/production rollback не подтверждены. №30 OPEN, `docs/RESTORE_RUNBOOK_2026_11_06_RU.md`.

## Функциональные/UX пробелы — P1/P2
7. **История/сравнение**: хранение filters/dimensions, различия currencies/timezones/versions, все HTML/client/PDF EN/RU/UA не приняты по №10/11. Отдельные regression tests PASS.
8. **Локализация**: нет полного инвентаря ключей/ошибок/состояний EN/RU/UA; №14 PARTIAL. Извлечение одного PDF reason не доказывает весь PDF.
9. **Админские архивы и операторские роли**: не закрыты согласованный объём, query plans/indexes, least privilege/denials/audit; №20/21 OPEN.
10. **UI и доступность**: loading/error/empty/offline/retry/mobile, keyboard/focus/ARIA, ручные Safari/Firefox/screen-reader и визуальный PDF/PDF-UA не приняты; №13/15 OPEN, №25 PARTIAL.
11. **Публичные страницы и SEO**: маршруты имеют bounded regression, но полный canonical/hreflang/sitemap/robots/internal-links/header audit не завершён; №26/27 OPEN. Ранее отмечено неполное единообразие Security::headers на публичных маршрутах — проверить текущий список перед исправлением.
12. **Блог**: 12 тем, все локали, CTA, дубли и внутренние ссылки не приняты в полном объёме; №28 OPEN. Отдельные blog tests PASS.
13. **Аналитика**: events/dedup/consent на тестовом транспорте не приняты целиком; №29 OPEN.
14. **Документация готовности**: реестр №31 PARTIAL, статусные документы разновременные; старые отчёты содержат исторические сведения и не заменяют актуальную evidence матрицу.

## Авторизованные 31 пункта
8 COMPLETE_LOCAL (№1,3,4,6,16,17,18,19); 6 PARTIAL (№2,5,12,14,25,31); 17 OPEN (№7,8,9,10,11,13,15,20,21,22,23,24,26,27,28,29,30). Не считать этот подсчёт процентом готовности продукта.

## Приоритет исправления
1. Полный локальный acceptance одного pilot service/P05 и его факторов с независимыми оракулами, реальным MySQL application ACL и импортной цепочкой; потом масштабировать 35/349.
2. Полная локальная безопасность и tenant/operator application-level MySQL интеграция; CSRF/import limits/headers/worker cancellation.
3. Импорт №7–9, история/сравнение №10–11, finance №22 на изолированной MySQL с доказательствами, не smoke-only.
4. EN/RU/UA, UI/SEO/blog/analytics и runbooks, с отдельными ручными и внешними gates.
5. Настоящие OAuth/provider/PSP и production/DR/pilot проверки только после отдельного разрешения.

**Решение:** NO_GO. Не подключать реальные API, не публиковать, не активировать реальные платежи и не изменять `main` по одному успешному CI. Каждую задачу закрывать только после полного `completion_condition` и актуального доказательства.
