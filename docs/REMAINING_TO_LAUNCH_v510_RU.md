# Полный остаток до завершения и запуска для клиентов — v510

**Решение сейчас: не запускать клиентам.** В коде есть значительная реализация и статические защитные механизмы, но текущая версия не имеет свежих тестов и сквозной приёмки. Результаты v492 — исторический baseline, они не подтверждают изменения v493–v510.

Ниже разделено, что я могу выполнить в проекте здесь и что требует MySQL/XAMPP, браузера, внешнего доступа, фактических данных или вашего отдельного решения. Можно продолжать статическую разработку, но при сохранении требования «без тестов» результат останется `FIXED_UNVERIFIED`.

## A. Могу исправить здесь в исходниках без доступа к вашей среде

1. **Статические дефекты текущего кода.** Продолжить чтение PHP/JS/SQL, контрактов и маршрутов; исправлять доказуемые несоответствия и записывать каждое как `FIXED_UNVERIFIED`. В v508–v510 уже устранены: устаревшая v505 схема формы, потеря неизвестных/дублированных dimension/header полей GSC/GA4, старые schema refs и ошибочный двухзначный масштаб `totalRevenue` для всех валют.
2. **349 строк требований.** Продолжить построчное source-to-code сопоставление по обязательному промпту: фактор, источник, алгоритм/threshold, пригодность, evidence, limitation, рекомендация, storage/UI/PDF, recheck, ACL и cost. Могу подготовить качественную статическую матрицу с `NOT_MEASURED/NOT_RUN`; без запуска по клиентскому циклу не могу объявить PASS.
3. **35 контрактов сервисов.** Уточнять для всех веток JSON schemas, required/optional, units, limits, provenance, error/empty/timeout shapes и пользовательские примеры как явно обозначенные fixtures/DEMO. Фактические клиенсткие примеры не выдумывать; accepted result examples требуют запуска.
4. **Оставшиеся импорты.** Новый bounded SERP snapshot JSON/CSV добавлен к `rank_tracking`; до запуска его ещё нужно проверить. Добавить/принять дополнительные GSC/GA4 варианты, content gap/cannibalization, link graph и report comparison; сохранить точный scope и отделять `USER_IMPORTED` от `DEMO`. Могу реализовать парсеры и контракты здесь; фактическую пригодность формата поставщика потом нужно принять на данных.
5. **Единый локальный HTML pipeline.** Статически свести извлечение видимого текста, title/H1/meta/canonical/JSON-LD, URL и ограничения для `LocalPageAnalyzer`, `LocalPageBundle`, `PageReportPipeline` и PageSet. До парных прогонов это рефакторинг без подтверждения эквивалентности.
6. **Клиентский evidence/recommendation contract.** Доработать поля source/period/unit/confidence/limitation, impact estimate, effort, dependency, evidence URL, lifecycle и recheck; исправлять локализованный вывод кабинета/PDF по исходникам.
7. **Score/cost/fail-closed/ACL статические документы и безопасные guards.** Поддерживать единый registry формул, `UNKNOWN_NOT_ZERO`, ограниченный projects-only allowlist, понятные состояния выключенных providers и эксплуатационные инструкции; не активировать реальные списания или интеграции.
8. **EN/RU/UA и accessibility по коду.** Добавлять отсутствующие переводы, labels, error states, focus/status semantics и адаптивные исправления, если дефект можно подтвердить по исходнику.
9. **Handoff и release документация.** Обновлять полную матрицу, blockers, install/recovery runbooks, clean ZIP и checksum; исторические аудиты не переписывать и миграции 033–038 не фабриковать.

## B. Не могу достоверно завершить или подтвердить без целевой среды/внешнего действия

1. **MySQL и phpMyAdmin/XAMPP у вас.** Здесь нельзя установить, какую версию MySQL реально использует ваш XAMPP/сервер, запустить вашу базу, применить миграции, проверить повторный запуск, ограничения, backup/restore, частичный DDL и recovery. Нужен отдельный disposable MySQL (не MariaDB) с phpMyAdmin либо доступ к вашей тестовой машине.
2. **HTTP и безопасность в рабочем окружении.** Требуются реально работающие Apache/PHP/DB и тестовые учётки двух пользователей/tenant/project для session, RBAC, CSRF, IDOR, SQLi, XSS, SSRF, exports, admin и queue/worker сценариев. Static reading этих доказательств не заменяет.
3. **Сквозная приёмка 35 сервисов.** Нельзя без запуска подтвердить реальный алгоритм, сохранение/повторное чтение, ACL, рекомендации, клиентский экран/PDF и повторную проверку каждого сценария. Сейчас `0/35` приняты.
4. **Сквозная приёмка 349 факторов.** Нужны репрезентативные реальные HTML/HTTP/межстраничные/импортированные источники и сохранённый результат, просмотр в кабинете и recheck на целевой среде. Статическая таблица не сертифицирует ни один фактор; сейчас `0/349`.
5. **Финансовый цикл.** Нужны MySQL concurrency и ledger assertions для quote/reserve/run/charge/release/refund/replay/reconciliation. Себестоимость поставщиков нельзя получить из кода или demo тарифа. До подтверждения unit cost нельзя обещать фактическую маржу 70% или запускать debit. Минимум пополнения остаётся $10.
6. **Внешние providers.** Groq, Claude, DataForSEO, Google OAuth/GSC/GA4, PageSpeed и PayPal нельзя вызывать/подключать до отдельного разрешения, действующих тестовых учётных данных и безопасного sandbox. Моки не подтверждают live connection.
7. **Браузер, мобильность, доступность и V8.13.** Нужен Chrome/Chromium/Safari/Firefox по целевому набору устройств для визуальных, клавиатурных и accessibility проверок. Прототип V8.13 найден, но сравнение макета с реальным сайтом не выполнено.
8. **Production инфраструктура.** Domain/DNS/TLS, секреты, production MySQL accounts, SMTP, cron/worker supervisor, monitoring, backups, alert routing, incident response and rollback должны быть настроены и проверены владельцем целевой инфраструктуры. Я могу подготовить инструкции и конфиги, но не могу доказать их работу без среды и доступа.
9. **Юридические/коммерческие решения.** Политика данных, сроки хранения, согласия, клиентские условия, цены, refunds, support SLA и допустимые provider расходы требуют утверждения владельца продукта; я могу проверить согласованность документов, но не утвердить их за вас.

## C. Полный упорядоченный план до клиента

| № | Работа | Кто/где | Условие завершения |
|---:|---|---|---|
| 1 | Утвердить текущие бизнес/UX/legal решения и точный список production providers | Владелец продукта + здесь | Решения сохранены в спецификации; живые providers отдельно разрешены или выключены |
| 2 | Развернуть изолированную PHP 8.x/MySQL/phpMyAdmin/XAMPP/Apache среду и зафиксировать версии/extensions | Целевая среда | Health/config evidence, без production credentials в архиве |
| 3 | Исследовать migration runner и gaps 033–038, проверить миграционный журнал и зависимости | Здесь статически + целевая MySQL | Причина gaps объяснена; clean apply/repeat/constraints/backup/restore успешно на disposable DB |
| 4 | Запустить PHP/JS/static/offline regression на v510, устранить выявленное | Целевая среда/CI | Текущий commit/version checks полностью зелёные; failures не скрыты |
| 5 | Проверить auth/session/RBAC/CSRF/IDOR/SQLi/XSS/SSRF/rate-limit/upload/export/admin/queue | Реальный локальный HTTP + тестовые users | Все required negative/positive checks с evidence и project isolation |
| 6 | Проверить wallet quote/reserve/run/charge/release/cancel/refund/replay/concurrency/recovery | Disposable MySQL | Ledger сходится, idempotency доказана, нет overdraft/double charge |
| 7 | Получить unit-cost evidence, оформить estimate/markup/TTL и утвердить цены | Provider cost docs + владелец | Смета не опирается на DEMO cost; целевая маржа 70% доказана по услугам |
| 8 | Доработать/принять 35 сервисных схем и end-to-end сценарии | Здесь разработка + локальный runtime | 35/35 путь input→algorithm→evidence→recommendation→persist→UI/PDF→ACL/cost→recheck принят |
| 9 | Построчно разобрать 349 факторов и затем принять локальные/import/provider ветки | Здесь статически + runtime evidence | Каждая строка имеет PASS/FAIL/BLOCKED/NOT_MEASURED с обоснованием; ни один PASS без сквозного evidence |
| 10 | Завершить полноформатные imports, включая SERP, GSC/GA4, page-set graphs and comparisons | Здесь разработка + fixture/provider data | Схемы/лимиты/period/units/dedupe/provenance/error states приняты |
| 11 | Свести HTML pipeline и cross-page analysis | Здесь разработка + сравнение прогонов | Одинаковый источник и версия дают сопоставимые evidence; scope sample виден |
| 12 | Свести findings, recommendations, score scope, history/recheck и PDF в единое клиентское представление | Здесь разработка + кабинет/PDF | Результат и рекомендации на одной странице; old/new/not measured сравнение корректно |
| 13 | Проверить EN/RU/UA, public site, cabinet, admin, keyboard/accessibility/mobile и V8.13 parity | Браузер/целевые устройства | Приняты скриншоты и accessibility/error/empty-state evidence |
| 14 | Проверить providers fail-closed, OAuth read-only, queues, TTL/cache/dedupe/budgets/retries/timeouts | Локально с mocks; live sandbox после разрешения | Нет ложного connected, duplicate paid dispatch или скрытого stale data |
| 15 | Проверить TLS/domain/secrets/least-privilege DB/log redaction/health/worker/backup/restore/rollback/incident runbooks | Production-like окружение + владелец | Restore/recovery drills и operational ownership документированы |
| 16 | Финальная regression, compliance check к исходнику и release bundle/hash | Целевая среда | Нет открытых критических blockers; итоговый PASS/FAIL/BLOCKED отчёт; только тогда production go/no-go |

**Статус сейчас:** доступны дальнейшие статические исправления и подготовка артефактов здесь. MySQL/HTTP/browser/provider/payment/production приемку выполнить без целевой среды, данных и разрешений нельзя. Не запускать клиентский трафик до пунктов 2–16 и решения go/no-go.


## Изменение в v510

Добавлен только bounded user-imported SERP snapshot к `rank_tracking` и его вывод в кабинет/PDF. Статусы приёмки — `NOT_RUN`; это не закрывает пункт 10 плана целиком. См. 17-этапную оценку статуса в `docs/FULL_DEEP_AUDIT_v510_RU.md`.
