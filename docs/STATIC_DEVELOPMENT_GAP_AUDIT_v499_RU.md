# Статический аудит незавершённой разработки AIVisiory — v499

**Дата:** 28 октября 2026 г.  
**Решение:** разработка и клиентский запуск не завершены.  
**Проверки:** тесты, lint, HTTP, браузер, MySQL и внешние API в рамках этого аудита не запускались.

## 1. Объём и метод

Сверены актуальная инструкция `AGENTS.md`, обязательная спецификация `docs/PAGE_ANALYSIS_REQUIREMENTS_SOURCE.txt`, соответствие `docs/MANDATORY_PROMPT_COMPLIANCE.md`, v492 machine audit и сервисная/факторная матрицы, актуальные handoff-документы v497–v499, реестр `config/services.json`, основные каталоги `src/`, клиентские и административные страницы, SQL migrations, финансы и политика внешних интеграций. Это статический обзор кода и артефактов. Наличие класса или маршрута не принималось за рабочий end-to-end-сценарий.

Последний полный проверочный срез — v492; он предшествует изменениям v493–v499. Изменение `search_intent` в v497–v499 обнаружено в исходном коде, но не тестировалось. Этот аудит не обновляет старые результаты тестов и не присваивает новый PASS.

## 2. Общий статус

| Область | Статус по доступным данным | Что это означает |
|---|---|---|
| Реестр сервисов | 35 сервисов | Все присутствуют в реестре; полнота результата каждого сервиса не подтверждена. |
| Сквозная сертификация сервисов | 0/35 | Ни один сервис не подтверждён полным сценарием от источника до клиентского результата и повторной проверки. |
| Реестр факторов | 349 факторов, 16 категорий A–P | Требование покрывает сайт, бизнесовые данные, внешние источники, UX и аналитику. |
| Сквозная сертификация факторов | 0/349 | Нельзя заявлять полное внедрение, даже если отдельный фактор извлекается из HTML или тестировался как компонент. |
| Последняя факторная матрица | v492: все 349 `BLOCKED` | Её старые классификации реализации не являются актуальной проверкой v499. |
| Финансы | Кошелёк, quote, reservation/settlement и аудитные компоненты присутствуют | Demo quote не разрешает списание; MySQL 8 финансовый цикл после v492 не принят. Маржа 70% не подтверждена. |
| Внешние интеграции | Live-вызовы запрещены центральной политикой | Groq/Claude, DataForSEO, Google OAuth/GSC/GA4 и PayPal остаются вне запуска без отдельного разрешения. |
| Production | NOT READY | Нужны целевая среда, MySQL 8, Apache, браузерная приёмка, финансовая и security-проверки. |

В матрице v492 для 349 факторов были сохранены прежние неподтверждённые метки: 198 `NOT_IMPLEMENTED`, 114 `PARTIALLY_IMPLEMENTED`, 36 `NEEDS_CONNECTION`, 1 `MOCK_ONLY`. Их нельзя выдавать за актуальные точные числа: матрица версиями не догнала код, и все строки имеют `current_acceptance_status=BLOCKED`.

## 3. Сервисный реестр: полный список и незакрытая часть

Статическая матрица v492 делила сервисы на 22 частичных локальных, 9 fixture/mock-only, 3 подготовительных и 1 требующий подключения/реализации. В v497 добавлен локальный точный token-overlap путь для `search_intent`, поэтому по исходному коду он теперь относится к локально-частичным; это не меняет сертификацию и ещё не отражено в старой матрице. Статически получается 23 частичных локальных пути, 9 mock-only, 2 подготовительных и 1 history/connection gap. **Все 35 остаются без полного E2E-подтверждения.**

| Текущий статический класс | Сервисы | Что ещё требуется разработать |
|---|---|---|
| Частичные локальные (23) | `page_seo`, `technical_seo`, `metadata`, `content`, `content_gaps`, `search_intent`, `mobile`, `schema`, `images`, `internal_links`, `broken_links`, `indexability`, `robots_sitemap`, `ctr_opportunities`, `ranking_opportunities`, `conversion_opportunities`, `decline_detection`, `growth_opportunities`, `action_plan`, `fix_verification`, `post_fix_impact`, `monitoring`, `reports` | Полнота контрактов и данных, профильные формы импорта, доказательства, точность рекомендаций, сохранение/повторное открытие, повторный анализ и ограничения источников. Для `search_intent` — только буквальное совпадение токенов, не поисковое намерение. |
| Mock/fixture-only (9) | `keyword_recommendations`, `gsc_queries`, `rank_tracking`, `competitor_analysis`, `ai_mentions`, `pagespeed`, `backlinks`, `gsc`, `ga4` | Реальные transport-адаптеры запрещены без отдельного разрешения. Без них можно завершать схемы импорта/нормализации, полноту fixtures, ошибки/таймауты/пустые данные и объяснимые ограничения. |
| Подготовка, без полного алгоритма (2) | `ai_page_analysis`, `geo_readiness` | Для AI-анализа — согласованные модели/адаптеры и ограниченная стоимость; до отдельного разрешения возможен только локальный детерминированный поднабор. Для GEO нужно разделить локальную готовность контента и реально наблюдаемое присутствие. |
| История / связь / реализация (1) | `history` | Определить и закрыть единый контракт истории, объединяющий сохранённые результаты сервисов и анализов, проверив tenant/user/project scope и переходы из клиентского интерфейса. |

Примечание: `geo_readiness` помечен в v492 как preparation-only; наличие его в HTML-dispatch не доказывает самостоятельную завершённую локальную услугу. Поэтому приведённая разбивка — кодовая классификация для планирования, не новая приёмочная матрица. Количество всех сервисов фиксировано: 35.

## 4. Факторные области: полный перечень и что не завершено

Ниже перечислены все 16 категорий из обязательной спецификации. Число в скобках — факторы категории. Каждый пункт требует связки «применимый источник → определённый алгоритм → evidence → рекомендация → сохранение/показ → recheck → ACL/cost». Где данных нет, ответ должен быть `NOT_MEASURED`/`NEEDS_CONNECTION`, а не искусственный ноль или score.

| Категория | Кол-во | Что остаётся разработать или подключить |
|---|---:|---|
| A. Technical SEO | 35 | Развести HTML-наблюдения, предоставленные HTTP/crawl capture и внешне проверяемые URL/robots/sitemap/redirect/indexability. Описывать непроверенные rendered DOM, Googlebot, soft 404, доступность и цепочки. |
| B. On-Page SEO | 32 | Полный page-text evidence: структура, покрытие пользовательских целевых запросов, FAQ/сущности, свежесть/источники и сравнение нескольких заданных страниц; не применять универсальную keyword density или word-count норму. |
| C. Core Web Vitals и производительность | 22 | Импорт и provenance для field/lab данных; отдельные p75/RUM и lab-показатели. Статический HTML не измеряет LCP/INP/CLS. Без браузера/PSI нельзя сертифицировать визуальную и runtime производительность. |
| D. E-E-A-T, качество и доверие | 21 | Наблюдаемые авторские/компанейские сведения, контактные/legal страницы и source provenance. Репутацию, опыт и фактическую точность нельзя автоматически выставлять числовым SEO-фактором без достоверных источников и human review. |
| E. Internal Linking и архитектура сайта | 17 | Работа по явно заданным URL/HTML наборам, граф, путь от root, анкоры, orphan candidates с sample scope. Полный сайт-wide orphan/crawl depth невозможен без разрешённого набора страниц/краулера. |
| F. Off-Page SEO | 15 | Импорт backlinks/mentions с датой, источником, единицами и dedup; live backlink provider запрещён. Токсичность и качество домена требуют осторожного объяснения, не произвольного score. |
| G. AI Visibility / GEO / AEO | 30 | Развести готовность страницы для ответа и наблюдаемое появление в ответах. Нужны воспроизводимые задания/источники, цитирование и дата наблюдения; live AI/SERP вызовы запрещены. Локально можно анализировать структуру/цитируемость текста без обещания AI visibility. |
| H. Conversion Rate Optimization | 32 | Реальные события/сессии/конверсии, контрольные периоды, сегменты, revenue provenance и экспертная интерпретация. Без event data/экспериментов нельзя утверждать причинный uplift. |
| I. UX/UI и пользовательское поведение | 18 | Отделить HTML-эвристики доступности от реального взаимодействия, мобильного viewport, клавиатуры и поведения. Нужны браузерные сценарии и V8.13 visual comparison. |
| J. Search Intent и конкурентный анализ | 19 | Для `search_intent` завершить только bounded local lexical evidence, а intent classification/competitor evidence оставить требующим внешних/переданных данных. Подготовить import contract для query, competitor page, period и source. |
| K. SERP Optimization и CTR | 18 | Требуются SERP/GSC данные и период/страна/device. Проверить title/snippet hypotheses отдельно от фактического CTR, не обещать клики без контрольных данных. |
| L. Structured Data | 15 | Полный локальный validator: JSON-LD синтаксис, выбранные schema profiles, required/recommended properties, типы и actionable evidence; внешняя валидность и rich result eligibility не утверждать без соответствующего источника. |
| M. E-commerce и B2B SEO | 22 | Product/category/merchant/availability/pricing/feed inputs, B2B-атрибуты и семантика складских данных. Требуются явные user imports; не выдумывать ассортимент, цены или наличие. |
| N. Local и International SEO | 15 | Локальные поля и hreflang declarations в предоставленных страницах; расширить language/region validation. Профили организаций, GBP/локальные листинги и reciprocal targets требуют данных, которых сейчас нет. |
| O. Analytics и Attribution | 18 | Устойчивые импортеры GSC/GA4/CRM, маппинг конверсий/каналов/периодов и воспроизводимые attribution formulas. Live Google connection остаётся заблокирован. |
| P. Growth Opportunities | 20 | Источник каждого opportunity, ожидаемый эффект как диапазон/гипотеза, effort/cost/confidence/dependencies и связь с реальными бизнес-метриками. Не выдавать приоритет без данных за подтверждённый revenue impact. |

Точные имена всех 349 строк и их предыдущие source/gap notes находятся в [матрице v492](../verification/v492/FACTOR_349_STATUS_MATRIX_v492.csv). Она историческая и не должна быть объявлена матрицей текущей сертификации v499.

## 5. Разработка, которую можно делать без запуска тестов и live-сервисов

Эти задачи могут быть написаны как code/docs changes в изолированном режиме. До последующего тестирования они останутся **непроверенными**.

### P1 — основная продуктовая разработка

1. Обновить актуальную service/factor traceability: строки спецификации → источник → конкретный кодовый путь → ограничения → UI → persist/read/recheck; сохранить 349 строк, не сокращая их до факторов с кодом.
2. Для всех 35 сервисов зафиксировать точные JSON input/output schemas, required fields, source/provenance, bounded limits, failure/empty/timeout shape и пример пользовательского результата. Не превращать mock в реалистичные фактические данные.
3. Доработать профильные формы Service Workbench вместо общего JSON-only ввода: URL/HTML, query, keyword/competitor import, GSC/GA4 CSV/JSON, backlink/PageSpeed/AI observation imports, local report comparison. EN/RU/UA и явные схемы импорта.
4. Сформировать общий client evidence view: краткая сводка, метрика и единица/период, источник/доверие, finding, recommendation, limitation и recheck link. Сейчас service workbench показывает универсальные metrics/recommendations и сериализованный `detail`; новому `search_intent` тоже нужен аккуратный видимый evidence panel вместо опоры на JSON details.
5. Развить `search_intent` только в bounded local scope: запрос/термины, точные совпадения по полям, ясно обозначенные отсутствующие варианты и пользовательские целевые страницы. Не называть это семантической классификацией. Следующий этап требует выравнивания UI/error states и матрицы, не тестового PASS.
6. Согласовать один основной HTML evidence pipeline между `LocalPageAnalyzer`, `LocalPageBundle` и page-report path: одинаковые правила видимого текста, title/H1/meta/JSON-LD, URL/provenance, ограничения и версия. Уменьшить риск разных результатов в разных сервисах.
7. Закрыть локальные HTML-подмножества факторов A/B/L/I/N: понятный rule registry, evidence fields, узкие рекомендации, условия NOT_MEASURED и ссылки на повторный анализ. Не ставить оценки факторам, требующим внешнего/межстраничного источника.
8. Дополнить cross-page обработку только предоставленных пользователем наборов: page-set duplicate/text comparison, internal linking graph, cannibalization/content-gap import. Явно показывать охват выбранной выборки, не называть его полным crawl сайта.
9. Сформировать import-normalizers для групп mock-only сервисов: GSC queries, GA4 metrics, backlinks, SERP/rank, PageSpeed и AI mentions; проверять поля/даты/единицы/дубликаты и отмечать `USER_IMPORTED`, fixtures — `DEMO`.
10. Ввести catalog of cost assumptions и versioned estimate explanations без включения платного dispatch: source/TTL/cost basis/uncertainty/markup. Не включать реальные списания и не менять тарифы без себестоимости.
11. Доработать клиентскую историю/повторную проверку: сохранённый baseline, новый report, сопоставимые source/period, поля changed/not changed, ссылки на evidence и владение проектом. Отсутствующие источники не должны значить «исправлено».
12. Довести рекомендации до полного контракта спецификации, где поля ещё отсутствуют или применяются общими шаблонами: бизнес-эффект как оценка, effort, confidence, dependencies, cost, status/timestamps, version, evidence source и verification method. Не генерировать гарантированный uplift.
13. Документировать/кодировать score computation: transparency, weights, version history, missing-data handling, readiness отдельно от measured outcome. Сначала сверить существующие score classes, не заводить дублирующий global score.

### P2 — платформа и операционная готовность

14. Зафиксировать allowlist/ACL контракт `/api/tables/{dataset}`. Сейчас проектная таблица — единственный разрешённый набор; прочие наборы остаются закрытыми до спецификации tenant/user/project scoping и output shape.
15. Подготовить production/XAMPP setup files: точная установка MySQL 8 + phpMyAdmin, PHP 8 extensions, Apache rewrite/vhost, env/secret template, migration order/rollback/backup, cron/worker, health endpoints и recovery runbook. Не менять версии 033–038.
16. Добавить configuration validation и fail-closed сообщения для выключенных providers, SMTP, OAuth, PayPal и фоновых jobs. Не показывать «подключено» только по наличию credential.
17. Продолжить локализацию EN/RU/UA новых форм/ошибок/результатов, accessible labels/focus/status states и адаптивные frontend fixes на основе кода. До браузерной приёмки parity и accessibility остаются неподтверждёнными.
18. Исторические audited snapshots не переписывать. Текущие handoff-документы обновлены ссылкой на этот статический аудит; проверочные цифры остаются из v492 и не относятся к коду v493–v499.
19. Подготовить новую статическую матрицу сервиса/фактора и требуемые test cases/evidence ids, но не отмечать PASS до фактического выполнения в целевой среде.

## 6. Что нельзя закрыть только кодом без тестов/окружения/разрешения

| Область | Почему остаётся открытой |
|---|---|
| MySQL 8 migrations/repeat/restore | Нужен disposable MySQL 8; v492 socket failure означает, что миграции v493+ не применялись в этом аудите. Пропуски 033–038 нельзя заполнять фиктивно. |
| DB security/payment/ACL | Нужны authenticated HTTP сценарии на Apache/MySQL: RBAC, CSRF, IDOR, SQLi/XSS, межтенантная изоляция, transaction locks, idempotency и восстановление. |
| Браузер, мобильность, V8.13 | Необходимы browser interaction, EN/RU/UA, keyboard/accessibility и снимки рядом с утверждённым прототипом; нельзя заявить совпадение по статической разметке. |
| MySQL-backed blog | Три локали публичных blog landing были BLOCKED в v492 без DB data; текущий вывод после v493 не перепроверен. |
| Платёжный запуск | Admin PayPal v493 только read-only; нет разрешённой live/sandbox payment интеграции. Бизнесовый платеж нельзя тестировать реальными списаниями без отдельного разрешения. |
| Live external providers | Центр политики запрещает внешние вызовы. DataForSEO, Google OAuth/GSC/GA4, Groq/Claude и другие сервисы требуют отдельного разрешения и ключей/квот. |
| 70% margin и unit economics | Нужно измерить реальные provider/compute costs и проверить settlement/reconciliation; расчёт на демо-ставках — оценка, не доказанный margin. |
| 35 сервисов и 349 факторов | Нужны отдельные цепочки источник→алгоритм→evidence→persist→customer display→recheck→ACL/cost. Общие тесты платформы это не закрывают. |

## 7. Приоритетный список работ до запуска

1. **P0:** создать актуальную v499 traceability matrix к 35 сервисам и 349 факторам на основе текущих файлов, сохранив `BLOCKED/NEEDS_DATA`.
2. **P0:** закрыть разработку общей клиентской выдачи evidence/recommendation/recheck и нормализовать входы для сервисов.
3. **P0:** завершить локальные bounded HTML-factor algorithms (A/B/L/I/N), явно отделив measured, inferred и unavailable данные.
4. **P0:** подготовить импортируемые data contracts для всех mock/provider-dependent сервисов без live calls.
5. **P0:** закончить архитектурный контракт стоимости, quote/reservation/settlement/refund/reconciliation, оставаясь в non-payable режиме до MySQL acceptance и разрешения интеграций.
6. **P1:** обновить просроченные current readiness/security/test docs и рабочие инструкции XAMPP/MySQL 8/phpMyAdmin/Apache.
7. **P1:** после появления доступного окружения провести миграции/repeat/restore, security/finance HTTP и browser/mobile/visual acceptance; только затем снимать соответствующие блокеры.
8. **P1:** интеграции подключать только после отдельного разрешения владельца; перед этим закрыть mocks, budgets, dedup/cache, timeouts и cost ceiling.

## 8. Источники и ограничения этого отчёта

- Обязательная спецификация: `PAGE_ANALYSIS_REQUIREMENTS_SOURCE.txt` (349 факторов и 35 сервисов; целевые разделы 4–14 обязательны).
- Последний полный тестовый baseline: `verification/v492/full_audit_v492.json`, `php_test_report.json`, `offline_gate.json`, `mysql_disposable_migration.json`.
- Исторические матрицы: `verification/v492/SERVICE_35_DEVELOPMENT_MATRIX_v492.csv` и `FACTOR_349_STATUS_MATRIX_v492.csv`.
- Изменения без тестов: `IMPLEMENTATION_v497_RU.md`, `IMPLEMENTATION_v498_RU.md`, `IMPLEMENTATION_v499_RU.md`.
- Окружение/результаты v492 не проверяют код v493–v499. Никакой новый функциональный, security, finance, browser или migration PASS не заявляется.
