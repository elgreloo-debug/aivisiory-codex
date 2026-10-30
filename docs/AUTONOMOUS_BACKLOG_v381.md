# AIVisiory v381 — полный автономный backlog и границы проверок

Этот документ построен по фактическому `verification/v380/gap_plan.json`. Наличие кода, статической привязки или обработчика **не доказывает** завершение реализации.

## I. Что можно разрабатывать без Work, MySQL и внешних API

### P0 — целостность и безопасность
- [ ] Закрыть функциональные дефекты, воспроизводимые чистыми PHP-тестами; регрессии после каждого изменения.
- [ ] Аудировать входные URL, SSRF, редиректы, IP/DNS-проверки, лимиты загрузки, HTML-парсинг и обработку ошибочных входов (реальное DOM-выполнение пока заблокировано).
- [ ] Проверить авторизацию, роли, ACL, CSRF, XSS, SQL-инъекции статически и на тестовых doubles; реальные запросы к MySQL отложены.
- [ ] Проверить идемпотентность платежей, инварианты кошелька, reserve/charge/release, гонки и восстановление через моки; реальную транзакционность отложить.
- [ ] Убедиться, что DEMO/FIXTURE/NOT_MEASURED никогда не превращаются в VERIFIED, счета или реальные результаты.
- [ ] Проверить единые реестры маршрутов, сервисов, факторов, ролей и миграций; убрать несовместимые/дублирующиеся контракты.

### P1 — аналитика, 349 факторов
- [ ] Для каждого фактора: ID и каноническое название → допустимые источники → входные данные → алгоритм → измерения → ограничения → статус → вес/score → рекомендация → тест.
- [ ] Отделить HTML_ONLY, HTTP_CAPTURE, CROSS_PAGE, GSC, GA4, SERP, AI_RESPONSE, BACKLINK, PERFORMANCE и ручную оценку; не имитировать недоступные источники.
- [ ] Расширить измерения технического SEO: индексация, robots, canonical, hreflang, статусы HTTP, редиректы, ссылки, структурированные данные.
- [ ] Расширить контентные измерения: заголовки, релевантность, структура ответа, авторство, происхождение источников, доступность, повторяемость; не выдавать прокси за качество.
- [ ] Реализовать межстраничные локальные алгоритмы при наличии входного набора HTML: дубли, каннибализация, internal linking graph, content gap и сравнение версий.
- [ ] Добавить детерминированные тестовые наборы для OBSERVED/NEEDS_REVIEW/NOT_MEASURED по каждому измеряемому фактору.
- [ ] Проверить, что score учитывает только измеренные и релевантные факторы и раскрывает coverage/неопределённость.
- [ ] Проверить отсутствие дублирующихся рекомендаций, приоритеты, источники, CTA и связь с планом действий.

### P1 — все 35 сервисов
- [ ] Для каждого сервиса: реальный вход → валидация → обработчик → provenance → выходная схема → ограничения → обработка ошибок → тест.
- [ ] Локальные сервисы запускать на данных пользователя/фикстурах, явно маркируя происхождение; фикстуры не считать живыми интеграциями.
- [ ] Сервисы, зависящие от GSC/GA4/DataForSEO/Groq/Claude, оставить в NEEDS_CONNECTION, реализовав offline-контракты, моки, ошибки и cost controls.
- [ ] Проверить batch, dedup, очереди, cancellation, retries, quotas, caching, limits и safe fallback.

### P1 — интерфейс и локализация
- [ ] Проверить единый экран результатов: измерения, score, покрытие, проблемы, рекомендации, действия, provenance, загрузка/ошибка/пустое состояние.
- [ ] Сверить публичный сайт с утверждённым неизменяемым V8.13, без CMS для публичных страниц; блог — 6 статей и «Показать ещё».
- [ ] Проверить EN/RU/UA ключи, маршруты, безопасность HTML-вывода и мобильные состояния статически/через шаблонные тесты.
- [ ] Проверить пользовательский кабинет и внутреннюю админку на разделение прав и ответственности.

### P1 — автономная эксплуатационная готовность
- [ ] Проверить миграции статически, совместимость с MySQL/PDO, порядок отката и безопасную повторяемость; выполнение на MySQL отложить.
- [ ] Проверить конфигурацию, секреты, .env-примеры, запрет ключей в архиве, логирование без PII, коды ошибок и health/readiness.
- [ ] Проверить расчёт цен, USD wallet, квоты, 70% целевую маржу и запрет оплаты DEMO; live PayPal отложить.
- [ ] Очистить поставляемый архив от старых версий, временных файлов, секретов и ненужных зависимостей; сохранить канонический прототип.
- [ ] Автоматизировать PHP lint, unit/contract/security tests, JSON validation, архивную проверку и отчёт по непроверенным сценариям.

## II. Что без дополнительного окружения не может быть честно подтверждено
- [ ] **PHP DOM и mbstring:** реальный HTML → Page Analyzer/SEO Audit → score → отчёт; нужны установленные расширения.
- [ ] **PDO MySQL + MySQL:** миграции, ACL, очереди, wallet и атомарные транзакции; нужны реальный сервер и драйвер.
- [ ] **Браузер:** реальные маршруты, формы, JS, адаптивность, авторизация и интерактивность; нужен браузерный запуск приложения.
- [ ] **Внешние API:** GSC, GA4, DataForSEO, Groq, Claude, PayPal, SMTP/OAuth — подключать только после завершения автономного этапа.
- [ ] **Production:** HTTPS, домен, веб-сервер, cron/workers, резервные копии, мониторинг, платежи, legal/compliance и нагрузочные тесты.

## III. Индивидуальный реестр 35 сервисов
| ID | Текущий статус | Следующая автономная задача |
|---|---|---|
| `page_seo` | `LOCAL_PROCESSOR` | Проверить локальный input→processor→output, негативные сценарии и контракт результата |
| `technical_seo` | `LOCAL_PROCESSOR` | Проверить локальный input→processor→output, негативные сценарии и контракт результата |
| `metadata` | `LOCAL_PROCESSOR` | Проверить локальный input→processor→output, негативные сценарии и контракт результата |
| `content` | `LOCAL_PROCESSOR` | Проверить локальный input→processor→output, негативные сценарии и контракт результата |
| `keyword_recommendations` | `LOCAL_PROCESSOR` | Проверить локальный input→processor→output, негативные сценарии и контракт результата |
| `gsc_queries` | `NEEDS_CONNECTION_OR_IMPLEMENTATION` | Определить отсутствующий алгоритм/провайдер; реализовать доступную локальную часть и мок-контракт |
| `rank_tracking` | `BOUND_FIXTURE_ONLY` | Проверить офлайн-контракт и честную маркировку FIXTURE; реальный источник отложить |
| `competitor_analysis` | `BOUND_FIXTURE_ONLY` | Проверить офлайн-контракт и честную маркировку FIXTURE; реальный источник отложить |
| `content_gaps` | `LOCAL_EVIDENCE_PROCESSOR` | Проверить локальный input→processor→output, негативные сценарии и контракт результата |
| `search_intent` | `LOCAL_PROCESSOR` | Проверить локальный input→processor→output, негативные сценарии и контракт результата |
| `ai_page_analysis` | `NEEDS_CONNECTION_OR_IMPLEMENTATION` | Определить отсутствующий алгоритм/провайдер; реализовать доступную локальную часть и мок-контракт |
| `geo_readiness` | `LOCAL_PROCESSOR` | Проверить локальный input→processor→output, негативные сценарии и контракт результата |
| `ai_mentions` | `NEEDS_CONNECTION_OR_IMPLEMENTATION` | Определить отсутствующий алгоритм/провайдер; реализовать доступную локальную часть и мок-контракт |
| `pagespeed` | `BOUND_FIXTURE_ONLY` | Проверить офлайн-контракт и честную маркировку FIXTURE; реальный источник отложить |
| `mobile` | `LOCAL_PROCESSOR` | Проверить локальный input→processor→output, негативные сценарии и контракт результата |
| `schema` | `LOCAL_PROCESSOR` | Проверить локальный input→processor→output, негативные сценарии и контракт результата |
| `images` | `LOCAL_PROCESSOR` | Проверить локальный input→processor→output, негативные сценарии и контракт результата |
| `internal_links` | `LOCAL_PROCESSOR` | Проверить локальный input→processor→output, негативные сценарии и контракт результата |
| `broken_links` | `LOCAL_PROCESSOR` | Проверить локальный input→processor→output, негативные сценарии и контракт результата |
| `indexability` | `LOCAL_PROCESSOR` | Проверить локальный input→processor→output, негативные сценарии и контракт результата |
| `robots_sitemap` | `LOCAL_PROCESSOR` | Проверить локальный input→processor→output, негативные сценарии и контракт результата |
| `backlinks` | `BOUND_FIXTURE_ONLY` | Проверить офлайн-контракт и честную маркировку FIXTURE; реальный источник отложить |
| `gsc` | `NEEDS_CONNECTION_OR_IMPLEMENTATION` | Определить отсутствующий алгоритм/провайдер; реализовать доступную локальную часть и мок-контракт |
| `ga4` | `NEEDS_CONNECTION_OR_IMPLEMENTATION` | Определить отсутствующий алгоритм/провайдер; реализовать доступную локальную часть и мок-контракт |
| `ctr_opportunities` | `LOCAL_PROCESSOR` | Проверить локальный input→processor→output, негативные сценарии и контракт результата |
| `ranking_opportunities` | `LOCAL_PROCESSOR` | Проверить локальный input→processor→output, негативные сценарии и контракт результата |
| `conversion_opportunities` | `LOCAL_PROCESSOR` | Проверить локальный input→processor→output, негативные сценарии и контракт результата |
| `decline_detection` | `LOCAL_PROCESSOR` | Проверить локальный input→processor→output, негативные сценарии и контракт результата |
| `growth_opportunities` | `LOCAL_PROCESSOR` | Проверить локальный input→processor→output, негативные сценарии и контракт результата |
| `action_plan` | `LOCAL_PROCESSOR` | Проверить локальный input→processor→output, негативные сценарии и контракт результата |
| `fix_verification` | `LOCAL_PROCESSOR` | Проверить локальный input→processor→output, негативные сценарии и контракт результата |
| `post_fix_impact` | `LOCAL_PROCESSOR` | Проверить локальный input→processor→output, негативные сценарии и контракт результата |
| `history` | `NEEDS_CONNECTION_OR_IMPLEMENTATION` | Определить отсутствующий алгоритм/провайдер; реализовать доступную локальную часть и мок-контракт |
| `monitoring` | `LOCAL_EVIDENCE_PROCESSOR` | Проверить локальный input→processor→output, негативные сценарии и контракт результата |
| `reports` | `LOCAL_EVIDENCE_PROCESSOR` | Проверить локальный input→processor→output, негативные сценарии и контракт результата |

## IV. Индивидуальный реестр 349 факторов
Каждый фактор ниже требует проверки цепочки измерение→оценка→рекомендация→отчёт. `STATIC_MAPPING_FOUND_NOT_END_TO_END_VERIFIED` — только обнаруженная статическая привязка, не доказательство выполнения.

| ID | Название | Состояние инвентаризации |
|---|---|---|
| `A01` | HTTP status codes | `STATIC_MAPPING_FOUND_NOT_END_TO_END_VERIFIED` |
| `A02` | Indexability | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `A03` | Meta robots | `STATIC_MAPPING_FOUND_NOT_END_TO_END_VERIFIED` |
| `A04` | X-Robots-Tag | `STATIC_MAPPING_FOUND_NOT_END_TO_END_VERIFIED` |
| `A05` | robots.txt | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `A06` | XML sitemap | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `A07` | Canonical URL | `STATIC_MAPPING_FOUND_NOT_END_TO_END_VERIFIED` |
| `A08` | Redirect chains | `STATIC_MAPPING_FOUND_NOT_END_TO_END_VERIFIED` |
| `A09` | Redirect loops | `STATIC_MAPPING_FOUND_NOT_END_TO_END_VERIFIED` |
| `A10` | HTTP/HTTPS | `STATIC_MAPPING_FOUND_NOT_END_TO_END_VERIFIED` |
| `A11` | Mixed content | `STATIC_MAPPING_FOUND_NOT_END_TO_END_VERIFIED` |
| `A12` | URL structure | `STATIC_MAPPING_FOUND_NOT_END_TO_END_VERIFIED` |
| `A13` | URL parameters | `STATIC_MAPPING_FOUND_NOT_END_TO_END_VERIFIED` |
| `A14` | Duplicate URLs | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `A15` | JavaScript rendering | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `A16` | Mobile rendering | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `A17` | Googlebot accessibility | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `A18` | Crawl depth | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `A19` | Orphan pages | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `A20` | Soft 404 | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `A21` | Broken links | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `A22` | Hreflang | `STATIC_MAPPING_FOUND_NOT_END_TO_END_VERIFIED` |
| `A23` | Pagination | `STATIC_MAPPING_FOUND_NOT_END_TO_END_VERIFIED` |
| `A24` | Structured data validation | `STATIC_MAPPING_FOUND_NOT_END_TO_END_VERIFIED` |
| `A25` | Server response stability | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `A26` | 4xx/5xx errors | `STATIC_MAPPING_FOUND_NOT_END_TO_END_VERIFIED` |
| `A27` | Internal crawlability | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `A28` | Content accessibility | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `A29` | Security-related SEO problems | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `A30` | Duplicate and near-duplicate pages | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `A31` | Incorrect canonicalization | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `A32` | Sitemap consistency | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `A33` | Index coverage | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `A34` | Rendering differences between raw HTML and rendered DOM | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `A35` | Robots directives conflicts | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `B01` | Title Tag | `STATIC_MAPPING_FOUND_NOT_END_TO_END_VERIFIED` |
| `B02` | Meta Description | `STATIC_MAPPING_FOUND_NOT_END_TO_END_VERIFIED` |
| `B03` | H1 | `STATIC_MAPPING_FOUND_NOT_END_TO_END_VERIFIED` |
| `B04` | H2–H6 | `STATIC_MAPPING_FOUND_NOT_END_TO_END_VERIFIED` |
| `B05` | Primary Keyword | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `B06` | Secondary Keywords | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `B07` | Search Intent | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `B08` | Semantic Coverage | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `B09` | Content Originality | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `B10` | Content Depth | `STATIC_MAPPING_FOUND_NOT_END_TO_END_VERIFIED` |
| `B11` | Content Freshness | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `B12` | Keyword Placement | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `B13` | Keyword Stuffing | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `B14` | Image Alt | `STATIC_MAPPING_FOUND_NOT_END_TO_END_VERIFIED` |
| `B15` | Image Filename | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `B16` | Internal Anchor Text | `STATIC_MAPPING_FOUND_NOT_END_TO_END_VERIFIED` |
| `B17` | External References | `STATIC_MAPPING_FOUND_NOT_END_TO_END_VERIFIED` |
| `B18` | Content Formatting | `STATIC_MAPPING_FOUND_NOT_END_TO_END_VERIFIED` |
| `B19` | FAQ Content | `STATIC_MAPPING_FOUND_NOT_END_TO_END_VERIFIED` |
| `B20` | Duplicate Content | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `B21` | Topical Relevance | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `B22` | Content Readability | `STATIC_MAPPING_FOUND_NOT_END_TO_END_VERIFIED` |
| `B23` | Content Accuracy | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `B24` | Search Intent Alignment | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `B25` | Missing Important Sections | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `B26` | Keyword Cannibalization | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `B27` | Content Gap | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `B28` | Topical Clusters | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `B29` | Entity Coverage | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `B30` | Information Gain | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `B31` | Helpful Content | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `B32` | Content-to-Query Relevance | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `C01` | Largest Contentful Paint (LCP) | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `C02` | Interaction to Next Paint (INP) | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `C03` | Cumulative Layout Shift (CLS) | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `C04` | Time to First Byte (TTFB) | `STATIC_MAPPING_FOUND_NOT_END_TO_END_VERIFIED` |
| `C05` | First Contentful Paint (FCP) | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `C06` | Lighthouse Performance | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `C07` | Render-blocking resources | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `C08` | CSS optimization | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `C09` | JavaScript optimization | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `C10` | Image compression | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `C11` | WebP/AVIF | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `C12` | Lazy Loading | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `C13` | Browser caching | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `C14` | CDN | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `C15` | Font optimization | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `C16` | HTML/CSS/JS payload | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `C17` | Mobile performance | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `C18` | Desktop performance | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `C19` | Third-party scripts | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `C20` | Network requests | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `C21` | Main-thread blocking | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `C22` | Server response time | `STATIC_MAPPING_FOUND_NOT_END_TO_END_VERIFIED` |
| `D01` | Experience | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `D02` | Expertise | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `D03` | Authoritativeness | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `D04` | Trustworthiness | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `D05` | Author information | `STATIC_MAPPING_FOUND_NOT_END_TO_END_VERIFIED` |
| `D06` | Company information | `STATIC_MAPPING_FOUND_NOT_END_TO_END_VERIFIED` |
| `D07` | Contact information | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `D08` | Privacy Policy | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `D09` | Terms of Service | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `D10` | Source credibility | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `D11` | Factual accuracy | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `D12` | Evidence and references | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `D13` | Real case studies | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `D14` | Testimonials | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `D15` | Reviews | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `D16` | Content ownership | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `D17` | Editorial transparency | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `D18` | Update dates | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `D19` | Reputation signals | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `D20` | Commercial trust | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `D21` | Potentially misleading claims | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `E01` | Internal linking | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `E02` | Topic clusters | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `E03` | Breadcrumbs | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `E04` | Navigation hierarchy | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `E05` | Hub pages | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `E06` | Orphan pages | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `E07` | Crawl depth | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `E08` | Broken internal links | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `E09` | Anchor relevance | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `E10` | Internal link distribution | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `E11` | Important landing pages | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `E12` | Cannibalization | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `E13` | Category hierarchy | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `E14` | Contextual links | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `E15` | Link opportunities | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `E16` | Excessive internal links | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `E17` | Pagination links | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `F01` | Backlink profile | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `F02` | Referring domains | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `F03` | Link relevance | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `F04` | Link quality | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `F05` | Anchor diversity | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `F06` | Lost backlinks | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `F07` | New backlinks | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `F08` | Link velocity | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `F09` | Toxic or suspicious patterns | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `F10` | Brand mentions | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `F11` | Digital PR | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `F12` | Competitor backlinks | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `F13` | Link opportunities | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `F14` | Authority signals | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `F15` | Unnatural link patterns | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `G01` | AI crawler accessibility | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `G02` | AI Search eligibility | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `G03` | Google AI Overviews visibility | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `G04` | Google AI Mode visibility | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `G05` | ChatGPT visibility | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `G06` | Perplexity visibility | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `G07` | Microsoft Copilot visibility | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `G08` | AI Answer Relevance | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `G09` | Entity Clarity | `STATIC_MAPPING_FOUND_NOT_END_TO_END_VERIFIED` |
| `G10` | Factual Accuracy | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `G11` | Source Credibility | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `G12` | Unique Information | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `G13` | Answer Completeness | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `G14` | Content Structure | `STATIC_MAPPING_FOUND_NOT_END_TO_END_VERIFIED` |
| `G15` | Brand Consistency | `STATIC_MAPPING_FOUND_NOT_END_TO_END_VERIFIED` |
| `G16` | Citation Potential | `STATIC_MAPPING_FOUND_NOT_END_TO_END_VERIFIED` |
| `G17` | Topical Authority | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `G18` | Information Freshness | `STATIC_MAPPING_FOUND_NOT_END_TO_END_VERIFIED` |
| `G19` | AI Referral Traffic | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `G20` | AI Mentions | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `G21` | AI Citations | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `G22` | Prompt Coverage | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `G23` | Competitor AI Share | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `G24` | AI Brand Visibility | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `G25` | AI Recommendation Presence | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `G26` | AI Source Attribution | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `G27` | AI Content Accessibility | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `G28` | AI Answer Coverage | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `G29` | Brand Entity Consistency | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `G30` | Structured Information Quality | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `H01` | Value Proposition | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `H02` | CTA Visibility | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `H03` | CTA Clarity | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `H04` | Above-the-Fold Content | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `H05` | Form Friction | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `H06` | Trust Signals | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `H07` | Pricing Clarity | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `H08` | Mobile Conversion | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `H09` | Checkout UX | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `H10` | Contact Accessibility | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `H11` | Navigation Clarity | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `H12` | Error Handling | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `H13` | Product Information | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `H14` | Social Proof | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `H15` | Objection Handling | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `H16` | Accessibility | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `H17` | A/B Testing Opportunities | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `H18` | Lead Generation | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `H19` | Conversion Funnel | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `H20` | Landing Page Effectiveness | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `H21` | User Journey | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `H22` | Form Abandonment | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `H23` | Purchase Friction | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `H24` | Conversion Tracking | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `H25` | Conversion Rate | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `H26` | Lead Conversion Rate | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `H27` | Revenue per Session | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `H28` | Average Order Value | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `H29` | Funnel Drop-off | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `H30` | Qualified Lead Rate | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `H31` | Revenue | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `H32` | Profit, если данные доступны | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `I01` | Mobile responsiveness | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `I02` | Readability | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `I03` | Visual hierarchy | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `I04` | Navigation usability | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `I05` | Accessibility | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `I06` | Form usability | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `I07` | Search and filters | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `I08` | Pop-ups | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `I09` | Layout stability | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `I10` | Error messages | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `I11` | User engagement | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `I12` | Scroll depth | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `I13` | CTA interactions | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `I14` | Repeat visits | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `I15` | Navigation paths | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `I16` | Mobile usability | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `I17` | User friction | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `I18` | Interface clarity | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `J01` | Informational intent | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `J02` | Commercial intent | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `J03` | Transactional intent | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `J04` | Navigational intent | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `J05` | Local intent | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `J06` | SERP competitors | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `J07` | Content gaps | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `J08` | Keyword gaps | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `J09` | Topic gaps | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `J10` | Competitor ranking | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `J11` | Competitor content quality | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `J12` | Competitor page structure | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `J13` | Competitor backlinks | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `J14` | SERP features | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `J15` | Search demand | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `J16` | Seasonal demand | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `J17` | Commercial relevance | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `J18` | Keyword difficulty, если есть подходящий источник | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `J19` | Ranking opportunities | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `K01` | Search impressions | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `K02` | Organic clicks | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `K03` | CTR | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `K04` | Average position | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `K05` | Query-level performance | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `K06` | Page-level performance | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `K07` | Device-level performance | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `K08` | Country-level performance | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `K09` | Title effectiveness | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `K10` | Description effectiveness | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `K11` | Rich results | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `K12` | SERP features | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `K13` | Search appearance | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `K14` | AI Overviews presence, если можно подтвердить | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `K15` | CTR decline | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `K16` | Ranking decline | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `K17` | Search demand changes | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `K18` | Snippet optimization opportunities | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `L01` | Organization | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `L02` | LocalBusiness | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `L03` | Product | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `L04` | Offer | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `L05` | AggregateRating | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `L06` | BreadcrumbList | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `L07` | Article | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `L08` | BlogPosting | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `L09` | VideoObject | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `L10` | Recipe | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `L11` | Event | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `L12` | JobPosting | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `L13` | SoftwareApplication | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `L14` | FAQPage, где применимо | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `L15` | Другие подходящие типы Schema.org | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `M01` | Product SEO | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `M02` | Product descriptions | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `M03` | Product specifications | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `M04` | Availability | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `M05` | Pricing | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `M06` | Product images | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `M07` | Reviews | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `M08` | Category SEO | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `M09` | Faceted navigation | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `M10` | Product variants | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `M11` | Merchant Center data | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `M12` | B2B registration | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `M13` | Request a Quote | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `M14` | Lead forms | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `M15` | Delivery information | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `M16` | Returns and guarantees | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `M17` | Commercial trust | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `M18` | Stock information | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `M19` | Product compatibility | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `M20` | Catalog navigation | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `M21` | Transactional intent | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `M22` | Purchase funnel | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `N01` | Google Business Profile | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `N02` | Local relevance | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `N03` | Business information consistency | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `N04` | Address | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `N05` | Opening hours | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `N06` | Business categories | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `N07` | Local reviews | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `N08` | Local landing pages | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `N09` | Regional search intent | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `N10` | Hreflang | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `N11` | Language localization | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `N12` | Currency localization | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `N13` | Regional content | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `N14` | Translation quality | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `N15` | International canonicalization | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `O01` | Google Search Console | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `O02` | Google Analytics 4 | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `O03` | PageSpeed Insights | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `O04` | DataForSEO | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `O05` | Backlink data | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `O06` | AI Monitoring | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `O07` | CRM attribution | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `O08` | Revenue attribution | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `O09` | Conversion tracking | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `O10` | Traffic source classification | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `O11` | Landing page performance | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `O12` | Event tracking | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `O13` | Revenue reporting | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `O14` | Historical comparisons | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `O15` | Data freshness | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `O16` | Data reliability | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `O17` | API data availability | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `O18` | Missing data handling | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `P01` | High Impressions / Low CTR | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `P02` | Keywords ranking 4–20 | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `P03` | High Traffic / Low Conversion | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `P04` | Low Keyword Coverage | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `P05` | Declining Content | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `P06` | Competitor Content Gaps | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `P07` | Keyword Cannibalization | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `P08` | Weak Internal Linking | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `P09` | Low Commercial Intent Traffic | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `P10` | AI Citation Opportunities | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `P11` | Indexation Blockers | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `P12` | High Revenue / CRO Opportunities | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `P13` | Missing Topic Clusters | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `P14` | Underperforming Landing Pages | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `P15` | High-Value Keyword Opportunities | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `P16` | Content Refresh Opportunities | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `P17` | SERP Feature Opportunities | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `P18` | Mobile UX Improvements | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `P19` | Conversion Funnel Improvements | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |
| `P20` | Competitor Weakness Opportunities | `NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS` |

## V. Исправление в v381
- `BrandConsistencyEvidence`: Unicode-aware проверка полного имени бренда по границам слова; устранены ложные совпадения `AND` в `CANDY`, `BRANDNAME`, `ANDparts`.
- Новый тест `tests/test_brand_unicode_boundaries_v381.php`; пройдены регрессии v377/v378.
- Эта доработка не требует `mbstring`, внешних API или MySQL.

## VI. Условия завершения
Сервис или фактор считается готовым только после реального успешного теста вход→обработка→выход с проверкой ограничений, ошибок и интеграции. Для внешних данных отдельно необходим тест подключённого источника. Отсутствие теста — статус **НЕ ПОДТВЕРЖДЕНО**, а не PASS.
