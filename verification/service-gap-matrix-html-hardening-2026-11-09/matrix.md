# Единая матрица пробелов — 35 сервисов

Снимок 6 ноября 2026. Это план приёмки, а не новая сертификация. Источник статусов — r20; все 350 полных локальных критериев открыты. Старые bounded PASS сохранены отдельно. Внешние проверки не являются причиной откладывать локальные задачи.

В JSON сохранены все 350 критериев с условиями завершения, ссылки на доказательства и расхождения хешей. CSV удобен для фильтров. Свежесть receipt не означает полноту его охвата; общий/representative тест нельзя автоматически засчитать каждому сервису.

## По сервисам

| Сервис | Рассмотренные ветви | Следующий локальный шаг | Внешняя проверка | Пакеты |
|---|---|---|---|---|
| page_seo — SEO-анализ страницы | HTML; метаданные; HTML-факторы; A31/A35; supplied crawl | P1: input modes проверены; P2/дальнейшая семантика: Расширить независимые ожидания на все поддержанные группы факторов; проверить отсутствие и конфликт источников. | Реальная страница, HTTP/рендеринг и поведение поисковой системы вне HTML-снимка. | P1, P2, P4, P6 |
| technical_seo — Технический SEO | HTML; site_graph; url_inventory | P1: input modes проверены; P2/дальнейшая семантика: P0: три ветви согласованы. P1: полный oracle/negative/limits протокол по каждой ветви и применимости источников. | Реальный crawl/HTTP и полнота сайта; источник снимка должен быть подтверждён. | P0, P1, P2, P4, P6 |
| metadata — Мета-теги и сниппеты | HTML: title/description + canonical conflict/target syntax;6 diagnostics+B01/B02 | HTML-envelope v2, лимиты и конкурентные запросы проверены;orphan PDF исправлен. Остаток:длительная нагрузка/SLA, Firefox/Safari, human screen-reader/PDF-UA и реальная source/snapshot приёмка. | Реальный HTML/рендеринг, если приёмка включает живую страницу. | P1, P2, P4, P6 |
| content — Анализ контента | HTML: структура и описательные content-сигналы | Markup oracle/хранение и общий HTML-envelope v2/гонки/PDF исправлены. Остаток:смысловая приёмка контента, нагрузка/SLA, дополнительные браузеры и human accessibility. | Независимая смысловая оценка качества; внешняя модель только при заявленной функции. | P1, P2, P4, P6 |
| geo_readiness — AI Visibility / GEO | HTML: локальные AI/answer hints | P1: input modes проверены; P2/дальнейшая семантика: Определить проверяемые HTML-признаки и ограничения; не выдавать наличие markup за видимость в AI. | Реальные AI/поисковые ответы для выводов о внешней видимости. | P1, P2, P4, P6 |
| schema — Schema.org | HTML: JSON-LD, типы и свойства | P1: input modes проверены; P2/дальнейшая семантика: Закрыть поддержанные типы/свойства, вложенность, конфликтующие источники и optional-property контрпримеры. | Provider eligibility/rich results и реальный опубликованный markup. | P1, P2, P4, P6 |
| images — Изображения | HTML: изображения и атрибуты | P1: input modes проверены; P2/дальнейшая семантика: Проверить missing/empty/decorative alt, src/srcset, invalid URL; отделить декларации от загрузки ресурсов. | Реальная загрузка изображений, размеры и браузерное поведение. | P1, P2, P4, P6 |
| internal_links — Внутренние ссылки | HTML: ссылки и anchor hints | P1: input modes проверены; P2/дальнейшая семантика: Проверить относительные URL, base, fragment, canonical origin и пустые/общие анкоры. | Обход целей и реальный граф сайта, если заявлена проверка доступности. | P1, P2, P4, P6 |
| indexability — Индексируемость | HTML + предоставленные robots/crawl наблюдения | P1: input modes проверены; P2/дальнейшая семантика: Зафиксировать UNKNOWN при недостающих HTTP/robots данных; проверить запреты, конфликты и повторный анализ. | Реальные robots/HTTP и при необходимости GSC; HTML не подтверждает индексацию. | P1, P2, P4, P6 |
| robots_sitemap — Robots и Sitemap | HTML + предоставленные robots/sitemap/crawl captures | P1: input modes проверены; P2/дальнейшая семантика: Покрыть status/content-type, некорректные robots/sitemap и неполный охват; сохранять unavailable. | Реальные robots.txt/sitemap/HTTP и разрешённый crawl. | P1, P2, P4, P6 |
| fix_verification — Проверка исправлений | Новый HTML + сохранённый baseline | P1: input modes проверены; P2/дальнейшая семантика: P0 producer mismatch исправлен. P1: полная матрица baseline/capture/unknown/changed ветвей, ограничений и сравнения. | Свежие реальные источники только для проверки фактически опубликованного исправления. | P0, P1, P2, P4, P6 |
| broken_links — Битые ссылки и редиректы | HTML + предоставленные link_responses | P1: input modes проверены; P2/дальнейшая семантика: Завершить матрицу target/status/time/repeated responses; неизвестная цель не должна становиться 404. | Реальные HTTP-проверки целей, retry/timeout и разрешение сети. | P1, P2, P4, P6 |
| gsc — Google Search Console | Supplied/native GSC; CSV/JSON; retained datasets | P1: input modes проверены; P2/дальнейшая семантика: Довести native/canonical большие JSON, гранулярность query/page/device/country и ограничения качества. | GSC OAuth, scopes/ownership, реальные ресурсы, квоты и свежесть. | P1, P2, P3, P6 |
| gsc_queries — Текущие запросы Google | Supplied query observations; GSC aggregates | P1: input modes проверены; P2/дальнейшая семантика: Проверить query identity, row loss, даты и агрегацию; не выводить спрос/позиции вне охвата. | GSC и подтверждённые реальные query/page разрезы. | P1, P2, P3, P6 |
| ga4 — Google Analytics 4 | Supplied/native GA4; CSV/JSON; retained datasets | P1: input modes проверены; P2/дальнейшая семантика: Закрыть валюты/часовые пояса, signed revenue, attribution precision и converted sessions vs events. | GA4 OAuth, ownership, реальные dimensions/metrics, квоты и свежесть. | P1, P2, P3, P6 |
| keyword_recommendations — Рекомендации по ключевым словам | Legacy URL/topic; предоставленные keyword rows | P1: input modes проверены; P2/дальнейшая семантика: P0: обе ветви согласованы. P1: полная матрица lexical boundaries, imported quality, URL/topic workflow и лимитов. | Keyword/GSC/SERP источник; AI только для функций, заявленных как генерация. | P0, P1, P2, P3, P6 |
| rank_tracking — Проверка позиций | Предоставленный SERP snapshot | P1: input modes проверены; P2/дальнейшая семантика: Покрыть позиции/URL, ties, location/device/time, пустой snapshot и несовместимые сравнения. | SERP provider, реальные локации/устройства, свежесть и квоты. | P1, P2, P5, P6 |
| competitor_analysis — Анализ конкурентов | Предоставленные страницы и keyword-наборы | P1: input modes проверены; P2/дальнейшая семантика: Покрыть нормализацию терминов, own/competitor scope, дубли и неполный набор конкурентов. | Разрешённые реальные competitor/SERP/keyword данные. | P1, P2, P3, P6 |
| content_gaps — Контентные пробелы | Предоставленные own/competitor keyword-наборы | P1: input modes проверены; P2/дальнейшая семантика: Проверить разность наборов, полноту, Unicode и контрпримеры; отсутствие термина не доказывает content opportunity. | Реальные конкурентные источники и смысловая проверка применимости. | P1, P2, P3, P6 |
| search_intent — Поисковое намерение | HTML+query lexical overlap; импортированные model suggestions | P1: input modes проверены; P2/дальнейшая семантика: Принять обе ветви отдельно: lexical coverage не классификация intent; исключить доверие инструкциям из suggestions. | Реальный модельный/SERP источник, если функция заявлена как AI intent. | P1, P2, P5, P6 |
| ai_page_analysis — AI-анализ страницы | Предоставленные provider/model suggestions | P1: input modes проверены; P2/дальнейшая семантика: Проверить provenance, невалидные/враждебные рекомендации, неизвестные оценки и отсутствие автоматического исполнения. | Реальная модель, параметры, стоимость, timeout и независимая оценка ответов. | P1, P2, P5, P6 |
| ai_mentions — Мониторинг AI-упоминаний | Предоставленные AI responses и entity reference | P1: input modes проверены; P2/дальнейшая семантика: Завершить literal entity boundary, Unicode, нулевые/неполные ответы; не путать упоминание с endorsement. | Реальные AI providers, версия модели, fresh responses и стоимость. | P1, P2, P5, P6 |
| pagespeed — PageSpeed / CWV | Предоставленные lab/field measurements | P1: input modes проверены; P2/дальнейшая семантика: Покрыть lab/field, отсутствующие percentiles, граничные CWV, единицы, freshness и scope. | PageSpeed/CrUX/Lighthouse или иной явно разрешённый измерительный источник. | P1, P2, P5, P6 |
| mobile — Мобильная оптимизация | HTML hints; предоставленная геометрия viewport/content | P1: input modes проверены; P2/дальнейшая семантика: Покрыть обе ветви, неверные единицы и граничный overflow; отделить supplied geometry от browser rendering. | Реальная отрисовка Chromium/Firefox/Safari и устройства; продуктовый API для неё не обязателен. | P1, P2, P4, P6 |
| backlinks — Backlinks | Предоставленные backlink observations | P1: input modes проверены; P2/дальнейшая семантика: Проверить URL/domain identity, повторные наблюдения, rel/status/time и неполноту охвата. | Backlink provider, актуальность, лицензирование и квоты. | P1, P2, P5, P6 |
| ctr_opportunities — Возможности CTR | Предоставленные GSC-метрики и периоды | P1: input modes проверены; P2/дальнейшая семантика: Проверить пороги, объём выборки, интервалы и incomplete/sampled источники; не обещать рост трафика. | GSC для подтверждения реальных исходных наблюдений. | P1, P2, P3, P6 |
| ranking_opportunities — Возможности позиций | Предоставленные GSC-метрики и периоды | P1: input modes проверены; P2/дальнейшая семантика: Покрыть диапазоны позиции, нулевые impressions, дубли/разрезы и запрет экстраполяции. | GSC/разрешённый SERP источник для реальных позиций. | P1, P2, P3, P6 |
| conversion_opportunities — Трафик без результата | Согласованные GSC и GA4 aggregates | P1: input modes проверены; P2/дальнейшая семантика: Проверить периоды, scope, валюты и quality suppression; не подменять корреляцию причинностью. | GSC+GA4 с сопоставимыми реальными ресурсами и определениями метрик. | P1, P2, P3, P6 |
| decline_detection — Обнаружение падений | Предоставленные исторические ряды | P1: input modes проверены; P2/дальнейшая семантика: Закрыть пропуски, нулевую базу, порядок/дубли дат, неполные периоды и пороги падения. | Подтверждённые исходные временные ряды при реальной эксплуатации. | P1, P2, P3, P6 |
| growth_opportunities — Новые возможности роста | История + предоставленные keywords | P1: input modes проверены; P2/дальнейшая семантика: Проверить совместимость периодов и scope, tie-break приоритетов, incomplete данные и неизвестную стоимость. | Подтверждённые аналитические/keyword источники для бизнес-выводов. | P1, P2, P3, P6 |
| action_plan — План рекомендаций | Предоставленные findings | P1: input modes проверены; P2/дальнейшая семантика: Проверить порядок/зависимости, unknown confidence/cost, повторные findings и отсутствие обещаний результата. | Внешний API не нужен для плана по supplied findings; реальные исходные findings принимаются отдельно. | P1, P2, P3, P6 |
| post_fix_impact — Результаты оптимизации | Baseline/current GSC+GA4 | P1: input modes проверены; P2/дальнейшая семантика: Проверить сопоставимость периодов, валют и охвата, нулевую базу; явно исключить причинный вывод. | Реальные сопоставимые GSC/GA4 данные после опубликованного изменения. | P1, P2, P3, P6 |
| history — История анализов | Сохранённые отчёты; сравнение и фильтры | P1: input modes проверены; P2/дальнейшая семантика: Закрыть breakdown comparisons, версии, неполную историю, timezones/currencies и причины несопоставимости. | API не нужен для локального хранения/сравнения; свежесть первичных источников принимается отдельно. | P1, P2, P6, P7 |
| monitoring — Мониторинг и уведомления | Предоставленные readings/rules; сохранённое schedule | P1: input modes проверены; P2/дальнейшая семантика: Проверить недостающие readings, дедуп, интервалы, потери worker, повторные tick и операторское восстановление. | SMTP/внешняя доставка, а также реальные источники readings при их подключении. | P1, P2, P6, P7 |
| reports — Отчёты и PDF | Экспорт разрешённого сохранённого report_id | P1: input modes проверены; P2/дальнейшая семантика: Проверить архивы/удалённые отчёты, read-only export, ACL и все 35 содержимых EN/RU/UA. | Для локального экспорта API не нужен; экспорт не подтверждает исходные данные. | P1, P2, P6, P7 |

## Содержательное локальное ревью

VERIFIED_LOCAL_SCOPE подтверждает только явно названный локальный режим; полный критерий и счётчики приёмки остаются отдельными.

| Сервис | Критерий | Локальный статус | Доказанный объём и остаток |
| --- | --- | --- | --- |
| metadata | Контракт | VERIFIED_LOCAL_SCOPE | Контракт ручного supplied HTML:6 диагностик+B01/B02, границы и неприменимость. Полная исходная функция сниппетов/источников не принята. |
| metadata | Независимые ожидания | VERIFIED_LOCAL_SCOPE | 24 прежних metadata и21 canonical fixtures. Это ожидания для разобранного HTML, не поисковая выдача/JS-rendering. |
| metadata | Пустые/ошибочные входы | VERIFIED_LOCAL_SCOPE | Строгий HTML-envelope v2:allowlist, отказ null на любой вложенности, типы, обязательный HTML, привязка URL. Пустой объект NEEDS_DATA; optional capture-поля сохраняют свои схемы. 44unit+78browser policy checks;полная услуга не принята. |
| metadata | Лимиты | PARTIAL | Точный1MiB JSON, Unicode,10000 delimiters и переполнения, excessive parser depth:12 изолированных resource probes. Общий524288-byte Store guard проверен с rollback на большом допустимом AI draft без вызова модели. Нужны длительная нагрузка, production бюджеты и SLA; один измеренный набор их не заменяет. |
| metadata | Повтор/отмена | VERIFIED_LOCAL_SCOPE | Проверены replay/conflict/response-loss и12 реальных конкурентных HTTP-серий с4 разными сессиями/PHP workers:один результат на ключ, отзыв доступа, последний слот квоты и replay при исчерпанной квоте. Worker-cancel неприменим синхронному режиму. |
| metadata | Цепочка рекомендаций | VERIFIED_LOCAL_SCOPE | Evidence→локализованная рекомендация→UI/PDF→переанализ проверены для объявленных markup-правил. Эффект в поиске не доказан. |
| metadata | Хранение/ACL | VERIFIED_LOCAL_SCOPE | Metadata сохраняет oracle и версию, проверены owner/project/revocation/replay. Tenant-изоляция дополнительно проверена content через тот же неизменённый Store; это явно переиспользованная общая защита. |
| metadata | UI/локали | PARTIAL | Chromium EN/RU/UA:success/loading/error/empty/offline/retry. Firefox и Safari не установлены; нужны отдельные прогоны. |
| metadata | PDF | PARTIAL | Исправлен orphan header:контекст остаётся на странице.117 PDF/323страницы:геометрия и tagged-структура PASS;987 заголовков с контекстом. Выбранные EN/RU/UA страницы просмотрены. Полная человеческая оценка всех шаблонов/порядка чтения остаётся. |
| metadata | Доступность | PARTIAL | Новые ошибки EN/RU/UA:focus/aria/восстановление проверены.117 файлов machine-UA1 compliant;это не человеческая screen-reader/PDF-UA приёмка. |

## Общие пакеты — выполнять по порядку

### P0. Контракты и версии до расширения тестов

Статус: COMPLETE_BOUNDED_STAGE. Охват: 3 сервисов. Завершение: Согласованы runtime/форма/контракт для найденных расхождений; независимые branch fixtures и контрпример сравнения методик прошли.

Сервисы: fix_verification, technical_seo, keyword_recommendations.

### P1. Общий протокол локальной приёмки

Статус: COMPLETE_BOUNDED_STAGE. Охват: 35 сервисов. Завершение: Для каждого сервиса есть исчерпывающий список ветвей и независимые ожидания. Общее покрытие засчитывается только явно проверенным сервисам.

Сервисы: page_seo, technical_seo, metadata, content, geo_readiness, schema, images, internal_links, indexability, robots_sitemap, fix_verification, broken_links, mobile, gsc, gsc_queries, ga4, ctr_opportunities, ranking_opportunities, conversion_opportunities, keyword_recommendations, competitor_analysis, content_gaps, search_intent, rank_tracking, ai_page_analysis, ai_mentions, pagespeed, backlinks, decline_detection, growth_opportunities, action_plan, post_fix_impact, history, reports, monitoring.

### P2. Общие лимиты, сохранение, ACL и повтор

Статус: OPEN. Охват: 35 сервисов. Завершение: Матрица фактических лимитов и применимых replay/cancel/retry сценариев пройдена на disposable fixtures; неприменимость обоснована.

Сервисы: page_seo, technical_seo, metadata, content, geo_readiness, schema, images, internal_links, indexability, robots_sitemap, fix_verification, broken_links, mobile, gsc, gsc_queries, ga4, ctr_opportunities, ranking_opportunities, conversion_opportunities, keyword_recommendations, competitor_analysis, content_gaps, search_intent, rank_tracking, ai_page_analysis, ai_mentions, pagespeed, backlinks, decline_detection, growth_opportunities, action_plan, post_fix_impact, history, reports, monitoring.

### P3. Числовые данные и большие импорты

Статус: OPEN. Охват: 13 сервисов. Завершение: Единые проверки period/scope/currency/precision/quality применены ко всем перечисленным сервисам; большие JSON и разрезы проверены адресно.

Сервисы: gsc, gsc_queries, ga4, ctr_opportunities, ranking_opportunities, conversion_opportunities, keyword_recommendations, competitor_analysis, content_gaps, decline_detection, growth_opportunities, action_plan, post_fix_impact.

### P4. HTML и смысловые ограничения факторов

Статус: OPEN. Охват: 13 сервисов. Завершение: Поддержанные HTML/capture ветви и связанные факторы имеют источники, независимые контрпримеры и консервативные рекомендации.

Сервисы: page_seo, technical_seo, metadata, content, geo_readiness, schema, images, internal_links, indexability, robots_sitemap, fix_verification, broken_links, mobile.

### P5. Импортированные AI/SERP/performance observations

Статус: OPEN. Охват: 6 сервисов. Завершение: Типы, происхождение, отсутствие данных, семантические ограничения и недоверенные тексты проверены локально без выдачи за реальный provider.

Сервисы: search_intent, rank_tracking, ai_page_analysis, ai_mentions, pagespeed, backlinks.

### P6. EN/RU/UA, UI, доступность и PDF для всех сервисов

Статус: OPEN. Охват: 35 сервисов. Завершение: Матрица 35×3 содержимых и состояний пройдена; визуальные/keyboard/screen-reader/PDF-UA проверки отдельно подтверждены, representative gate не заменяет полный.

Сервисы: page_seo, technical_seo, metadata, content, geo_readiness, schema, images, internal_links, indexability, robots_sitemap, fix_verification, broken_links, mobile, gsc, gsc_queries, ga4, ctr_opportunities, ranking_opportunities, conversion_opportunities, keyword_recommendations, competitor_analysis, content_gaps, search_intent, rank_tracking, ai_page_analysis, ai_mentions, pagespeed, backlinks, decline_detection, growth_opportunities, action_plan, post_fix_impact, history, reports, monitoring.

### P7. История, экспорт и локальное расписание

Статус: OPEN. Охват: 3 сервисов. Завершение: Разрезы/несопоставимость/immutable export/scheduler recovery приняты локально; внешняя доставка отмечена отдельно.

Сервисы: history, reports, monitoring.

## Следующая волна

P0 и P1 закрыты в ограниченных областях. P1:35 canonical services,59 top-level modes с независимыми positive/counter oracles; полные service gates и все numeric/quality ветви этим не закрыты.

Следующий пакет P2: общие и branch-specific лимиты, ACL/revocation/replay/cancel/races; неприменимость обосновать. Сначала целевые проверки; full regression/миллион/ZIP только по новым основаниям.

## Свежесть доказательств

- RUNTIME_REVIEW_REQUIRED: 29 receipts.
- OTHER_SNAPSHOT_DRIFT: 1 receipts.
- TEST_TOOL_REVIEW_REQUIRED: 1 receipts.
- EXACT_SNAPSHOT_MATCH: 1 receipts.

Без API не означает без дополнительных условий: Safari требует подходящего окружения, visual/screen-reader/PDF-UA — инструментов и ручной оценки. Эти зависимости не объявлены доступными в текущем Linux автоматически.

Несовпадение хеша не доказывает поломку: сначала определить затронутую ветвь. EXACT_SNAPSHOT_MATCH означает только совпадение записанного снимка. Старые receipts не переписывались. Новые browser upload/A14/A31/A35 доказательства привязаны к конкретным сервисам, не всем 35.

## Экономия лимита

Один связанный пакет за этап; существующие ожидания использовать после проверки применимости. Сначала целевые тесты, расширение только по изменённым контрактам. Один commit/push после завершённого этапа, без повторной полной проверки, Docker build, ZIP и длинных логов ради сохранения.

Пересборка: `python3 scripts/build_service_gap_matrix_20261106.py --out verification/<новый-каталог>`. Скрипт читает только перечисленные inputs/receipts и явно закреплённые файлы; существующие результаты не перезаписывает.
