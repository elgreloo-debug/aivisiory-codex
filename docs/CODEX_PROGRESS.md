# Краткий журнал Codex — 15 ноября 2026

## Согласованный порядок дальнейшей работы

Владелец утвердил [план P0–P4](LAUNCH_PRIORITY_PLAN_RU.md):34 группы со ссылками на все45 задач. Следовать важности, а не только простоте закрытия. При нужде во внешнем доступе/реальных данных/документах/решении сообщать точную потребность; независимые локальные задачи продолжать. Правило закреплено в AGENTS.md, очередь ссылается на план.

## Последний этап P0: PHP ↔ MySQL — 15 ноября

Отдельный локальный пакет **4/4 (+4)**: диагностика, bounded connection retry, новое PDO перед due-задачей scheduler, DB readiness/Compose policy. [Область](../config/db_recovery_stage_20261115.json), [проверки](../verification/db-recovery-2026-11-15/receipt.json), [инструкция](PHP_MYSQL_RECOVERY_RU.md).

MySQL имел restart=no, scheduler 11 перезапусков. У существующего MySQL без остановки установлен unless-stopped. Историческая причина остановки не доказана; текущий OOM=false не исключает прошлого события. На диске около467MiB, контейнеры/тома не пересозданы.

Db::connect: максимум3 новых соединения, timeout2s, backoff250/500ms только2002/2003/2006/2013. Бизнес-SQL/транзакции не повторяются. Scheduler открывает новое PDO перед каждой due-задачей; отказ сохраняется безопасно, RUNNING/NEEDS_REVIEW защиты сохранены. Долгоживущий scheduler не перезапущен: rollout после проверки отсутствия backup. Compose SQL/app readiness и runner depends_on валидированы, но текущие healthchecks не заменены.

PASS:11 retry-policy,9 actualMySQL recovery,8 real scheduler/backup,11 scheduler-state,21 vendor cases, Compose contracts, реальный delayed TCP relay, DB_READY/DB_NOT_READY. Общая БД не останавливалась; только собственный PDO, временные scheduler fixtures и локальный backup. Внешние API/реальные списания0.

Предыдущий пакет queues/resources4/4 сохранён: per-project offline/SEO2pending/1active отдельно, bounded CLI256MiB, prepared container512MiB/CPU1/PID32/tmpfs16MiB;6PHP/44browser/21Docker PASS. [Receipt](../verification/project-queues-resources-2026-11-13/receipt.json). Профиль приложения не применён. Открыты rollout, диск/DB/backup quotas, worker interruption/cgroup OOM recovery/endurance и client row/source bytes preflight. Полные0/35,0/349 не изменены.

## Уточнение правил экономии

Приложенный AGENTS.md сопоставлен с действующими инструкциями. Принята классификация SIMPLE/STANDARD/CRITICAL, устранена обязательная остановка между уже порученными задачами и убран дублирующий список экономии из корня с сохранением подробностей в CODEX_EFFICIENCY_RU.md. Проверены только изменённые документы; приложение/тесты/Docker/API не запускались. Счётчик decline остаётся **7/8 (+0)**, ручная приёмка открыта. Точная экономия кредитов без usage/тарифа не измерена.

## Ранее подтверждённые локальные этапы

Подробности прежних записей сохранены в истории Git; исходные артефакты и sealed receipts не удалялись. Это ссылки на отдельные ограниченные области, не полная приёмка.

- Row cap10000 для batch/large/native под AIVISIORY_PILOT_LIMITS=YES, по умолчанию выключен. Границы/rollback/replay/finish проверены: [receipt](../verification/pilot-row-limits-2026-11-12/receipt.json). Прочие pilot limits не приняты целиком.
- Формы обычного/большого импорта показывают активные лимиты EN/RU/UA и связанные file hints: [batch](../verification/batch-limit-page-2026-11-12/receipt.json), [large](../verification/large-limit-page-2026-11-12/receipt.json). Source/canonical bytes не взаимозаменяемы.
- Batch API: безопасные локализованные ошибки, allowlist полей и освобождение session lock: [HTTP/MySQL](../verification/batch-import-http-2026-11-12/receipt.json). Клиент передаёт lang и использует message через textContent: [Chromium](../verification/batch-client-errors-2026-11-12/receipt.json).
- Блог: sitemap, published hreflang, SSR fallback, атомарный draft import: [receipt](../verification/blog-seo-import-2026-11-12/receipt.json). Related invalid-slug starvation/empty section: [receipt](../verification/blog-related-contract-2026-11-12/receipt.json). Фильтры убраны по указанию владельца: [receipt](../verification/blog-no-filters-2026-11-12/receipt.json); не возвращать.
- Инвентаризация/CTA/выбранные таблицы/локали/доступность: [пакет](BLOG_PACKAGE_2026_11_12_RU.md).18 черновиков/6 групп не опубликованы;12 тем не приняты редакторски, найденные повторы остаются в работе. Полный реестр: [24направления](../config/master_requirement_review_20261112.json).

## Сохранённое состояние и ограничения

- Полная приёмка **0/35 сервисов и 0/349 факторов**,146 bounded/203 unproven. Наличие маршрутов или пройденные scoped тесты не повышают полный статус. [Baseline r22](../verification/acceptance-control-2026-11-10-r22/summary.json).
- Production dispatch/клиентские списания выключены; verified_fixed_prices.json пуст. Бесплатный пилот/retention baseline выбран, но не является доказательством применения всех runtime настроек. [Текущий статус](CURRENT_STATUS_RU.md).
- Groq реально проверен в Actions worker через GitHub Secret:24 запроса,13718 reported tokens, reference estimate3670microUSD — не invoice. Текущие bounded EN positives9/9 составлены из нескольких запусков; полный смысл, RU/UA/negative/boundary, постоянный deployment worker, invoice и длительная эксплуатация остаются открытыми. [Receipt](../verification/groq-worker-live-2026-11-11/receipt.json), [остаток](GROQ_CLOSURE_RU.md).
- Аудит PHP baseline510PASS/9FAIL/12BLOCKED_ENV:девять падений исправлены и проверены адресно; все 12 blocked профилей имеют отдельные DB-прогоны. Это не новый единый 531PASS. [Аудит](PROJECT_AUDIT_2026_11_12_RU.md).
- Последние закрытые дефекты:metadata canonical raw/encoded URL syntax иguards content UTF8/NUL/sentenceText≤2MiB. Проверенные valid алгоритмы сохранены. [Metadata](METADATA_LOCAL_ACCEPTANCE_2026_11_12_RU.md), [content receipt](../verification/content-input-guards-2026-11-12/receipt.json).
- Сохранённые HTML/PDF дополнительно проверены без rerender:216 сверок/21 пара,60artifact hashes, negative numeric/zero-baseline cases. [Receipt](../verification/saved-text-oracles-2026-11-12/receipt.json).

## Следующий шаг и блокеры

В [фиксированном этапе](DECLINE_STAGE_CHECKLIST_RU.md) закрыто7/8;осталась ручная доступность/PDF-UA. Машинные локальные пункты закрыты;дляручного пункта нужен подходящийбраузер/screen-reader ифактическийпротокол,неAPI. Приоритеты иscope не менять молча. Дляследующей локальной работы внешние доступы не нужны. Ручнаядоступность/PDF-UA/actualSafari может требовать подходящегооборудования/прохождения;реальныйисточник остаётся внеэтого локальногоэтапа.


Следующие доступные P0: client row preflight и серверная проверка исходных байтов; полный порядок — в плане приоритетов. Если нужна помощь владельца, назвать задачу, точные данные/права и цель проверки; секреты в чат не просить. Пока зависимая задача заблокирована, продолжать независимую разрешённую работу.

## Экономия

13 ноября добавлены10 правил в [CODEX_EFFICIENCY_RU.md](CODEX_EFFICIENCY_RU.md), ссылка закреплена в AGENTS.md. Журнал сокращён до рабочего состояния; подробности доступны в Git/receipts. Это историческое дополнение к правилам; результаты текущего рабочего пакета приведены выше.

Дополнительная финансовая регрессия общего Db::connect: 35 paid-workflow assertions PASS на синтетических данных (batch3); настоящие средства не использованы.
