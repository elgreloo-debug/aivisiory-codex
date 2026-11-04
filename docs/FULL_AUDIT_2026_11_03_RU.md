# Аудит AIVisiory — 3 ноября 2026

**Решение: NO-GO для клиентского production. Полностью принято 0/35 сервисов и 0/349 факторов.**

Проверена текущая рабочая копия: Git HEAD b9dc15a плюс незакоммиченные доработки
этой сессии. Реконструированный v523 — отдельный снимок коммита 7b39097;
текущие исправления не следует приписывать тому архиву.

Охват: все 14 разделов пользовательского плана, исходники/схема/конфигурация,
актуальная ограниченная PHP/MySQL/HTTP/JS регрессия и существующие evidence.
Это полный обзор состояния по плану, **не полная предметная сертификация**,
не pentest и не визуальная приёмка всех интерфейсов/PDF.

## Подтверждено в этом запуске

- 35 уникальных сервисов и 349 уникальных факторов сохранены.
- SHA-256 обоих неизменяемых документов требований и V8.13 совпадают с эталонами.
- PHP 8.3.36 в существующем Docker-образе; отдельный MySQL 8.4.13, новая disposable БД.
- Итоговая корневая PHP-регрессия: **417 PASS, 0 FAIL, 0 BLOCKED_ENV**.
- PHP lint: **821 файл, 0 ошибок**; синтаксис JS: **21 файл, 0 ошибок**.
- 35 отдельных ограниченных локальных сервисных сценариев PASS.
- 51 интеграционная проверка импортов PASS, включая синтетические 50 000 строк.
- Retention импортов: 9 PASS; lifecycle проекта: 6 PASS.
- Operations/backup/restore/alert spool: 12 PASS; операторские запросы: 18 PASS.
- DEMO paid workflow: 35 assertions PASS. Реальных платежей не было.
- Новый архивный интерфейс: 35 проверок DOM/локализации PASS; реальный HTTP: 15 PASS.
- Публичные маршруты: 84 PASS, 0 FAIL, 0 ENV_BLOCKED.
- Чистое применение и повтор миграций: 43 миграции, 69 таблиц, 72 FK.
- JS-тесты прежнего CSV/canonical/native reader, нового streaming и подтверждения архивации PASS.
- Streaming проверен на реальном JSON >16 MiB с 19 000 строками, точном воспроизведении,
  повторном чтении, лимитах и повреждённом хвосте до отправки первого пакета.

Журналы: `verification/audit-2026-11-03/`. Начальные два FAIL сохранены в
`php-tests.json`; после исправления — 417 PASS в `php-tests-final.json`.
Исторические файлы verification/audit после прогонов восстановлены; новый evidence
сохранён отдельно в `generated-evidence/`. PASS сценария не означает сертификацию сервиса.

## Найдено и исправлено сейчас

1. Подтверждение архивации использовало inline `onsubmit`, блокируемый CSP,
   и неэкранированные двойные кавычки JSON внутри HTML-атрибута. Заменено
   на `data-project-confirm` и внешний JS. Проверены cancel/confirm и посторонние формы.
2. Для `/project-archive`, `/project-archives`, `/project-restore` отсутствовали
   записи clean-route registry и rewrite rules. Реестр дополнен, public/.htaccess
   сгенерирован штатным скриптом, root fallback дополнен. Проверены реальные HTTP-запросы.
3. Страница архива была только EN. Добавлены EN/RU/UA, ссылка из dashboard,
   сохранение локали в формах/redirect, подтверждение восстановления, caption и scope таблицы.
   Это не означает полную визуальную/accessibility приёмку страницы.
4. Migration gates ожидали 42 миграции и завершались на 048, хотя 049 существует.
   Обновлены независимый ожидаемый список 001–032,039–049 и clean/repeat schema gate.
   Пропуск 033–038 сохранён.
5. На чистом MySQL init-скрипт использовал TCP во время bootstrap и, будучи sourced,
   передавал `set -u` entrypoint: запуск падал на unset MYSQL_ONETIME_PASSWORD.
   Используются socket и subshell для shell options. Локальная копия init-файла
   получила права чтения контейнером. Чистый старт подтверждён.
6. Продолжена начатая работа над canonical streaming JSON >16 MiB; сохранены
   серверные ограничения, replay и chunk budgets. Native Google JSON >16 MiB пока не реализован.

## Пробелы по всем 14 разделам

| № | Что уже есть | Чего не хватает | Что можно делать локально сейчас | Внешние зависимости |
|---|---|---|---|---|
| 1. 35 сервисов | Общий workflow, persistence, ACL, bounded service fixtures | Полные независимые success/empty/error/boundary/limits/time/replay матрицы по каждому branch; предметная цепочка рекомендаций и всех PDF/локалей | Расширять fixtures и контрпримеры, проверять расчёты/сохранение/права/UI/PDF/recheck | Реальные разрешённые источники после API; реальные обезличенные примеры |
| 2. 349 факторов | 58 ограниченных наблюдений: 51 inherited, 7 HTTP; 291 без независимого oracle | Независимые доказательства смысла/источника/алгоритма; полная цепочка всех 349 | Для 58 — отдельные oracle/контрпримеры; для 291 — спецификация источника/формулы, затем реализация и тесты | Внешние источники для зависящих от них факторов; принятые методики |
| 3. API/OAuth | PKCE/state/scopes, AES-GCM token storage, refresh CAS/rotation handling, resource binding, timeouts | Реальная авторизация/owner acceptance, freshness, quotas, retry/backoff, provider revocation и эксплуатация ключей | Mock contract/negative tests, bounded retry policy, проверка local disconnect/rotation races и UX ошибок | Google OAuth client/secret, зарегистрированный redirect, разрешённые GSC/GA4 resources, отдельный реальный acceptance |
| 4. Платежи | Wallet/reservations/internal refund, offline PayPal order/capture contracts, DEMO tests | Sandbox transport/credentials, verified webhooks/signatures, reconciliation/provider refund/disputes, принятая экономика | Offline transport/webhook/reconciliation/refund state-machine fixtures и реализация адаптеров | PayPal Sandbox account/secrets; себестоимость/цены/условия утверждаются владельцем; live отдельно |
| 5. Импорт | Canonical/CSV/native supplied data, atomic dedup/replay, новый canonical stream | Миллионные наборы, streaming native Google JSON, full dimensions/factors/recommendations, negative revenue/fractional conversions | Проектировать staging/aggregation/limits, добавить схемы и корректные money/attribution types, нагрузочные fixtures | Реальные обезличенные входы; пределы production ресурсов |
| 6. История/сравнение | Scope/source/version/currency/period/provenance guards; локализация metric reasons в HTML/PDF/JS | Полные срезы и методологическая совместимость, DST/timezone и неполная история; top-level причины | Матрица контрпримеров, явно выводить все причины, реализовать breakdown comparison | Принятые правила методики и реальные исторические данные |
| 7. UI V8.13 | Shared chrome, 84 route smoke, локализованный архив | Полный parity всех customer/admin/blog страниц, состояния, mobile, keyboard/focus/contrast/screen reader, Safari/Firefox | Доработка страниц и состояний, accessibility, Chromium/Firefox автоматизация при ресурсах | Реальный Safari/assistive tech и ручная визуальная приёмка |
| 8. PDF | Unicode/font export и существующие render checks | Структурная разметка PDF, tagged PDF/PDF-UA, reading order, визуальные эталоны 35×3 | Изменять renderer, формировать fixtures/visual regression и проверять текст/структуру | PDF/UA validator, screen-reader и ручная визуальная приёмка |
| 9. Данные | Архивация/восстановление проекта; удаление completed imported report владельцем; terminal metadata purge | Физическое project/account deletion, полный retention, legal hold, append-only audit событий/restore, установленная очистка | Спроектировать и реализовать dry-run deletion plan, legal hold, audit events, scoped purge, scheduler tests | Утверждение сроков/исключений/политики; целевое расписание и инфраструктура |
| 10. Устойчивость | Supervisor/recovery/cancellation, локальные health и alert spool; прежние bounded fault/soak evidence | Актуальная длительная нагрузка, многопроцессные гонки/worker loss/DB/network/container failure на согласованных ресурсах; доставка alerts | Новые fault-injection/concurrency/soak тесты, метрики ресурсов, health/logging проверки | Длительное окно/достаточный диск и production-like лимиты; каналы alerts |
| 11. Backup | AES-GCM snapshot, rotation/verify, изолированный restore; 12 текущих operations checks | Реальное расписание/offsite/доставка ошибок, регулярные drills, ключи/RPO/RTO/PITR/failover, большой restore | Тестировать corrupted/missing backups, scheduler/alert contracts, измерять local restore | Offsite, ключевой manager, утверждённые RPO/RTO и target architecture |
| 12. Оператор | RBAC/TOTP, поиск/фильтры/пагинация wallet, internal refund audit | Большие архивы/EXPLAIN/index acceptance, категории provider refunds/disputes, финансовая сверка | Генератор больших архивов, query plans/индексы по результатам, reconciliation fixtures и role tests | Принятые финансовые категории/права, реальные PSP statements |
| 13. Production без запуска | Readiness/runbook/threat checklist/Go-No-Go/pilot drafts | Реальная конфигурация домена/TLS/секретов/mail/roles, monitoring delivery, независимый security review, rehearsed rollback и политики | Конфигурационные шаблоны, threat model/negative security tests, staging runbook, release manifests | Домен/DNS/TLS/secret manager/mail/monitoring; владельцы и утверждение политик |
| 14. Пилот | План и ограничения | Реальные клиенты/feedback/support reaction/factual processing cost, финальное Go-No-Go | Тест-план, анкеты, метрики затрат и поддержки, процедуры разбора дефектов | Разрешённые клиенты/данные и отдельное согласование пилота; запуск сейчас не выполнялся |

## Важные уточнения, чтобы не переоценить готовность

- `src/Integration/ExternalIntegrationPolicy.php`: `APPROVED=[]`; сеть к реальным
  интеграциям закрыта приложением. В управляемом окружении не настроены provider secrets.
- `config/verified_fixed_prices.json`: services пуст. Реальные платные задания
  нельзя считать готовыми на основании DEMO проверки.
- Google disconnect локально не доказывает provider-side revocation. Timeouts есть;
  принятая quota/retry/backoff схема в текущем Google transport отсутствует.
- `BatchImport::MAX_ROWS=50000`, `MAX_BYTES=33554432`. Новый file limit 64 MiB
  не отменяет 32 MiB normalized limit. Большой Google envelope требует canonical conversion.
- Analytics::ga4 принимает integer conversions и неотрицательные integer revenue;
  negative revenue/дробная атрибуция требуют изменения модели, а не снятия одной проверки.
- В comparison локализованы причины отдельных missing metrics, но top-level
  `MISSING_PROJECT_SCOPE`, `IDENTITY_MISMATCH`, `MISSING_METRIC_PROVENANCE`,
  `NO_COMPARABLE_METRICS` не имеют полного пользовательского вывода во всех слоях.
- `ServiceWorkbench/Pdf.php` создаёт Catalog с Pages, без StructTreeRoot/MarkInfo:
  обычный Unicode PDF нельзя объявлять tagged PDF или PDF/UA.
- Архивация только скрывает проект из списков. Данные остаются; access guards
  не превращают архив в запрет анализа по прямому ID. Это надо явно определить
  в lifecycle policy. Restore очищает archived_by/archived_at; append-only событий нет.
- operations.cron.example — пример для ручной установки. Наличие строки в нём
  не подтверждает работающий scheduler. Alert spool не доказывает email/offsite delivery.
- Старые factor matrix measurement_status отражают более ранний срез; 58/291
  подтверждаются добавленными v518_case, а не базовой колонкой. Ни один статус не повышен.
- README/main handoff ссылались преимущественно на v520 и 42 миграции. Добавлен
  текущий audit pointer; версии и исторические результаты нужно различать.

## Рекомендуемая очередь следующей локальной разработки

1. Закрыть top-level comparison explanations в EN/RU/UA для HTML/JS/PDF и проверить
   существующие guard branches, не меняя persisted reports.
2. Создать независимые oracle/контрпримеры для 58 частичных факторов; выбрать первые
   source-independent factors для полной цепочки. Заполнять factor acceptance ledger.
3. Добавить streaming Google envelope и реальный memory/cancellation benchmark;
   затем отдельно спроектировать server staging для 1M строк. Не поднимать лимиты вслепую.
4. Ввести lifecycle policy, legal-hold/audit model, dry-run удаления проекта/аккаунта;
   после согласования retention — scoped purge и scheduler.
5. Начать tagged PDF и повторяемую визуальную/accessibility проверку 35×3.
6. Операторский большой архив/EXPLAIN, актуальные queue fault/concurrency проверки,
   контролируемый soak и backup restore с измеренными временем/объёмом.
7. Параллельно подготовить sandbox adapters, mock quota/retry/reconciliation/refund
   и эксплуатационные шаблоны; реальные интеграции требуют перечисленных доступов.

Это последовательность, а не оценка «всё можно доделать за один запуск».

## Воспроизведение и ограничения среды

Использован Compose project `aivisiory-audit-20261103` с приватным
`.local/audit-2026-11-03.env` и отдельным томом. Секреты не выводились и в отчёт не входят.
Команды audit runner: `python3 scripts/run_local_audit_20261103.py baseline|followup|final`.
Его нужно запускать внутри runner с disposable DB flags из compose.cloud.yml.
Проверки baseline были выполнены эквивалентным временным wrapper; raw logs сохранены.
Итоговый final wrapper запускается из сохранённого scripts/ файла.

На хосте PHP отсутствует. Docker доступен через разрешённый локальный socket.
Два сбоя чистого старта и исчерпание диска были реальными результатами этого аудита;
неудачные одноразовые стенды очищены, успешная новая тестовая БД сохранена.
Длительный soak, новые container/network fault cases, Apache rewrite/browser visual,
Firefox/Safari/screen-reader, внешние API/OAuth/PayPal/live и production не запускались.
HTTP проверки выполнялись PHP dev router; это не доказательство Apache rewrite execution.

Реестры работ: `verification/audit-2026-11-03/services-35-backlog.csv` и
`factors-349-backlog.csv`. Приложенные source candidates не являются verified sources.
