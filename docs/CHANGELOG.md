# v521

Customer-controlled deletion for completed supplied GSC/GA4 aggregate reports, scoped to the current user/project and protected from ordinary reports. Trusted retention purge for cancelled/expired import session metadata; no automatic cron. 9 disposable-MySQL checks and the v520 final gate pass. Full report: AUDIT_v521_RU.md.

# v520

Supplied native Google GSC/GA4 batch adapters, metadata inspection/autofill, global rowCount and source flags, context/header binding, JSON key order fix, URL-prefix boundary guard and legacy reader compatibility. Full report: AUDIT_v520_RU.md.

# v519

Bounded batch GSC/GA4 aggregate imports: streamed CSV,canonical JSON chunks,atomic replay/dedup,50k-row limit,resume,cancel,TTL/cleanup,shared reports/PDF and scoped ACL. Details and remaining tasks:AUDIT_v519_RU.md.

# v518

Operator search/pagination, filtered per-operation audit, read-only terminal UI; HTTP304/Location/headers/timing correctness.58 bounded factorIDs, full certification0. Report:AUDIT_v518_RU.md. Historicalv517 preserved.

# v517

Клиентские DEMO workflow/job history, операторские возвраты с атомарным аудитом, CSV/сопоставимость,35 отрицательных service branches,25 factor boundaries, container/DB faults, расширенная нагрузка и проверяемая ротация резервных копий. Полный перечень: AUDIT_v517_RU.md.

# v516 — 29 октября 2026

Добавлены local deadline supervisor и terminal reconciliation,2MiB durable input store (миграция046), live job tracker/result/refund history, intentional recheck,35 bounded semantic oracles, native GSC/GA4 JSON/source context,14 imported factor observations и WebP/AVIF declarations. Расширены public/blog shared V8.13 chrome и authenticated styles, улучшены читаемые PDF. Добавлены private alert spool, AES-GCM logical backup/isolated restore и400-job/4-worker test. Полный отчёт: AUDIT_v516_RU.md. Production NO-GO; ограничения/остаток перечислены явно. Документы v515 сохранены в history/v515-before-v516.
# Локальная корректность и доступность — v522.1

- Исправлена общая V8.13-оболочка внутренних публичных страниц: в footer добавлена реальная локализованная ссылка на `/faq`, не изменяя неизменяемый prototype. HTTP-аудит всех 84 статических маршрутов EN/RU/UA проходит.
- Добавлены локализованные понятные тексты причин несопоставимости отчётов EN/RU/UA и самостоятельный тест на раскрытие причины периода.
- Эти изменения не сертифицируют PDF/UA, все 35 сервисов или 349 факторов и не подключают внешние источники.

# Security headers для асинхронного блога — v522.2

- `public/blog_more.php` использует общий `Security::headers()` вместо единственного `X-Content-Type-Options`. JSON-ответ получает CSP, запрет framing, строгую referrer policy и permissions policy вместе с `Cache-Control: no-store`.
- Локальная HTTP-проверка публичной страницы подтверждает security headers; маршрутный аудит остаётся 84 PASS, 0 FAIL.

# Понятные причины несопоставимости в HTML — v522.3

- `ServiceWorkbench\\View` отображает локализованный текст причины для каждой не измеренной или несопоставимой метрики, сохраняя исходный код в сохранённом report JSON.
- Проверка охватывает EN/RU/UA mapping, HTML-отображение RU/UA и существующие границы currency/project/period/provenance.

# Понятные причины несопоставимости в PDF — v522.4

- PDF exporter локализует reason code для каждой несопоставимой метрики перед рендерингом, не меняя persisted report JSON.
- Проверка подтверждает Unicode-представление текста в самом PDF, а также сохраняет существующую проверку границ сравнения.

# Понятные причины в динамическом workbench — v522.5

- JavaScript-rendered сохранённые и новые отчёты заменяют reason codes в comparison paragraph на EN/RU/UA объяснение. Изменяется только DOM-представление; persisted JSON и блок исходного ввода остаются без изменений.

# Production-артефакты без deployment — v523

- Добавлен проверяемый runbook deploy/rollback, monitoring/alerts, RPO/RTO/backup, threat model и Go/No-Go для пилота. Документ не разрешает deployment и не заменяет реальные acceptance checks.

# Обратимое архивирование проекта — v523.1

- Dashboard owner/admin показывает подтверждаемое CSRF-защищённое действие архивации. Архивный проект пропадает из рабочих списков; evidence, отчёты, финансовая и audit-история не стираются.

# Lifecycle integration — v523.2

- Migration 049 применена к disposable local MySQL. Интеграционный тест подтверждает запрет member, архивацию owner, audit-поля и исключение проекта из списков owner/member; fixture teardown также проверен.


# Причины несопоставимости — 3 ноября 2026

HTML, динамический workbench и PDF показывают EN/RU/UA объяснения четырёх верхнеуровневых отказов от сравнения: project scope, identity mismatch, missing provenance, no comparable metrics. Проверяются реальные ветки compare, текст PDF и неизменность исходных отчётов. См. COMPARISON_REASONS_2026_11_03_RU.md и verification/comparison-reasons-2026-11-03.

# Большие native JSON, факторные oracles, lifecycle audit и tagged PDF — 3 ноября 2026

- Потоковые supplied GSC/GA4 JSON >16MiB, в том числе metadata после rows.
-195 новых независимых assertions для58 частичных факторов; certification не повышена.
- Migration050: atomic archive/restore audit, idempotent transitions, localized owner/admin cursor history.
- ServiceWorkbench tagged PDF structure с устойчивыми абзацами;109 PDFs/237pages проверены независимыми parser/geometry tools, без PDF/UA certification.
- Signed GA4 net revenue и точные fractional key events до6 decimals, persistence/replay/export и overflow rollback.
- См. LOCAL_DEVELOPMENT_2026_11_03_RU.md;44 migrations, production NO-GO.
