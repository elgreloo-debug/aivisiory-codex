# План работ · 544 открытых критериев

См. [все 45 задач по порядку](LAUNCH_PRIORITY_PLAN_RU.md) и [статус каждой функции](LAUNCH_REPORT_RU.md). Здесь собраны только незакрытые критерии. У нескольких критериев может быть одно исправление. Например, [проверка PDF](PDF_RELEASE_RU.md) общая для 35 сервисов. Внешние и ручные проверки не задерживают локальную разработку.

Внутри P0 сначала устранять риски утраты данных и доступа. Следующий доступный пакет — действующие компоненты P03, H20, H26, J13, J19, K15, K16, K18, O05, O15, O16, O18. Для каждого начать с источника и контрольных чисел, затем сравнить сохранённый отчёт до и после исправления. Для остальных факторов — тот же порядок. При наличии разрешённых данных завершить M11, M18 и M22.

| Приоритет | Очередь | Направление | Критериев |
|---|---|---|---:|
| P0 | 1 | №32 — сервисы | 70 |
| P0 | 2 | №33 — факторы | 450 |
| P0 | 6 | №24,25 — данные | 3 |
| P0 | 7 | №27,42 — backup/restore | 2 |
| P0 | 8 | №41 — production подготовка | 2 |
| P1 | 9 | №35 — реальные выгрузки | 1 |
| P1 | 10 | №14,23 — импорты | 2 |
| P1 | 11 | №38 — GSC/GA4 | 1 |
| P1 | 15 | №11,12 — клиентский сценарий | 2 |
| P1 | 16 | №3,5,30 — локализация/доступность | 2 |
| P1 | 17 | №31 — PDF | 2 |
| P1 | 18 | №17 — операторы | 3 |
| P2 | 20 | №39 — цены/условия | 1 |
| P2 | 23 | №40 — PayPal Sandbox | 1 |
| P3 | 25 | №16 — сравнение | 1 |
| P4 | 34 | №45 — пилот/Go-No-Go | 1 |

## P0 · 1 · Сервисы

| ID | Объект | Тип работы | Что проверить |
|---|---|---|---|
| `service:action_plan:browser_all_locales` | План рекомендаций | MANUAL_REQUIRED | Все режимы и состояния в целевых браузерах, EN/RU/UA |
| `service:action_plan:accessibility_and_pdfua` | План рекомендаций | MANUAL_REQUIRED | Доступность интерфейса и общая проверка экспорта |
| `service:ai_mentions:browser_all_locales` | Мониторинг AI-упоминаний | MANUAL_REQUIRED | Все режимы и состояния в целевых браузерах, EN/RU/UA |
| `service:ai_mentions:accessibility_and_pdfua` | Мониторинг AI-упоминаний | MANUAL_REQUIRED | Доступность интерфейса и общая проверка экспорта |
| `service:ai_page_analysis:browser_all_locales` | AI-анализ страницы | MANUAL_REQUIRED | Все режимы и состояния в целевых браузерах, EN/RU/UA |
| `service:ai_page_analysis:accessibility_and_pdfua` | AI-анализ страницы | MANUAL_REQUIRED | Доступность интерфейса и общая проверка экспорта |
| `service:backlinks:browser_all_locales` | Backlinks | MANUAL_REQUIRED | Все режимы и состояния в целевых браузерах, EN/RU/UA |
| `service:backlinks:accessibility_and_pdfua` | Backlinks | MANUAL_REQUIRED | Доступность интерфейса и общая проверка экспорта |
| `service:broken_links:browser_all_locales` | Битые ссылки и редиректы | MANUAL_REQUIRED | Все режимы и состояния в целевых браузерах, EN/RU/UA |
| `service:broken_links:accessibility_and_pdfua` | Битые ссылки и редиректы | MANUAL_REQUIRED | Доступность интерфейса и общая проверка экспорта |
| `service:competitor_analysis:browser_all_locales` | Анализ конкурентов | MANUAL_REQUIRED | Все режимы и состояния в целевых браузерах, EN/RU/UA |
| `service:competitor_analysis:accessibility_and_pdfua` | Анализ конкурентов | MANUAL_REQUIRED | Доступность интерфейса и общая проверка экспорта |
| `service:content:browser_all_locales` | Анализ контента | MANUAL_REQUIRED | Все режимы и состояния в целевых браузерах, EN/RU/UA |
| `service:content:accessibility_and_pdfua` | Анализ контента | MANUAL_REQUIRED | Доступность интерфейса и общая проверка экспорта |
| `service:content_gaps:browser_all_locales` | Контентные пробелы | MANUAL_REQUIRED | Все режимы и состояния в целевых браузерах, EN/RU/UA |
| `service:content_gaps:accessibility_and_pdfua` | Контентные пробелы | MANUAL_REQUIRED | Доступность интерфейса и общая проверка экспорта |
| `service:conversion_opportunities:browser_all_locales` | Трафик без результата | MANUAL_REQUIRED | Все режимы и состояния в целевых браузерах, EN/RU/UA |
| `service:conversion_opportunities:accessibility_and_pdfua` | Трафик без результата | MANUAL_REQUIRED | Доступность интерфейса и общая проверка экспорта |
| `service:ctr_opportunities:browser_all_locales` | Возможности CTR | MANUAL_REQUIRED | Все режимы и состояния в целевых браузерах, EN/RU/UA |
| `service:ctr_opportunities:accessibility_and_pdfua` | Возможности CTR | MANUAL_REQUIRED | Доступность интерфейса и общая проверка экспорта |
| `service:decline_detection:browser_all_locales` | Обнаружение падений | MANUAL_REQUIRED | Все режимы и состояния в целевых браузерах, EN/RU/UA |
| `service:decline_detection:accessibility_and_pdfua` | Обнаружение падений | MANUAL_REQUIRED | Доступность интерфейса и общая проверка экспорта |
| `service:fix_verification:browser_all_locales` | Проверка исправлений | MANUAL_REQUIRED | Все режимы и состояния в целевых браузерах, EN/RU/UA |
| `service:fix_verification:accessibility_and_pdfua` | Проверка исправлений | MANUAL_REQUIRED | Доступность интерфейса и общая проверка экспорта |
| `service:ga4:browser_all_locales` | Google Analytics 4 | MANUAL_REQUIRED | Все режимы и состояния в целевых браузерах, EN/RU/UA |
| `service:ga4:accessibility_and_pdfua` | Google Analytics 4 | MANUAL_REQUIRED | Доступность интерфейса и общая проверка экспорта |
| `service:geo_readiness:browser_all_locales` | AI Visibility / GEO | MANUAL_REQUIRED | Все режимы и состояния в целевых браузерах, EN/RU/UA |
| `service:geo_readiness:accessibility_and_pdfua` | AI Visibility / GEO | MANUAL_REQUIRED | Доступность интерфейса и общая проверка экспорта |
| `service:growth_opportunities:browser_all_locales` | Новые возможности роста | MANUAL_REQUIRED | Все режимы и состояния в целевых браузерах, EN/RU/UA |
| `service:growth_opportunities:accessibility_and_pdfua` | Новые возможности роста | MANUAL_REQUIRED | Доступность интерфейса и общая проверка экспорта |
| `service:gsc:browser_all_locales` | Google Search Console | MANUAL_REQUIRED | Все режимы и состояния в целевых браузерах, EN/RU/UA |
| `service:gsc:accessibility_and_pdfua` | Google Search Console | MANUAL_REQUIRED | Доступность интерфейса и общая проверка экспорта |
| `service:gsc_queries:browser_all_locales` | Текущие запросы Google | MANUAL_REQUIRED | Все режимы и состояния в целевых браузерах, EN/RU/UA |
| `service:gsc_queries:accessibility_and_pdfua` | Текущие запросы Google | MANUAL_REQUIRED | Доступность интерфейса и общая проверка экспорта |
| `service:history:browser_all_locales` | История анализов | MANUAL_REQUIRED | Все режимы и состояния в целевых браузерах, EN/RU/UA |
| `service:history:accessibility_and_pdfua` | История анализов | MANUAL_REQUIRED | Доступность интерфейса и общая проверка экспорта |
| `service:images:browser_all_locales` | Изображения | MANUAL_REQUIRED | Все режимы и состояния в целевых браузерах, EN/RU/UA |
| `service:images:accessibility_and_pdfua` | Изображения | MANUAL_REQUIRED | Доступность интерфейса и общая проверка экспорта |
| `service:indexability:browser_all_locales` | Индексируемость | MANUAL_REQUIRED | Все режимы и состояния в целевых браузерах, EN/RU/UA |
| `service:indexability:accessibility_and_pdfua` | Индексируемость | MANUAL_REQUIRED | Доступность интерфейса и общая проверка экспорта |
| `service:internal_links:browser_all_locales` | Внутренние ссылки | MANUAL_REQUIRED | Все режимы и состояния в целевых браузерах, EN/RU/UA |
| `service:internal_links:accessibility_and_pdfua` | Внутренние ссылки | MANUAL_REQUIRED | Доступность интерфейса и общая проверка экспорта |
| `service:keyword_recommendations:browser_all_locales` | Рекомендации по ключевым словам | MANUAL_REQUIRED | Все режимы и состояния в целевых браузерах, EN/RU/UA |
| `service:keyword_recommendations:accessibility_and_pdfua` | Рекомендации по ключевым словам | MANUAL_REQUIRED | Доступность интерфейса и общая проверка экспорта |
| `service:metadata:browser_all_locales` | Мета-теги и сниппеты | MANUAL_REQUIRED | Все режимы и состояния в целевых браузерах, EN/RU/UA |
| `service:metadata:accessibility_and_pdfua` | Мета-теги и сниппеты | MANUAL_REQUIRED | Доступность интерфейса и общая проверка экспорта |
| `service:mobile:browser_all_locales` | Мобильная оптимизация | MANUAL_REQUIRED | Все режимы и состояния в целевых браузерах, EN/RU/UA |
| `service:mobile:accessibility_and_pdfua` | Мобильная оптимизация | MANUAL_REQUIRED | Доступность интерфейса и общая проверка экспорта |
| `service:monitoring:browser_all_locales` | Мониторинг и уведомления | MANUAL_REQUIRED | Все режимы и состояния в целевых браузерах, EN/RU/UA |
| `service:monitoring:accessibility_and_pdfua` | Мониторинг и уведомления | MANUAL_REQUIRED | Доступность интерфейса и общая проверка экспорта |
| `service:page_seo:browser_all_locales` | SEO-анализ страницы | MANUAL_REQUIRED | Все режимы и состояния в целевых браузерах, EN/RU/UA |
| `service:page_seo:accessibility_and_pdfua` | SEO-анализ страницы | MANUAL_REQUIRED | Доступность интерфейса и общая проверка экспорта |
| `service:pagespeed:browser_all_locales` | PageSpeed / CWV | MANUAL_REQUIRED | Все режимы и состояния в целевых браузерах, EN/RU/UA |
| `service:pagespeed:accessibility_and_pdfua` | PageSpeed / CWV | MANUAL_REQUIRED | Доступность интерфейса и общая проверка экспорта |
| `service:post_fix_impact:browser_all_locales` | Результаты оптимизации | MANUAL_REQUIRED | Все режимы и состояния в целевых браузерах, EN/RU/UA |
| `service:post_fix_impact:accessibility_and_pdfua` | Результаты оптимизации | MANUAL_REQUIRED | Доступность интерфейса и общая проверка экспорта |
| `service:rank_tracking:browser_all_locales` | Проверка позиций | MANUAL_REQUIRED | Все режимы и состояния в целевых браузерах, EN/RU/UA |
| `service:rank_tracking:accessibility_and_pdfua` | Проверка позиций | MANUAL_REQUIRED | Доступность интерфейса и общая проверка экспорта |
| `service:ranking_opportunities:browser_all_locales` | Возможности позиций | MANUAL_REQUIRED | Все режимы и состояния в целевых браузерах, EN/RU/UA |
| `service:ranking_opportunities:accessibility_and_pdfua` | Возможности позиций | MANUAL_REQUIRED | Доступность интерфейса и общая проверка экспорта |
| `service:reports:browser_all_locales` | Отчёты и PDF | MANUAL_REQUIRED | Все режимы и состояния в целевых браузерах, EN/RU/UA |
| `service:reports:accessibility_and_pdfua` | Отчёты и PDF | MANUAL_REQUIRED | Доступность интерфейса и общая проверка экспорта |
| `service:robots_sitemap:browser_all_locales` | Robots и Sitemap | MANUAL_REQUIRED | Все режимы и состояния в целевых браузерах, EN/RU/UA |
| `service:robots_sitemap:accessibility_and_pdfua` | Robots и Sitemap | MANUAL_REQUIRED | Доступность интерфейса и общая проверка экспорта |
| `service:schema:browser_all_locales` | Schema.org | MANUAL_REQUIRED | Все режимы и состояния в целевых браузерах, EN/RU/UA |
| `service:schema:accessibility_and_pdfua` | Schema.org | MANUAL_REQUIRED | Доступность интерфейса и общая проверка экспорта |
| `service:search_intent:browser_all_locales` | Поисковое намерение | MANUAL_REQUIRED | Все режимы и состояния в целевых браузерах, EN/RU/UA |
| `service:search_intent:accessibility_and_pdfua` | Поисковое намерение | MANUAL_REQUIRED | Доступность интерфейса и общая проверка экспорта |
| `service:technical_seo:browser_all_locales` | Технический SEO | MANUAL_REQUIRED | Все режимы и состояния в целевых браузерах, EN/RU/UA |
| `service:technical_seo:accessibility_and_pdfua` | Технический SEO | MANUAL_REQUIRED | Доступность интерфейса и общая проверка экспорта |

## P0 · 2 · Аналитика и деньги

| ID | Объект | Тип работы | Что проверить |
|---|---|---|---|
| `factor:H08:source_contract` | Mobile Conversion | Разработка и проверка | Источник, дата, полнота и область данных. Контроль знаменателя, дублей, валют, привязки к пользователю и полноты затрат. |
| `factor:H08:algorithm_and_counterexamples` | Mobile Conversion | Разработка и проверка | Независимый расчёт и контрпримеры. Контроль знаменателя, дублей, валют, привязки к пользователю и полноты затрат. |
| `factor:H08:recommendation_ui_pdf_reanalysis` | Mobile Conversion | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Контроль знаменателя, дублей, валют, привязки к пользователю и полноты затрат. |
| `factor:H17:source_contract` | A/B Testing Opportunities | Разработка и проверка | Источник, дата, полнота и область данных. Контроль знаменателя, дублей, валют, привязки к пользователю и полноты затрат. |
| `factor:H17:algorithm_and_counterexamples` | A/B Testing Opportunities | Разработка и проверка | Независимый расчёт и контрпримеры. Контроль знаменателя, дублей, валют, привязки к пользователю и полноты затрат. |
| `factor:H17:recommendation_ui_pdf_reanalysis` | A/B Testing Opportunities | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Контроль знаменателя, дублей, валют, привязки к пользователю и полноты затрат. |
| `factor:H19:source_contract` | Conversion Funnel | Разработка и проверка | Источник, дата, полнота и область данных. Контроль знаменателя, дублей, валют, привязки к пользователю и полноты затрат. |
| `factor:H19:algorithm_and_counterexamples` | Conversion Funnel | Разработка и проверка | Независимый расчёт и контрпримеры. Контроль знаменателя, дублей, валют, привязки к пользователю и полноты затрат. |
| `factor:H19:recommendation_ui_pdf_reanalysis` | Conversion Funnel | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Контроль знаменателя, дублей, валют, привязки к пользователю и полноты затрат. |
| `factor:H21:source_contract` | User Journey | Разработка и проверка | Источник, дата, полнота и область данных. Контроль знаменателя, дублей, валют, привязки к пользователю и полноты затрат. |
| `factor:H21:algorithm_and_counterexamples` | User Journey | Разработка и проверка | Независимый расчёт и контрпримеры. Контроль знаменателя, дублей, валют, привязки к пользователю и полноты затрат. |
| `factor:H21:recommendation_ui_pdf_reanalysis` | User Journey | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Контроль знаменателя, дублей, валют, привязки к пользователю и полноты затрат. |
| `factor:H22:source_contract` | Form Abandonment | Разработка и проверка | Источник, дата, полнота и область данных. Контроль знаменателя, дублей, валют, привязки к пользователю и полноты затрат. |
| `factor:H22:algorithm_and_counterexamples` | Form Abandonment | Разработка и проверка | Независимый расчёт и контрпримеры. Контроль знаменателя, дублей, валют, привязки к пользователю и полноты затрат. |
| `factor:H22:recommendation_ui_pdf_reanalysis` | Form Abandonment | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Контроль знаменателя, дублей, валют, привязки к пользователю и полноты затрат. |
| `factor:H23:source_contract` | Purchase Friction | Разработка и проверка | Источник, дата, полнота и область данных. Контроль знаменателя, дублей, валют, привязки к пользователю и полноты затрат. |
| `factor:H23:algorithm_and_counterexamples` | Purchase Friction | Разработка и проверка | Независимый расчёт и контрпримеры. Контроль знаменателя, дублей, валют, привязки к пользователю и полноты затрат. |
| `factor:H23:recommendation_ui_pdf_reanalysis` | Purchase Friction | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Контроль знаменателя, дублей, валют, привязки к пользователю и полноты затрат. |
| `factor:H24:source_contract` | Conversion Tracking | Разработка и проверка | Источник, дата, полнота и область данных. Контроль знаменателя, дублей, валют, привязки к пользователю и полноты затрат. |
| `factor:H24:algorithm_and_counterexamples` | Conversion Tracking | Разработка и проверка | Независимый расчёт и контрпримеры. Контроль знаменателя, дублей, валют, привязки к пользователю и полноты затрат. |
| `factor:H24:recommendation_ui_pdf_reanalysis` | Conversion Tracking | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Контроль знаменателя, дублей, валют, привязки к пользователю и полноты затрат. |
| `factor:H28:source_contract` | Average Order Value | Разработка и проверка | Источник, дата, полнота и область данных. Контроль знаменателя, дублей, валют, привязки к пользователю и полноты затрат. |
| `factor:H28:algorithm_and_counterexamples` | Average Order Value | Разработка и проверка | Независимый расчёт и контрпримеры. Контроль знаменателя, дублей, валют, привязки к пользователю и полноты затрат. |
| `factor:H28:recommendation_ui_pdf_reanalysis` | Average Order Value | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Контроль знаменателя, дублей, валют, привязки к пользователю и полноты затрат. |
| `factor:H29:source_contract` | Funnel Drop-off | Разработка и проверка | Источник, дата, полнота и область данных. Контроль знаменателя, дублей, валют, привязки к пользователю и полноты затрат. |
| `factor:H29:algorithm_and_counterexamples` | Funnel Drop-off | Разработка и проверка | Независимый расчёт и контрпримеры. Контроль знаменателя, дублей, валют, привязки к пользователю и полноты затрат. |
| `factor:H29:recommendation_ui_pdf_reanalysis` | Funnel Drop-off | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Контроль знаменателя, дублей, валют, привязки к пользователю и полноты затрат. |
| `factor:H30:source_contract` | Qualified Lead Rate | Разработка и проверка | Источник, дата, полнота и область данных. Контроль знаменателя, дублей, валют, привязки к пользователю и полноты затрат. |
| `factor:H30:algorithm_and_counterexamples` | Qualified Lead Rate | Разработка и проверка | Независимый расчёт и контрпримеры. Контроль знаменателя, дублей, валют, привязки к пользователю и полноты затрат. |
| `factor:H30:recommendation_ui_pdf_reanalysis` | Qualified Lead Rate | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Контроль знаменателя, дублей, валют, привязки к пользователю и полноты затрат. |
| `factor:H32:source_contract` | Profit, если данные доступны | Разработка и проверка | Источник, дата, полнота и область данных. Контроль знаменателя, дублей, валют, привязки к пользователю и полноты затрат. |
| `factor:H32:algorithm_and_counterexamples` | Profit, если данные доступны | Разработка и проверка | Независимый расчёт и контрпримеры. Контроль знаменателя, дублей, валют, привязки к пользователю и полноты затрат. |
| `factor:H32:recommendation_ui_pdf_reanalysis` | Profit, если данные доступны | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Контроль знаменателя, дублей, валют, привязки к пользователю и полноты затрат. |
| `factor:O07:source_contract` | CRM attribution | Разработка и проверка | Источник, дата, полнота и область данных. Контроль знаменателя, дублей, валют, привязки к пользователю и полноты затрат. |
| `factor:O07:algorithm_and_counterexamples` | CRM attribution | Разработка и проверка | Независимый расчёт и контрпримеры. Контроль знаменателя, дублей, валют, привязки к пользователю и полноты затрат. |
| `factor:O07:recommendation_ui_pdf_reanalysis` | CRM attribution | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Контроль знаменателя, дублей, валют, привязки к пользователю и полноты затрат. |
| `factor:O08:source_contract` | Revenue attribution | Разработка и проверка | Источник, дата, полнота и область данных. Контроль знаменателя, дублей, валют, привязки к пользователю и полноты затрат. |
| `factor:O08:algorithm_and_counterexamples` | Revenue attribution | Разработка и проверка | Независимый расчёт и контрпримеры. Контроль знаменателя, дублей, валют, привязки к пользователю и полноты затрат. |
| `factor:O08:recommendation_ui_pdf_reanalysis` | Revenue attribution | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Контроль знаменателя, дублей, валют, привязки к пользователю и полноты затрат. |
| `factor:O09:source_contract` | Conversion tracking | Разработка и проверка | Источник, дата, полнота и область данных. Контроль знаменателя, дублей, валют, привязки к пользователю и полноты затрат. |
| `factor:O09:algorithm_and_counterexamples` | Conversion tracking | Разработка и проверка | Независимый расчёт и контрпримеры. Контроль знаменателя, дублей, валют, привязки к пользователю и полноты затрат. |
| `factor:O09:recommendation_ui_pdf_reanalysis` | Conversion tracking | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Контроль знаменателя, дублей, валют, привязки к пользователю и полноты затрат. |
| `factor:O10:source_contract` | Traffic source classification | Разработка и проверка | Источник, дата, полнота и область данных. Контроль знаменателя, дублей, валют, привязки к пользователю и полноты затрат. |
| `factor:O10:algorithm_and_counterexamples` | Traffic source classification | Разработка и проверка | Независимый расчёт и контрпримеры. Контроль знаменателя, дублей, валют, привязки к пользователю и полноты затрат. |
| `factor:O10:recommendation_ui_pdf_reanalysis` | Traffic source classification | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Контроль знаменателя, дублей, валют, привязки к пользователю и полноты затрат. |
| `factor:O12:source_contract` | Event tracking | Разработка и проверка | Источник, дата, полнота и область данных. Контроль знаменателя, дублей, валют, привязки к пользователю и полноты затрат. |
| `factor:O12:algorithm_and_counterexamples` | Event tracking | Разработка и проверка | Независимый расчёт и контрпримеры. Контроль знаменателя, дублей, валют, привязки к пользователю и полноты затрат. |
| `factor:O12:recommendation_ui_pdf_reanalysis` | Event tracking | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Контроль знаменателя, дублей, валют, привязки к пользователю и полноты затрат. |
| `factor:P12:source_contract` | High Revenue / CRO Opportunities | Разработка и проверка | Источник, дата, полнота и область данных. Контроль знаменателя, дублей, валют, привязки к пользователю и полноты затрат. |
| `factor:P12:algorithm_and_counterexamples` | High Revenue / CRO Opportunities | Разработка и проверка | Независимый расчёт и контрпримеры. Контроль знаменателя, дублей, валют, привязки к пользователю и полноты затрат. |
| `factor:P12:recommendation_ui_pdf_reanalysis` | High Revenue / CRO Opportunities | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Контроль знаменателя, дублей, валют, привязки к пользователю и полноты затрат. |
| `factor:P19:source_contract` | Conversion Funnel Improvements | Разработка и проверка | Источник, дата, полнота и область данных. Контроль знаменателя, дублей, валют, привязки к пользователю и полноты затрат. |
| `factor:P19:algorithm_and_counterexamples` | Conversion Funnel Improvements | Разработка и проверка | Независимый расчёт и контрпримеры. Контроль знаменателя, дублей, валют, привязки к пользователю и полноты затрат. |
| `factor:P19:recommendation_ui_pdf_reanalysis` | Conversion Funnel Improvements | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Контроль знаменателя, дублей, валют, привязки к пользователю и полноты затрат. |

## P0 · 2 · Действующие компоненты

| ID | Объект | Тип работы | Что проверить |
|---|---|---|---|
| `factor:H20:source_contract` | Landing Page Effectiveness | Разработка и проверка | Источник, дата, полнота и область данных. Для каждой пары сверить вывод клиента с расчётом компонента и контрактом источника. |
| `factor:H20:algorithm_and_counterexamples` | Landing Page Effectiveness | Разработка и проверка | Независимый расчёт и контрпримеры. Для каждой пары сверить вывод клиента с расчётом компонента и контрактом источника. |
| `factor:H20:recommendation_ui_pdf_reanalysis` | Landing Page Effectiveness | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Для каждой пары сверить вывод клиента с расчётом компонента и контрактом источника. |
| `factor:H26:source_contract` | Lead Conversion Rate | Разработка и проверка | Источник, дата, полнота и область данных. Для каждой пары сверить вывод клиента с расчётом компонента и контрактом источника. |
| `factor:H26:algorithm_and_counterexamples` | Lead Conversion Rate | Разработка и проверка | Независимый расчёт и контрпримеры. Для каждой пары сверить вывод клиента с расчётом компонента и контрактом источника. |
| `factor:H26:recommendation_ui_pdf_reanalysis` | Lead Conversion Rate | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Для каждой пары сверить вывод клиента с расчётом компонента и контрактом источника. |
| `factor:J13:source_contract` | Competitor backlinks | Разработка и проверка | Источник, дата, полнота и область данных. Для каждой пары сверить вывод клиента с расчётом компонента и контрактом источника. |
| `factor:J13:algorithm_and_counterexamples` | Competitor backlinks | Разработка и проверка | Независимый расчёт и контрпримеры. Для каждой пары сверить вывод клиента с расчётом компонента и контрактом источника. |
| `factor:J13:recommendation_ui_pdf_reanalysis` | Competitor backlinks | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Для каждой пары сверить вывод клиента с расчётом компонента и контрактом источника. |
| `factor:J19:source_contract` | Ranking opportunities | Разработка и проверка | Источник, дата, полнота и область данных. Для каждой пары сверить вывод клиента с расчётом компонента и контрактом источника. |
| `factor:J19:algorithm_and_counterexamples` | Ranking opportunities | Разработка и проверка | Независимый расчёт и контрпримеры. Для каждой пары сверить вывод клиента с расчётом компонента и контрактом источника. |
| `factor:J19:recommendation_ui_pdf_reanalysis` | Ranking opportunities | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Для каждой пары сверить вывод клиента с расчётом компонента и контрактом источника. |
| `factor:K15:source_contract` | CTR decline | Разработка и проверка | Источник, дата, полнота и область данных. Для каждой пары сверить вывод клиента с расчётом компонента и контрактом источника. |
| `factor:K15:algorithm_and_counterexamples` | CTR decline | Разработка и проверка | Независимый расчёт и контрпримеры. Для каждой пары сверить вывод клиента с расчётом компонента и контрактом источника. |
| `factor:K15:recommendation_ui_pdf_reanalysis` | CTR decline | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Для каждой пары сверить вывод клиента с расчётом компонента и контрактом источника. |
| `factor:K16:source_contract` | Ranking decline | Разработка и проверка | Источник, дата, полнота и область данных. Для каждой пары сверить вывод клиента с расчётом компонента и контрактом источника. |
| `factor:K16:algorithm_and_counterexamples` | Ranking decline | Разработка и проверка | Независимый расчёт и контрпримеры. Для каждой пары сверить вывод клиента с расчётом компонента и контрактом источника. |
| `factor:K16:recommendation_ui_pdf_reanalysis` | Ranking decline | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Для каждой пары сверить вывод клиента с расчётом компонента и контрактом источника. |
| `factor:K18:source_contract` | Snippet optimization opportunities | Разработка и проверка | Источник, дата, полнота и область данных. Для каждой пары сверить вывод клиента с расчётом компонента и контрактом источника. |
| `factor:K18:algorithm_and_counterexamples` | Snippet optimization opportunities | Разработка и проверка | Независимый расчёт и контрпримеры. Для каждой пары сверить вывод клиента с расчётом компонента и контрактом источника. |
| `factor:K18:recommendation_ui_pdf_reanalysis` | Snippet optimization opportunities | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Для каждой пары сверить вывод клиента с расчётом компонента и контрактом источника. |
| `factor:O05:source_contract` | Backlink data | Разработка и проверка | Источник, дата, полнота и область данных. Для каждой пары сверить вывод клиента с расчётом компонента и контрактом источника. |
| `factor:O05:algorithm_and_counterexamples` | Backlink data | Разработка и проверка | Независимый расчёт и контрпримеры. Для каждой пары сверить вывод клиента с расчётом компонента и контрактом источника. |
| `factor:O05:recommendation_ui_pdf_reanalysis` | Backlink data | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Для каждой пары сверить вывод клиента с расчётом компонента и контрактом источника. |
| `factor:O15:source_contract` | Data freshness | Разработка и проверка | Источник, дата, полнота и область данных. Для каждой пары сверить вывод клиента с расчётом компонента и контрактом источника. |
| `factor:O15:algorithm_and_counterexamples` | Data freshness | Разработка и проверка | Независимый расчёт и контрпримеры. Для каждой пары сверить вывод клиента с расчётом компонента и контрактом источника. |
| `factor:O15:recommendation_ui_pdf_reanalysis` | Data freshness | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Для каждой пары сверить вывод клиента с расчётом компонента и контрактом источника. |
| `factor:O16:source_contract` | Data reliability | Разработка и проверка | Источник, дата, полнота и область данных. Для каждой пары сверить вывод клиента с расчётом компонента и контрактом источника. |
| `factor:O16:algorithm_and_counterexamples` | Data reliability | Разработка и проверка | Независимый расчёт и контрпримеры. Для каждой пары сверить вывод клиента с расчётом компонента и контрактом источника. |
| `factor:O16:recommendation_ui_pdf_reanalysis` | Data reliability | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Для каждой пары сверить вывод клиента с расчётом компонента и контрактом источника. |
| `factor:O18:source_contract` | Missing data handling | Разработка и проверка | Источник, дата, полнота и область данных. Для каждой пары сверить вывод клиента с расчётом компонента и контрактом источника. |
| `factor:O18:algorithm_and_counterexamples` | Missing data handling | Разработка и проверка | Независимый расчёт и контрпримеры. Для каждой пары сверить вывод клиента с расчётом компонента и контрактом источника. |
| `factor:O18:recommendation_ui_pdf_reanalysis` | Missing data handling | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Для каждой пары сверить вывод клиента с расчётом компонента и контрактом источника. |
| `factor:P03:source_contract` | High Traffic / Low Conversion | Разработка и проверка | Источник, дата, полнота и область данных. Для каждой пары сверить вывод клиента с расчётом компонента и контрактом источника. |
| `factor:P03:algorithm_and_counterexamples` | High Traffic / Low Conversion | Разработка и проверка | Независимый расчёт и контрпримеры. Для каждой пары сверить вывод клиента с расчётом компонента и контрактом источника. |
| `factor:P03:recommendation_ui_pdf_reanalysis` | High Traffic / Low Conversion | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Для каждой пары сверить вывод клиента с расчётом компонента и контрактом источника. |

## P0 · 2 · ИИ и ссылки на источники

| ID | Объект | Тип работы | Что проверить |
|---|---|---|---|
| `factor:G02:source_contract` | AI Search eligibility | Разработка и проверка | Источник, дата, полнота и область данных. Сохранённый ответ, дата, точный домен, исключение дублей и тайм-аутов. |
| `factor:G02:algorithm_and_counterexamples` | AI Search eligibility | Разработка и проверка | Независимый расчёт и контрпримеры. Сохранённый ответ, дата, точный домен, исключение дублей и тайм-аутов. |
| `factor:G02:recommendation_ui_pdf_reanalysis` | AI Search eligibility | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Сохранённый ответ, дата, точный домен, исключение дублей и тайм-аутов. |
| `factor:G03:source_contract` | Google AI Overviews visibility | Разработка и проверка | Источник, дата, полнота и область данных. Сохранённый ответ, дата, точный домен, исключение дублей и тайм-аутов. |
| `factor:G03:algorithm_and_counterexamples` | Google AI Overviews visibility | Разработка и проверка | Независимый расчёт и контрпримеры. Сохранённый ответ, дата, точный домен, исключение дублей и тайм-аутов. |
| `factor:G03:recommendation_ui_pdf_reanalysis` | Google AI Overviews visibility | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Сохранённый ответ, дата, точный домен, исключение дублей и тайм-аутов. |
| `factor:G04:source_contract` | Google AI Mode visibility | Разработка и проверка | Источник, дата, полнота и область данных. Сохранённый ответ, дата, точный домен, исключение дублей и тайм-аутов. |
| `factor:G04:algorithm_and_counterexamples` | Google AI Mode visibility | Разработка и проверка | Независимый расчёт и контрпримеры. Сохранённый ответ, дата, точный домен, исключение дублей и тайм-аутов. |
| `factor:G04:recommendation_ui_pdf_reanalysis` | Google AI Mode visibility | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Сохранённый ответ, дата, точный домен, исключение дублей и тайм-аутов. |
| `factor:G05:source_contract` | ChatGPT visibility | Разработка и проверка | Источник, дата, полнота и область данных. Сохранённый ответ, дата, точный домен, исключение дублей и тайм-аутов. |
| `factor:G05:algorithm_and_counterexamples` | ChatGPT visibility | Разработка и проверка | Независимый расчёт и контрпримеры. Сохранённый ответ, дата, точный домен, исключение дублей и тайм-аутов. |
| `factor:G05:recommendation_ui_pdf_reanalysis` | ChatGPT visibility | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Сохранённый ответ, дата, точный домен, исключение дублей и тайм-аутов. |
| `factor:G06:source_contract` | Perplexity visibility | Разработка и проверка | Источник, дата, полнота и область данных. Сохранённый ответ, дата, точный домен, исключение дублей и тайм-аутов. |
| `factor:G06:algorithm_and_counterexamples` | Perplexity visibility | Разработка и проверка | Независимый расчёт и контрпримеры. Сохранённый ответ, дата, точный домен, исключение дублей и тайм-аутов. |
| `factor:G06:recommendation_ui_pdf_reanalysis` | Perplexity visibility | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Сохранённый ответ, дата, точный домен, исключение дублей и тайм-аутов. |
| `factor:G07:source_contract` | Microsoft Copilot visibility | Разработка и проверка | Источник, дата, полнота и область данных. Сохранённый ответ, дата, точный домен, исключение дублей и тайм-аутов. |
| `factor:G07:algorithm_and_counterexamples` | Microsoft Copilot visibility | Разработка и проверка | Независимый расчёт и контрпримеры. Сохранённый ответ, дата, точный домен, исключение дублей и тайм-аутов. |
| `factor:G07:recommendation_ui_pdf_reanalysis` | Microsoft Copilot visibility | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Сохранённый ответ, дата, точный домен, исключение дублей и тайм-аутов. |
| `factor:G08:source_contract` | AI Answer Relevance | Разработка и проверка | Источник, дата, полнота и область данных. Сохранённый ответ, дата, точный домен, исключение дублей и тайм-аутов. |
| `factor:G08:algorithm_and_counterexamples` | AI Answer Relevance | Разработка и проверка | Независимый расчёт и контрпримеры. Сохранённый ответ, дата, точный домен, исключение дублей и тайм-аутов. |
| `factor:G08:recommendation_ui_pdf_reanalysis` | AI Answer Relevance | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Сохранённый ответ, дата, точный домен, исключение дублей и тайм-аутов. |
| `factor:G10:source_contract` | Factual Accuracy | Разработка и проверка | Источник, дата, полнота и область данных. Сохранённый ответ, дата, точный домен, исключение дублей и тайм-аутов. |
| `factor:G10:algorithm_and_counterexamples` | Factual Accuracy | Разработка и проверка | Независимый расчёт и контрпримеры. Сохранённый ответ, дата, точный домен, исключение дублей и тайм-аутов. |
| `factor:G10:recommendation_ui_pdf_reanalysis` | Factual Accuracy | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Сохранённый ответ, дата, точный домен, исключение дублей и тайм-аутов. |
| `factor:G11:source_contract` | Source Credibility | Разработка и проверка | Источник, дата, полнота и область данных. Сохранённый ответ, дата, точный домен, исключение дублей и тайм-аутов. |
| `factor:G11:algorithm_and_counterexamples` | Source Credibility | Разработка и проверка | Независимый расчёт и контрпримеры. Сохранённый ответ, дата, точный домен, исключение дублей и тайм-аутов. |
| `factor:G11:recommendation_ui_pdf_reanalysis` | Source Credibility | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Сохранённый ответ, дата, точный домен, исключение дублей и тайм-аутов. |
| `factor:G12:source_contract` | Unique Information | Разработка и проверка | Источник, дата, полнота и область данных. Сохранённый ответ, дата, точный домен, исключение дублей и тайм-аутов. |
| `factor:G12:algorithm_and_counterexamples` | Unique Information | Разработка и проверка | Независимый расчёт и контрпримеры. Сохранённый ответ, дата, точный домен, исключение дублей и тайм-аутов. |
| `factor:G12:recommendation_ui_pdf_reanalysis` | Unique Information | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Сохранённый ответ, дата, точный домен, исключение дублей и тайм-аутов. |
| `factor:G13:source_contract` | Answer Completeness | Разработка и проверка | Источник, дата, полнота и область данных. Сохранённый ответ, дата, точный домен, исключение дублей и тайм-аутов. |
| `factor:G13:algorithm_and_counterexamples` | Answer Completeness | Разработка и проверка | Независимый расчёт и контрпримеры. Сохранённый ответ, дата, точный домен, исключение дублей и тайм-аутов. |
| `factor:G13:recommendation_ui_pdf_reanalysis` | Answer Completeness | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Сохранённый ответ, дата, точный домен, исключение дублей и тайм-аутов. |
| `factor:G17:source_contract` | Topical Authority | Разработка и проверка | Источник, дата, полнота и область данных. Сохранённый ответ, дата, точный домен, исключение дублей и тайм-аутов. |
| `factor:G17:algorithm_and_counterexamples` | Topical Authority | Разработка и проверка | Независимый расчёт и контрпримеры. Сохранённый ответ, дата, точный домен, исключение дублей и тайм-аутов. |
| `factor:G17:recommendation_ui_pdf_reanalysis` | Topical Authority | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Сохранённый ответ, дата, точный домен, исключение дублей и тайм-аутов. |
| `factor:G19:source_contract` | AI Referral Traffic | Разработка и проверка | Источник, дата, полнота и область данных. Сохранённый ответ, дата, точный домен, исключение дублей и тайм-аутов. |
| `factor:G19:algorithm_and_counterexamples` | AI Referral Traffic | Разработка и проверка | Независимый расчёт и контрпримеры. Сохранённый ответ, дата, точный домен, исключение дублей и тайм-аутов. |
| `factor:G19:recommendation_ui_pdf_reanalysis` | AI Referral Traffic | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Сохранённый ответ, дата, точный домен, исключение дублей и тайм-аутов. |
| `factor:G22:source_contract` | Prompt Coverage | Разработка и проверка | Источник, дата, полнота и область данных. Сохранённый ответ, дата, точный домен, исключение дублей и тайм-аутов. |
| `factor:G22:algorithm_and_counterexamples` | Prompt Coverage | Разработка и проверка | Независимый расчёт и контрпримеры. Сохранённый ответ, дата, точный домен, исключение дублей и тайм-аутов. |
| `factor:G22:recommendation_ui_pdf_reanalysis` | Prompt Coverage | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Сохранённый ответ, дата, точный домен, исключение дублей и тайм-аутов. |
| `factor:G23:source_contract` | Competitor AI Share | Разработка и проверка | Источник, дата, полнота и область данных. Сохранённый ответ, дата, точный домен, исключение дублей и тайм-аутов. |
| `factor:G23:algorithm_and_counterexamples` | Competitor AI Share | Разработка и проверка | Независимый расчёт и контрпримеры. Сохранённый ответ, дата, точный домен, исключение дублей и тайм-аутов. |
| `factor:G23:recommendation_ui_pdf_reanalysis` | Competitor AI Share | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Сохранённый ответ, дата, точный домен, исключение дублей и тайм-аутов. |
| `factor:G24:source_contract` | AI Brand Visibility | Разработка и проверка | Источник, дата, полнота и область данных. Сохранённый ответ, дата, точный домен, исключение дублей и тайм-аутов. |
| `factor:G24:algorithm_and_counterexamples` | AI Brand Visibility | Разработка и проверка | Независимый расчёт и контрпримеры. Сохранённый ответ, дата, точный домен, исключение дублей и тайм-аутов. |
| `factor:G24:recommendation_ui_pdf_reanalysis` | AI Brand Visibility | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Сохранённый ответ, дата, точный домен, исключение дублей и тайм-аутов. |
| `factor:G25:source_contract` | AI Recommendation Presence | Разработка и проверка | Источник, дата, полнота и область данных. Сохранённый ответ, дата, точный домен, исключение дублей и тайм-аутов. |
| `factor:G25:algorithm_and_counterexamples` | AI Recommendation Presence | Разработка и проверка | Независимый расчёт и контрпримеры. Сохранённый ответ, дата, точный домен, исключение дублей и тайм-аутов. |
| `factor:G25:recommendation_ui_pdf_reanalysis` | AI Recommendation Presence | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Сохранённый ответ, дата, точный домен, исключение дублей и тайм-аутов. |
| `factor:G26:source_contract` | AI Source Attribution | Разработка и проверка | Источник, дата, полнота и область данных. Сохранённый ответ, дата, точный домен, исключение дублей и тайм-аутов. |
| `factor:G26:algorithm_and_counterexamples` | AI Source Attribution | Разработка и проверка | Независимый расчёт и контрпримеры. Сохранённый ответ, дата, точный домен, исключение дублей и тайм-аутов. |
| `factor:G26:recommendation_ui_pdf_reanalysis` | AI Source Attribution | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Сохранённый ответ, дата, точный домен, исключение дублей и тайм-аутов. |
| `factor:G28:source_contract` | AI Answer Coverage | Разработка и проверка | Источник, дата, полнота и область данных. Сохранённый ответ, дата, точный домен, исключение дублей и тайм-аутов. |
| `factor:G28:algorithm_and_counterexamples` | AI Answer Coverage | Разработка и проверка | Независимый расчёт и контрпримеры. Сохранённый ответ, дата, точный домен, исключение дублей и тайм-аутов. |
| `factor:G28:recommendation_ui_pdf_reanalysis` | AI Answer Coverage | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Сохранённый ответ, дата, точный домен, исключение дублей и тайм-аутов. |
| `factor:G29:source_contract` | Brand Entity Consistency | Разработка и проверка | Источник, дата, полнота и область данных. Сохранённый ответ, дата, точный домен, исключение дублей и тайм-аутов. |
| `factor:G29:algorithm_and_counterexamples` | Brand Entity Consistency | Разработка и проверка | Независимый расчёт и контрпримеры. Сохранённый ответ, дата, точный домен, исключение дублей и тайм-аутов. |
| `factor:G29:recommendation_ui_pdf_reanalysis` | Brand Entity Consistency | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Сохранённый ответ, дата, точный домен, исключение дублей и тайм-аутов. |
| `factor:K14:source_contract` | AI Overviews presence, если можно подтвердить | Разработка и проверка | Источник, дата, полнота и область данных. Сохранённый ответ, дата, точный домен, исключение дублей и тайм-аутов. |
| `factor:K14:algorithm_and_counterexamples` | AI Overviews presence, если можно подтвердить | Разработка и проверка | Независимый расчёт и контрпримеры. Сохранённый ответ, дата, точный домен, исключение дублей и тайм-аутов. |
| `factor:K14:recommendation_ui_pdf_reanalysis` | AI Overviews presence, если можно подтвердить | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Сохранённый ответ, дата, точный домен, исключение дублей и тайм-аутов. |
| `factor:O06:source_contract` | AI Monitoring | Разработка и проверка | Источник, дата, полнота и область данных. Сохранённый ответ, дата, точный домен, исключение дублей и тайм-аутов. |
| `factor:O06:algorithm_and_counterexamples` | AI Monitoring | Разработка и проверка | Независимый расчёт и контрпримеры. Сохранённый ответ, дата, точный домен, исключение дублей и тайм-аутов. |
| `factor:O06:recommendation_ui_pdf_reanalysis` | AI Monitoring | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Сохранённый ответ, дата, точный домен, исключение дублей и тайм-аутов. |
| `factor:P10:source_contract` | AI Citation Opportunities | Разработка и проверка | Источник, дата, полнота и область данных. Сохранённый ответ, дата, точный домен, исключение дублей и тайм-аутов. |
| `factor:P10:algorithm_and_counterexamples` | AI Citation Opportunities | Разработка и проверка | Независимый расчёт и контрпримеры. Сохранённый ответ, дата, точный домен, исключение дублей и тайм-аутов. |
| `factor:P10:recommendation_ui_pdf_reanalysis` | AI Citation Opportunities | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Сохранённый ответ, дата, точный домен, исключение дублей и тайм-аутов. |

## P0 · 2 · Источники и сравнения

| ID | Объект | Тип работы | Что проверить |
|---|---|---|---|
| `factor:K09:source_contract` | Title effectiveness | Разработка и проверка | Источник, дата, полнота и область данных. Несовместимые свойства, периоды, кампании, статус API и влияние позиции. Начать с O14 и существующих сравнений. |
| `factor:K09:algorithm_and_counterexamples` | Title effectiveness | Разработка и проверка | Независимый расчёт и контрпримеры. Несовместимые свойства, периоды, кампании, статус API и влияние позиции. Начать с O14 и существующих сравнений. |
| `factor:K09:recommendation_ui_pdf_reanalysis` | Title effectiveness | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Несовместимые свойства, периоды, кампании, статус API и влияние позиции. Начать с O14 и существующих сравнений. |
| `factor:O01:source_contract` | Google Search Console | Разработка и проверка | Источник, дата, полнота и область данных. Несовместимые свойства, периоды, кампании, статус API и влияние позиции. Начать с O14 и существующих сравнений. |
| `factor:O01:algorithm_and_counterexamples` | Google Search Console | Разработка и проверка | Независимый расчёт и контрпримеры. Несовместимые свойства, периоды, кампании, статус API и влияние позиции. Начать с O14 и существующих сравнений. |
| `factor:O01:recommendation_ui_pdf_reanalysis` | Google Search Console | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Несовместимые свойства, периоды, кампании, статус API и влияние позиции. Начать с O14 и существующих сравнений. |
| `factor:O02:source_contract` | Google Analytics 4 | Разработка и проверка | Источник, дата, полнота и область данных. Несовместимые свойства, периоды, кампании, статус API и влияние позиции. Начать с O14 и существующих сравнений. |
| `factor:O02:algorithm_and_counterexamples` | Google Analytics 4 | Разработка и проверка | Независимый расчёт и контрпримеры. Несовместимые свойства, периоды, кампании, статус API и влияние позиции. Начать с O14 и существующих сравнений. |
| `factor:O02:recommendation_ui_pdf_reanalysis` | Google Analytics 4 | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Несовместимые свойства, периоды, кампании, статус API и влияние позиции. Начать с O14 и существующих сравнений. |
| `factor:O14:source_contract` | Historical comparisons | Разработка и проверка | Источник, дата, полнота и область данных. Несовместимые свойства, периоды, кампании, статус API и влияние позиции. Начать с O14 и существующих сравнений. |
| `factor:O14:algorithm_and_counterexamples` | Historical comparisons | Разработка и проверка | Независимый расчёт и контрпримеры. Несовместимые свойства, периоды, кампании, статус API и влияние позиции. Начать с O14 и существующих сравнений. |
| `factor:O14:recommendation_ui_pdf_reanalysis` | Historical comparisons | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Несовместимые свойства, периоды, кампании, статус API и влияние позиции. Начать с O14 и существующих сравнений. |
| `factor:O17:source_contract` | API data availability | Разработка и проверка | Источник, дата, полнота и область данных. Несовместимые свойства, периоды, кампании, статус API и влияние позиции. Начать с O14 и существующих сравнений. |
| `factor:O17:algorithm_and_counterexamples` | API data availability | Разработка и проверка | Независимый расчёт и контрпримеры. Несовместимые свойства, периоды, кампании, статус API и влияние позиции. Начать с O14 и существующих сравнений. |
| `factor:O17:recommendation_ui_pdf_reanalysis` | API data availability | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Несовместимые свойства, периоды, кампании, статус API и влияние позиции. Начать с O14 и существующих сравнений. |
| `factor:P14:source_contract` | Underperforming Landing Pages | Разработка и проверка | Источник, дата, полнота и область данных. Несовместимые свойства, периоды, кампании, статус API и влияние позиции. Начать с O14 и существующих сравнений. |
| `factor:P14:algorithm_and_counterexamples` | Underperforming Landing Pages | Разработка и проверка | Независимый расчёт и контрпримеры. Несовместимые свойства, периоды, кампании, статус API и влияние позиции. Начать с O14 и существующих сравнений. |
| `factor:P14:recommendation_ui_pdf_reanalysis` | Underperforming Landing Pages | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Несовместимые свойства, периоды, кампании, статус API и влияние позиции. Начать с O14 и существующих сравнений. |

## P0 · 2 · Локализация

| ID | Объект | Тип работы | Что проверить |
|---|---|---|---|
| `factor:N01:source_contract` | Google Business Profile | Разработка и проверка | Источник, дата, полнота и область данных. Проверить филиал, регион и сохранение смысла перевода. |
| `factor:N01:algorithm_and_counterexamples` | Google Business Profile | Разработка и проверка | Независимый расчёт и контрпримеры. Проверить филиал, регион и сохранение смысла перевода. |
| `factor:N01:recommendation_ui_pdf_reanalysis` | Google Business Profile | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Проверить филиал, регион и сохранение смысла перевода. |
| `factor:N02:source_contract` | Local relevance | Разработка и проверка | Источник, дата, полнота и область данных. Проверить филиал, регион и сохранение смысла перевода. |
| `factor:N02:algorithm_and_counterexamples` | Local relevance | Разработка и проверка | Независимый расчёт и контрпримеры. Проверить филиал, регион и сохранение смысла перевода. |
| `factor:N02:recommendation_ui_pdf_reanalysis` | Local relevance | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Проверить филиал, регион и сохранение смысла перевода. |
| `factor:N03:source_contract` | Business information consistency | Разработка и проверка | Источник, дата, полнота и область данных. Проверить филиал, регион и сохранение смысла перевода. |
| `factor:N03:algorithm_and_counterexamples` | Business information consistency | Разработка и проверка | Независимый расчёт и контрпримеры. Проверить филиал, регион и сохранение смысла перевода. |
| `factor:N03:recommendation_ui_pdf_reanalysis` | Business information consistency | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Проверить филиал, регион и сохранение смысла перевода. |
| `factor:N07:source_contract` | Local reviews | Разработка и проверка | Источник, дата, полнота и область данных. Проверить филиал, регион и сохранение смысла перевода. |
| `factor:N07:algorithm_and_counterexamples` | Local reviews | Разработка и проверка | Независимый расчёт и контрпримеры. Проверить филиал, регион и сохранение смысла перевода. |
| `factor:N07:recommendation_ui_pdf_reanalysis` | Local reviews | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Проверить филиал, регион и сохранение смысла перевода. |
| `factor:N08:source_contract` | Local landing pages | Разработка и проверка | Источник, дата, полнота и область данных. Проверить филиал, регион и сохранение смысла перевода. |
| `factor:N08:algorithm_and_counterexamples` | Local landing pages | Разработка и проверка | Независимый расчёт и контрпримеры. Проверить филиал, регион и сохранение смысла перевода. |
| `factor:N08:recommendation_ui_pdf_reanalysis` | Local landing pages | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Проверить филиал, регион и сохранение смысла перевода. |
| `factor:N09:source_contract` | Regional search intent | Разработка и проверка | Источник, дата, полнота и область данных. Проверить филиал, регион и сохранение смысла перевода. |
| `factor:N09:algorithm_and_counterexamples` | Regional search intent | Разработка и проверка | Независимый расчёт и контрпримеры. Проверить филиал, регион и сохранение смысла перевода. |
| `factor:N09:recommendation_ui_pdf_reanalysis` | Regional search intent | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Проверить филиал, регион и сохранение смысла перевода. |
| `factor:N13:source_contract` | Regional content | Разработка и проверка | Источник, дата, полнота и область данных. Проверить филиал, регион и сохранение смысла перевода. |
| `factor:N13:algorithm_and_counterexamples` | Regional content | Разработка и проверка | Независимый расчёт и контрпримеры. Проверить филиал, регион и сохранение смысла перевода. |
| `factor:N13:recommendation_ui_pdf_reanalysis` | Regional content | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Проверить филиал, регион и сохранение смысла перевода. |
| `factor:N14:source_contract` | Translation quality | Разработка и проверка | Источник, дата, полнота и область данных. Проверить филиал, регион и сохранение смысла перевода. |
| `factor:N14:algorithm_and_counterexamples` | Translation quality | Разработка и проверка | Независимый расчёт и контрпримеры. Проверить филиал, регион и сохранение смысла перевода. |
| `factor:N14:recommendation_ui_pdf_reanalysis` | Translation quality | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Проверить филиал, регион и сохранение смысла перевода. |

## P0 · 2 · Поиск и рынок

| ID | Объект | Тип работы | Что проверить |
|---|---|---|---|
| `factor:A33:source_contract` | Index coverage | Разработка и проверка | Источник, дата, полнота и область данных. Разделять содержимое страницы, реальную выдачу и импортированные наблюдения. |
| `factor:A33:algorithm_and_counterexamples` | Index coverage | Разработка и проверка | Независимый расчёт и контрпримеры. Разделять содержимое страницы, реальную выдачу и импортированные наблюдения. |
| `factor:A33:recommendation_ui_pdf_reanalysis` | Index coverage | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Разделять содержимое страницы, реальную выдачу и импортированные наблюдения. |
| `factor:J01:source_contract` | Informational intent | Разработка и проверка | Источник, дата, полнота и область данных. Разделять содержимое страницы, реальную выдачу и импортированные наблюдения. |
| `factor:J01:algorithm_and_counterexamples` | Informational intent | Разработка и проверка | Независимый расчёт и контрпримеры. Разделять содержимое страницы, реальную выдачу и импортированные наблюдения. |
| `factor:J01:recommendation_ui_pdf_reanalysis` | Informational intent | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Разделять содержимое страницы, реальную выдачу и импортированные наблюдения. |
| `factor:J02:source_contract` | Commercial intent | Разработка и проверка | Источник, дата, полнота и область данных. Разделять содержимое страницы, реальную выдачу и импортированные наблюдения. |
| `factor:J02:algorithm_and_counterexamples` | Commercial intent | Разработка и проверка | Независимый расчёт и контрпримеры. Разделять содержимое страницы, реальную выдачу и импортированные наблюдения. |
| `factor:J02:recommendation_ui_pdf_reanalysis` | Commercial intent | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Разделять содержимое страницы, реальную выдачу и импортированные наблюдения. |
| `factor:J03:source_contract` | Transactional intent | Разработка и проверка | Источник, дата, полнота и область данных. Разделять содержимое страницы, реальную выдачу и импортированные наблюдения. |
| `factor:J03:algorithm_and_counterexamples` | Transactional intent | Разработка и проверка | Независимый расчёт и контрпримеры. Разделять содержимое страницы, реальную выдачу и импортированные наблюдения. |
| `factor:J03:recommendation_ui_pdf_reanalysis` | Transactional intent | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Разделять содержимое страницы, реальную выдачу и импортированные наблюдения. |
| `factor:J04:source_contract` | Navigational intent | Разработка и проверка | Источник, дата, полнота и область данных. Разделять содержимое страницы, реальную выдачу и импортированные наблюдения. |
| `factor:J04:algorithm_and_counterexamples` | Navigational intent | Разработка и проверка | Независимый расчёт и контрпримеры. Разделять содержимое страницы, реальную выдачу и импортированные наблюдения. |
| `factor:J04:recommendation_ui_pdf_reanalysis` | Navigational intent | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Разделять содержимое страницы, реальную выдачу и импортированные наблюдения. |
| `factor:J05:source_contract` | Local intent | Разработка и проверка | Источник, дата, полнота и область данных. Разделять содержимое страницы, реальную выдачу и импортированные наблюдения. |
| `factor:J05:algorithm_and_counterexamples` | Local intent | Разработка и проверка | Независимый расчёт и контрпримеры. Разделять содержимое страницы, реальную выдачу и импортированные наблюдения. |
| `factor:J05:recommendation_ui_pdf_reanalysis` | Local intent | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Разделять содержимое страницы, реальную выдачу и импортированные наблюдения. |
| `factor:J06:source_contract` | SERP competitors | Разработка и проверка | Источник, дата, полнота и область данных. Разделять содержимое страницы, реальную выдачу и импортированные наблюдения. |
| `factor:J06:algorithm_and_counterexamples` | SERP competitors | Разработка и проверка | Независимый расчёт и контрпримеры. Разделять содержимое страницы, реальную выдачу и импортированные наблюдения. |
| `factor:J06:recommendation_ui_pdf_reanalysis` | SERP competitors | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Разделять содержимое страницы, реальную выдачу и импортированные наблюдения. |
| `factor:J10:source_contract` | Competitor ranking | Разработка и проверка | Источник, дата, полнота и область данных. Разделять содержимое страницы, реальную выдачу и импортированные наблюдения. |
| `factor:J10:algorithm_and_counterexamples` | Competitor ranking | Разработка и проверка | Независимый расчёт и контрпримеры. Разделять содержимое страницы, реальную выдачу и импортированные наблюдения. |
| `factor:J10:recommendation_ui_pdf_reanalysis` | Competitor ranking | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Разделять содержимое страницы, реальную выдачу и импортированные наблюдения. |
| `factor:J14:source_contract` | SERP features | Разработка и проверка | Источник, дата, полнота и область данных. Разделять содержимое страницы, реальную выдачу и импортированные наблюдения. |
| `factor:J14:algorithm_and_counterexamples` | SERP features | Разработка и проверка | Независимый расчёт и контрпримеры. Разделять содержимое страницы, реальную выдачу и импортированные наблюдения. |
| `factor:J14:recommendation_ui_pdf_reanalysis` | SERP features | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Разделять содержимое страницы, реальную выдачу и импортированные наблюдения. |
| `factor:J16:source_contract` | Seasonal demand | Разработка и проверка | Источник, дата, полнота и область данных. Разделять содержимое страницы, реальную выдачу и импортированные наблюдения. |
| `factor:J16:algorithm_and_counterexamples` | Seasonal demand | Разработка и проверка | Независимый расчёт и контрпримеры. Разделять содержимое страницы, реальную выдачу и импортированные наблюдения. |
| `factor:J16:recommendation_ui_pdf_reanalysis` | Seasonal demand | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Разделять содержимое страницы, реальную выдачу и импортированные наблюдения. |
| `factor:J17:source_contract` | Commercial relevance | Разработка и проверка | Источник, дата, полнота и область данных. Разделять содержимое страницы, реальную выдачу и импортированные наблюдения. |
| `factor:J17:algorithm_and_counterexamples` | Commercial relevance | Разработка и проверка | Независимый расчёт и контрпримеры. Разделять содержимое страницы, реальную выдачу и импортированные наблюдения. |
| `factor:J17:recommendation_ui_pdf_reanalysis` | Commercial relevance | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Разделять содержимое страницы, реальную выдачу и импортированные наблюдения. |
| `factor:K10:source_contract` | Description effectiveness | Разработка и проверка | Источник, дата, полнота и область данных. Разделять содержимое страницы, реальную выдачу и импортированные наблюдения. |
| `factor:K10:algorithm_and_counterexamples` | Description effectiveness | Разработка и проверка | Независимый расчёт и контрпримеры. Разделять содержимое страницы, реальную выдачу и импортированные наблюдения. |
| `factor:K10:recommendation_ui_pdf_reanalysis` | Description effectiveness | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Разделять содержимое страницы, реальную выдачу и импортированные наблюдения. |
| `factor:K11:source_contract` | Rich results | Разработка и проверка | Источник, дата, полнота и область данных. Разделять содержимое страницы, реальную выдачу и импортированные наблюдения. |
| `factor:K11:algorithm_and_counterexamples` | Rich results | Разработка и проверка | Независимый расчёт и контрпримеры. Разделять содержимое страницы, реальную выдачу и импортированные наблюдения. |
| `factor:K11:recommendation_ui_pdf_reanalysis` | Rich results | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Разделять содержимое страницы, реальную выдачу и импортированные наблюдения. |
| `factor:K12:source_contract` | SERP features | Разработка и проверка | Источник, дата, полнота и область данных. Разделять содержимое страницы, реальную выдачу и импортированные наблюдения. |
| `factor:K12:algorithm_and_counterexamples` | SERP features | Разработка и проверка | Независимый расчёт и контрпримеры. Разделять содержимое страницы, реальную выдачу и импортированные наблюдения. |
| `factor:K12:recommendation_ui_pdf_reanalysis` | SERP features | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Разделять содержимое страницы, реальную выдачу и импортированные наблюдения. |
| `factor:K13:source_contract` | Search appearance | Разработка и проверка | Источник, дата, полнота и область данных. Разделять содержимое страницы, реальную выдачу и импортированные наблюдения. |
| `factor:K13:algorithm_and_counterexamples` | Search appearance | Разработка и проверка | Независимый расчёт и контрпримеры. Разделять содержимое страницы, реальную выдачу и импортированные наблюдения. |
| `factor:K13:recommendation_ui_pdf_reanalysis` | Search appearance | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Разделять содержимое страницы, реальную выдачу и импортированные наблюдения. |
| `factor:K17:source_contract` | Search demand changes | Разработка и проверка | Источник, дата, полнота и область данных. Разделять содержимое страницы, реальную выдачу и импортированные наблюдения. |
| `factor:K17:algorithm_and_counterexamples` | Search demand changes | Разработка и проверка | Независимый расчёт и контрпримеры. Разделять содержимое страницы, реальную выдачу и импортированные наблюдения. |
| `factor:K17:recommendation_ui_pdf_reanalysis` | Search demand changes | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Разделять содержимое страницы, реальную выдачу и импортированные наблюдения. |
| `factor:O04:source_contract` | DataForSEO | Разработка и проверка | Источник, дата, полнота и область данных. Разделять содержимое страницы, реальную выдачу и импортированные наблюдения. |
| `factor:O04:algorithm_and_counterexamples` | DataForSEO | Разработка и проверка | Независимый расчёт и контрпримеры. Разделять содержимое страницы, реальную выдачу и импортированные наблюдения. |
| `factor:O04:recommendation_ui_pdf_reanalysis` | DataForSEO | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Разделять содержимое страницы, реальную выдачу и импортированные наблюдения. |
| `factor:P09:source_contract` | Low Commercial Intent Traffic | Разработка и проверка | Источник, дата, полнота и область данных. Разделять содержимое страницы, реальную выдачу и импортированные наблюдения. |
| `factor:P09:algorithm_and_counterexamples` | Low Commercial Intent Traffic | Разработка и проверка | Независимый расчёт и контрпримеры. Разделять содержимое страницы, реальную выдачу и импортированные наблюдения. |
| `factor:P09:recommendation_ui_pdf_reanalysis` | Low Commercial Intent Traffic | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Разделять содержимое страницы, реальную выдачу и импортированные наблюдения. |
| `factor:P15:source_contract` | High-Value Keyword Opportunities | Разработка и проверка | Источник, дата, полнота и область данных. Разделять содержимое страницы, реальную выдачу и импортированные наблюдения. |
| `factor:P15:algorithm_and_counterexamples` | High-Value Keyword Opportunities | Разработка и проверка | Независимый расчёт и контрпримеры. Разделять содержимое страницы, реальную выдачу и импортированные наблюдения. |
| `factor:P15:recommendation_ui_pdf_reanalysis` | High-Value Keyword Opportunities | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Разделять содержимое страницы, реальную выдачу и импортированные наблюдения. |
| `factor:P17:source_contract` | SERP Feature Opportunities | Разработка и проверка | Источник, дата, полнота и область данных. Разделять содержимое страницы, реальную выдачу и импортированные наблюдения. |
| `factor:P17:algorithm_and_counterexamples` | SERP Feature Opportunities | Разработка и проверка | Независимый расчёт и контрпримеры. Разделять содержимое страницы, реальную выдачу и импортированные наблюдения. |
| `factor:P17:recommendation_ui_pdf_reanalysis` | SERP Feature Opportunities | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Разделять содержимое страницы, реальную выдачу и импортированные наблюдения. |
| `factor:P20:source_contract` | Competitor Weakness Opportunities | Разработка и проверка | Источник, дата, полнота и область данных. Разделять содержимое страницы, реальную выдачу и импортированные наблюдения. |
| `factor:P20:algorithm_and_counterexamples` | Competitor Weakness Opportunities | Разработка и проверка | Независимый расчёт и контрпримеры. Разделять содержимое страницы, реальную выдачу и импортированные наблюдения. |
| `factor:P20:recommendation_ui_pdf_reanalysis` | Competitor Weakness Opportunities | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Разделять содержимое страницы, реальную выдачу и импортированные наблюдения. |

## P0 · 2 · Скорость

| ID | Объект | Тип работы | Что проверить |
|---|---|---|---|
| `factor:C10:source_contract` | Image compression | Разработка и проверка | Источник, дата, полнота и область данных. Одинаковая методика, устройство и тип измерения. |
| `factor:C10:algorithm_and_counterexamples` | Image compression | Разработка и проверка | Независимый расчёт и контрпримеры. Одинаковая методика, устройство и тип измерения. |
| `factor:C10:recommendation_ui_pdf_reanalysis` | Image compression | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Одинаковая методика, устройство и тип измерения. |
| `factor:C14:source_contract` | CDN | Разработка и проверка | Источник, дата, полнота и область данных. Одинаковая методика, устройство и тип измерения. |
| `factor:C14:algorithm_and_counterexamples` | CDN | Разработка и проверка | Независимый расчёт и контрпримеры. Одинаковая методика, устройство и тип измерения. |
| `factor:C14:recommendation_ui_pdf_reanalysis` | CDN | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Одинаковая методика, устройство и тип измерения. |
| `factor:C17:source_contract` | Mobile performance | Разработка и проверка | Источник, дата, полнота и область данных. Одинаковая методика, устройство и тип измерения. |
| `factor:C17:algorithm_and_counterexamples` | Mobile performance | Разработка и проверка | Независимый расчёт и контрпримеры. Одинаковая методика, устройство и тип измерения. |
| `factor:C17:recommendation_ui_pdf_reanalysis` | Mobile performance | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Одинаковая методика, устройство и тип измерения. |
| `factor:C18:source_contract` | Desktop performance | Разработка и проверка | Источник, дата, полнота и область данных. Одинаковая методика, устройство и тип измерения. |
| `factor:C18:algorithm_and_counterexamples` | Desktop performance | Разработка и проверка | Независимый расчёт и контрпримеры. Одинаковая методика, устройство и тип измерения. |
| `factor:C18:recommendation_ui_pdf_reanalysis` | Desktop performance | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Одинаковая методика, устройство и тип измерения. |
| `factor:C21:source_contract` | Main-thread blocking | Разработка и проверка | Источник, дата, полнота и область данных. Одинаковая методика, устройство и тип измерения. |
| `factor:C21:algorithm_and_counterexamples` | Main-thread blocking | Разработка и проверка | Независимый расчёт и контрпримеры. Одинаковая методика, устройство и тип измерения. |
| `factor:C21:recommendation_ui_pdf_reanalysis` | Main-thread blocking | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Одинаковая методика, устройство и тип измерения. |
| `factor:O03:source_contract` | PageSpeed Insights | Разработка и проверка | Источник, дата, полнота и область данных. Одинаковая методика, устройство и тип измерения. |
| `factor:O03:algorithm_and_counterexamples` | PageSpeed Insights | Разработка и проверка | Независимый расчёт и контрпримеры. Одинаковая методика, устройство и тип измерения. |
| `factor:O03:recommendation_ui_pdf_reanalysis` | PageSpeed Insights | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Одинаковая методика, устройство и тип измерения. |

## P0 · 2 · Содержание и доверие

| ID | Объект | Тип работы | Что проверить |
|---|---|---|---|
| `factor:B07:source_contract` | Search Intent | Разработка и проверка | Источник, дата, полнота и область данных. Ручная оценка спорных случаев, автор, дата и первичный источник. |
| `factor:B07:algorithm_and_counterexamples` | Search Intent | Разработка и проверка | Независимый расчёт и контрпримеры. Ручная оценка спорных случаев, автор, дата и первичный источник. |
| `factor:B07:recommendation_ui_pdf_reanalysis` | Search Intent | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Ручная оценка спорных случаев, автор, дата и первичный источник. |
| `factor:B09:source_contract` | Content Originality | Разработка и проверка | Источник, дата, полнота и область данных. Ручная оценка спорных случаев, автор, дата и первичный источник. |
| `factor:B09:algorithm_and_counterexamples` | Content Originality | Разработка и проверка | Независимый расчёт и контрпримеры. Ручная оценка спорных случаев, автор, дата и первичный источник. |
| `factor:B09:recommendation_ui_pdf_reanalysis` | Content Originality | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Ручная оценка спорных случаев, автор, дата и первичный источник. |
| `factor:B23:source_contract` | Content Accuracy | Разработка и проверка | Источник, дата, полнота и область данных. Ручная оценка спорных случаев, автор, дата и первичный источник. |
| `factor:B23:algorithm_and_counterexamples` | Content Accuracy | Разработка и проверка | Независимый расчёт и контрпримеры. Ручная оценка спорных случаев, автор, дата и первичный источник. |
| `factor:B23:recommendation_ui_pdf_reanalysis` | Content Accuracy | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Ручная оценка спорных случаев, автор, дата и первичный источник. |
| `factor:B24:source_contract` | Search Intent Alignment | Разработка и проверка | Источник, дата, полнота и область данных. Ручная оценка спорных случаев, автор, дата и первичный источник. |
| `factor:B24:algorithm_and_counterexamples` | Search Intent Alignment | Разработка и проверка | Независимый расчёт и контрпримеры. Ручная оценка спорных случаев, автор, дата и первичный источник. |
| `factor:B24:recommendation_ui_pdf_reanalysis` | Search Intent Alignment | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Ручная оценка спорных случаев, автор, дата и первичный источник. |
| `factor:B30:source_contract` | Information Gain | Разработка и проверка | Источник, дата, полнота и область данных. Ручная оценка спорных случаев, автор, дата и первичный источник. |
| `factor:B30:algorithm_and_counterexamples` | Information Gain | Разработка и проверка | Независимый расчёт и контрпримеры. Ручная оценка спорных случаев, автор, дата и первичный источник. |
| `factor:B30:recommendation_ui_pdf_reanalysis` | Information Gain | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Ручная оценка спорных случаев, автор, дата и первичный источник. |
| `factor:B31:source_contract` | Helpful Content | Разработка и проверка | Источник, дата, полнота и область данных. Ручная оценка спорных случаев, автор, дата и первичный источник. |
| `factor:B31:algorithm_and_counterexamples` | Helpful Content | Разработка и проверка | Независимый расчёт и контрпримеры. Ручная оценка спорных случаев, автор, дата и первичный источник. |
| `factor:B31:recommendation_ui_pdf_reanalysis` | Helpful Content | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Ручная оценка спорных случаев, автор, дата и первичный источник. |
| `factor:D01:source_contract` | Experience | Разработка и проверка | Источник, дата, полнота и область данных. Ручная оценка спорных случаев, автор, дата и первичный источник. |
| `factor:D01:algorithm_and_counterexamples` | Experience | Разработка и проверка | Независимый расчёт и контрпримеры. Ручная оценка спорных случаев, автор, дата и первичный источник. |
| `factor:D01:recommendation_ui_pdf_reanalysis` | Experience | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Ручная оценка спорных случаев, автор, дата и первичный источник. |
| `factor:D02:source_contract` | Expertise | Разработка и проверка | Источник, дата, полнота и область данных. Ручная оценка спорных случаев, автор, дата и первичный источник. |
| `factor:D02:algorithm_and_counterexamples` | Expertise | Разработка и проверка | Независимый расчёт и контрпримеры. Ручная оценка спорных случаев, автор, дата и первичный источник. |
| `factor:D02:recommendation_ui_pdf_reanalysis` | Expertise | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Ручная оценка спорных случаев, автор, дата и первичный источник. |
| `factor:D03:source_contract` | Authoritativeness | Разработка и проверка | Источник, дата, полнота и область данных. Ручная оценка спорных случаев, автор, дата и первичный источник. |
| `factor:D03:algorithm_and_counterexamples` | Authoritativeness | Разработка и проверка | Независимый расчёт и контрпримеры. Ручная оценка спорных случаев, автор, дата и первичный источник. |
| `factor:D03:recommendation_ui_pdf_reanalysis` | Authoritativeness | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Ручная оценка спорных случаев, автор, дата и первичный источник. |
| `factor:D04:source_contract` | Trustworthiness | Разработка и проверка | Источник, дата, полнота и область данных. Ручная оценка спорных случаев, автор, дата и первичный источник. |
| `factor:D04:algorithm_and_counterexamples` | Trustworthiness | Разработка и проверка | Независимый расчёт и контрпримеры. Ручная оценка спорных случаев, автор, дата и первичный источник. |
| `factor:D04:recommendation_ui_pdf_reanalysis` | Trustworthiness | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Ручная оценка спорных случаев, автор, дата и первичный источник. |
| `factor:D10:source_contract` | Source credibility | Разработка и проверка | Источник, дата, полнота и область данных. Ручная оценка спорных случаев, автор, дата и первичный источник. |
| `factor:D10:algorithm_and_counterexamples` | Source credibility | Разработка и проверка | Независимый расчёт и контрпримеры. Ручная оценка спорных случаев, автор, дата и первичный источник. |
| `factor:D10:recommendation_ui_pdf_reanalysis` | Source credibility | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Ручная оценка спорных случаев, автор, дата и первичный источник. |
| `factor:D11:source_contract` | Factual accuracy | Разработка и проверка | Источник, дата, полнота и область данных. Ручная оценка спорных случаев, автор, дата и первичный источник. |
| `factor:D11:algorithm_and_counterexamples` | Factual accuracy | Разработка и проверка | Независимый расчёт и контрпримеры. Ручная оценка спорных случаев, автор, дата и первичный источник. |
| `factor:D11:recommendation_ui_pdf_reanalysis` | Factual accuracy | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Ручная оценка спорных случаев, автор, дата и первичный источник. |
| `factor:D13:source_contract` | Real case studies | Разработка и проверка | Источник, дата, полнота и область данных. Ручная оценка спорных случаев, автор, дата и первичный источник. |
| `factor:D13:algorithm_and_counterexamples` | Real case studies | Разработка и проверка | Независимый расчёт и контрпримеры. Ручная оценка спорных случаев, автор, дата и первичный источник. |
| `factor:D13:recommendation_ui_pdf_reanalysis` | Real case studies | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Ручная оценка спорных случаев, автор, дата и первичный источник. |
| `factor:D14:source_contract` | Testimonials | Разработка и проверка | Источник, дата, полнота и область данных. Ручная оценка спорных случаев, автор, дата и первичный источник. |
| `factor:D14:algorithm_and_counterexamples` | Testimonials | Разработка и проверка | Независимый расчёт и контрпримеры. Ручная оценка спорных случаев, автор, дата и первичный источник. |
| `factor:D14:recommendation_ui_pdf_reanalysis` | Testimonials | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Ручная оценка спорных случаев, автор, дата и первичный источник. |
| `factor:D15:source_contract` | Reviews | Разработка и проверка | Источник, дата, полнота и область данных. Ручная оценка спорных случаев, автор, дата и первичный источник. |
| `factor:D15:algorithm_and_counterexamples` | Reviews | Разработка и проверка | Независимый расчёт и контрпримеры. Ручная оценка спорных случаев, автор, дата и первичный источник. |
| `factor:D15:recommendation_ui_pdf_reanalysis` | Reviews | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Ручная оценка спорных случаев, автор, дата и первичный источник. |
| `factor:D16:source_contract` | Content ownership | Разработка и проверка | Источник, дата, полнота и область данных. Ручная оценка спорных случаев, автор, дата и первичный источник. |
| `factor:D16:algorithm_and_counterexamples` | Content ownership | Разработка и проверка | Независимый расчёт и контрпримеры. Ручная оценка спорных случаев, автор, дата и первичный источник. |
| `factor:D16:recommendation_ui_pdf_reanalysis` | Content ownership | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Ручная оценка спорных случаев, автор, дата и первичный источник. |
| `factor:D17:source_contract` | Editorial transparency | Разработка и проверка | Источник, дата, полнота и область данных. Ручная оценка спорных случаев, автор, дата и первичный источник. |
| `factor:D17:algorithm_and_counterexamples` | Editorial transparency | Разработка и проверка | Независимый расчёт и контрпримеры. Ручная оценка спорных случаев, автор, дата и первичный источник. |
| `factor:D17:recommendation_ui_pdf_reanalysis` | Editorial transparency | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Ручная оценка спорных случаев, автор, дата и первичный источник. |
| `factor:D19:source_contract` | Reputation signals | Разработка и проверка | Источник, дата, полнота и область данных. Ручная оценка спорных случаев, автор, дата и первичный источник. |
| `factor:D19:algorithm_and_counterexamples` | Reputation signals | Разработка и проверка | Независимый расчёт и контрпримеры. Ручная оценка спорных случаев, автор, дата и первичный источник. |
| `factor:D19:recommendation_ui_pdf_reanalysis` | Reputation signals | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Ручная оценка спорных случаев, автор, дата и первичный источник. |
| `factor:D20:source_contract` | Commercial trust | Разработка и проверка | Источник, дата, полнота и область данных. Ручная оценка спорных случаев, автор, дата и первичный источник. |
| `factor:D20:algorithm_and_counterexamples` | Commercial trust | Разработка и проверка | Независимый расчёт и контрпримеры. Ручная оценка спорных случаев, автор, дата и первичный источник. |
| `factor:D20:recommendation_ui_pdf_reanalysis` | Commercial trust | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Ручная оценка спорных случаев, автор, дата и первичный источник. |
| `factor:D21:source_contract` | Potentially misleading claims | Разработка и проверка | Источник, дата, полнота и область данных. Ручная оценка спорных случаев, автор, дата и первичный источник. |
| `factor:D21:algorithm_and_counterexamples` | Potentially misleading claims | Разработка и проверка | Независимый расчёт и контрпримеры. Ручная оценка спорных случаев, автор, дата и первичный источник. |
| `factor:D21:recommendation_ui_pdf_reanalysis` | Potentially misleading claims | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Ручная оценка спорных случаев, автор, дата и первичный источник. |
| `factor:J11:source_contract` | Competitor content quality | Разработка и проверка | Источник, дата, полнота и область данных. Ручная оценка спорных случаев, автор, дата и первичный источник. |
| `factor:J11:algorithm_and_counterexamples` | Competitor content quality | Разработка и проверка | Независимый расчёт и контрпримеры. Ручная оценка спорных случаев, автор, дата и первичный источник. |
| `factor:J11:recommendation_ui_pdf_reanalysis` | Competitor content quality | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Ручная оценка спорных случаев, автор, дата и первичный источник. |
| `factor:P16:source_contract` | Content Refresh Opportunities | Разработка и проверка | Источник, дата, полнота и область данных. Ручная оценка спорных случаев, автор, дата и первичный источник. |
| `factor:P16:algorithm_and_counterexamples` | Content Refresh Opportunities | Разработка и проверка | Независимый расчёт и контрпримеры. Ручная оценка спорных случаев, автор, дата и первичный источник. |
| `factor:P16:recommendation_ui_pdf_reanalysis` | Content Refresh Opportunities | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Ручная оценка спорных случаев, автор, дата и первичный источник. |

## P0 · 2 · Ссылки и страницы

| ID | Объект | Тип работы | Что проверить |
|---|---|---|---|
| `factor:B08:source_contract` | Semantic Coverage | Разработка и проверка | Источник, дата, полнота и область данных. Повтор термина, неполный граф, навигация и основное содержание, noindex. |
| `factor:B08:algorithm_and_counterexamples` | Semantic Coverage | Разработка и проверка | Независимый расчёт и контрпримеры. Повтор термина, неполный граф, навигация и основное содержание, noindex. |
| `factor:B08:recommendation_ui_pdf_reanalysis` | Semantic Coverage | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Повтор термина, неполный граф, навигация и основное содержание, noindex. |
| `factor:B21:source_contract` | Topical Relevance | Разработка и проверка | Источник, дата, полнота и область данных. Повтор термина, неполный граф, навигация и основное содержание, noindex. |
| `factor:B21:algorithm_and_counterexamples` | Topical Relevance | Разработка и проверка | Независимый расчёт и контрпримеры. Повтор термина, неполный граф, навигация и основное содержание, noindex. |
| `factor:B21:recommendation_ui_pdf_reanalysis` | Topical Relevance | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Повтор термина, неполный граф, навигация и основное содержание, noindex. |
| `factor:B28:source_contract` | Topical Clusters | Разработка и проверка | Источник, дата, полнота и область данных. Повтор термина, неполный граф, навигация и основное содержание, noindex. |
| `factor:B28:algorithm_and_counterexamples` | Topical Clusters | Разработка и проверка | Независимый расчёт и контрпримеры. Повтор термина, неполный граф, навигация и основное содержание, noindex. |
| `factor:B28:recommendation_ui_pdf_reanalysis` | Topical Clusters | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Повтор термина, неполный граф, навигация и основное содержание, noindex. |
| `factor:B29:source_contract` | Entity Coverage | Разработка и проверка | Источник, дата, полнота и область данных. Повтор термина, неполный граф, навигация и основное содержание, noindex. |
| `factor:B29:algorithm_and_counterexamples` | Entity Coverage | Разработка и проверка | Независимый расчёт и контрпримеры. Повтор термина, неполный граф, навигация и основное содержание, noindex. |
| `factor:B29:recommendation_ui_pdf_reanalysis` | Entity Coverage | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Повтор термина, неполный граф, навигация и основное содержание, noindex. |
| `factor:B32:source_contract` | Content-to-Query Relevance | Разработка и проверка | Источник, дата, полнота и область данных. Повтор термина, неполный граф, навигация и основное содержание, noindex. |
| `factor:B32:algorithm_and_counterexamples` | Content-to-Query Relevance | Разработка и проверка | Независимый расчёт и контрпримеры. Повтор термина, неполный граф, навигация и основное содержание, noindex. |
| `factor:B32:recommendation_ui_pdf_reanalysis` | Content-to-Query Relevance | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Повтор термина, неполный граф, навигация и основное содержание, noindex. |
| `factor:J09:source_contract` | Topic gaps | Разработка и проверка | Источник, дата, полнота и область данных. Повтор термина, неполный граф, навигация и основное содержание, noindex. |
| `factor:J09:algorithm_and_counterexamples` | Topic gaps | Разработка и проверка | Независимый расчёт и контрпримеры. Повтор термина, неполный граф, навигация и основное содержание, noindex. |
| `factor:J09:recommendation_ui_pdf_reanalysis` | Topic gaps | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Повтор термина, неполный граф, навигация и основное содержание, noindex. |
| `factor:J12:source_contract` | Competitor page structure | Разработка и проверка | Источник, дата, полнота и область данных. Повтор термина, неполный граф, навигация и основное содержание, noindex. |
| `factor:J12:algorithm_and_counterexamples` | Competitor page structure | Разработка и проверка | Независимый расчёт и контрпримеры. Повтор термина, неполный граф, навигация и основное содержание, noindex. |
| `factor:J12:recommendation_ui_pdf_reanalysis` | Competitor page structure | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Повтор термина, неполный граф, навигация и основное содержание, noindex. |
| `factor:P04:source_contract` | Low Keyword Coverage | Разработка и проверка | Источник, дата, полнота и область данных. Повтор термина, неполный граф, навигация и основное содержание, noindex. |
| `factor:P04:algorithm_and_counterexamples` | Low Keyword Coverage | Разработка и проверка | Независимый расчёт и контрпримеры. Повтор термина, неполный граф, навигация и основное содержание, noindex. |
| `factor:P04:recommendation_ui_pdf_reanalysis` | Low Keyword Coverage | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Повтор термина, неполный граф, навигация и основное содержание, noindex. |
| `factor:P06:source_contract` | Competitor Content Gaps | Разработка и проверка | Источник, дата, полнота и область данных. Повтор термина, неполный граф, навигация и основное содержание, noindex. |
| `factor:P06:algorithm_and_counterexamples` | Competitor Content Gaps | Разработка и проверка | Независимый расчёт и контрпримеры. Повтор термина, неполный граф, навигация и основное содержание, noindex. |
| `factor:P06:recommendation_ui_pdf_reanalysis` | Competitor Content Gaps | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Повтор термина, неполный граф, навигация и основное содержание, noindex. |
| `factor:P08:source_contract` | Weak Internal Linking | Разработка и проверка | Источник, дата, полнота и область данных. Повтор термина, неполный граф, навигация и основное содержание, noindex. |
| `factor:P08:algorithm_and_counterexamples` | Weak Internal Linking | Разработка и проверка | Независимый расчёт и контрпримеры. Повтор термина, неполный граф, навигация и основное содержание, noindex. |
| `factor:P08:recommendation_ui_pdf_reanalysis` | Weak Internal Linking | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Повтор термина, неполный граф, навигация и основное содержание, noindex. |
| `factor:P11:source_contract` | Indexation Blockers | Разработка и проверка | Источник, дата, полнота и область данных. Повтор термина, неполный граф, навигация и основное содержание, noindex. |
| `factor:P11:algorithm_and_counterexamples` | Indexation Blockers | Разработка и проверка | Независимый расчёт и контрпримеры. Повтор термина, неполный граф, навигация и основное содержание, noindex. |
| `factor:P11:recommendation_ui_pdf_reanalysis` | Indexation Blockers | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Повтор термина, неполный граф, навигация и основное содержание, noindex. |
| `factor:P13:source_contract` | Missing Topic Clusters | Разработка и проверка | Источник, дата, полнота и область данных. Повтор термина, неполный граф, навигация и основное содержание, noindex. |
| `factor:P13:algorithm_and_counterexamples` | Missing Topic Clusters | Разработка и проверка | Независимый расчёт и контрпримеры. Повтор термина, неполный граф, навигация и основное содержание, noindex. |
| `factor:P13:recommendation_ui_pdf_reanalysis` | Missing Topic Clusters | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Повтор термина, неполный граф, навигация и основное содержание, noindex. |

## P0 · 2 · Удобство и мобильные устройства

| ID | Объект | Тип работы | Что проверить |
|---|---|---|---|
| `factor:H01:source_contract` | Value Proposition | Разработка и проверка | Источник, дата, полнота и область данных. Отличать реальный пользовательский замер от признака в HTML. |
| `factor:H01:algorithm_and_counterexamples` | Value Proposition | Разработка и проверка | Независимый расчёт и контрпримеры. Отличать реальный пользовательский замер от признака в HTML. |
| `factor:H01:recommendation_ui_pdf_reanalysis` | Value Proposition | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Отличать реальный пользовательский замер от признака в HTML. |
| `factor:H03:source_contract` | CTA Clarity | Разработка и проверка | Источник, дата, полнота и область данных. Отличать реальный пользовательский замер от признака в HTML. |
| `factor:H03:algorithm_and_counterexamples` | CTA Clarity | Разработка и проверка | Независимый расчёт и контрпримеры. Отличать реальный пользовательский замер от признака в HTML. |
| `factor:H03:recommendation_ui_pdf_reanalysis` | CTA Clarity | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Отличать реальный пользовательский замер от признака в HTML. |
| `factor:H04:source_contract` | Above-the-Fold Content | Разработка и проверка | Источник, дата, полнота и область данных. Отличать реальный пользовательский замер от признака в HTML. |
| `factor:H04:algorithm_and_counterexamples` | Above-the-Fold Content | Разработка и проверка | Независимый расчёт и контрпримеры. Отличать реальный пользовательский замер от признака в HTML. |
| `factor:H04:recommendation_ui_pdf_reanalysis` | Above-the-Fold Content | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Отличать реальный пользовательский замер от признака в HTML. |
| `factor:H06:source_contract` | Trust Signals | Разработка и проверка | Источник, дата, полнота и область данных. Отличать реальный пользовательский замер от признака в HTML. |
| `factor:H06:algorithm_and_counterexamples` | Trust Signals | Разработка и проверка | Независимый расчёт и контрпримеры. Отличать реальный пользовательский замер от признака в HTML. |
| `factor:H06:recommendation_ui_pdf_reanalysis` | Trust Signals | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Отличать реальный пользовательский замер от признака в HTML. |
| `factor:H07:source_contract` | Pricing Clarity | Разработка и проверка | Источник, дата, полнота и область данных. Отличать реальный пользовательский замер от признака в HTML. |
| `factor:H07:algorithm_and_counterexamples` | Pricing Clarity | Разработка и проверка | Независимый расчёт и контрпримеры. Отличать реальный пользовательский замер от признака в HTML. |
| `factor:H07:recommendation_ui_pdf_reanalysis` | Pricing Clarity | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Отличать реальный пользовательский замер от признака в HTML. |
| `factor:H09:source_contract` | Checkout UX | Разработка и проверка | Источник, дата, полнота и область данных. Отличать реальный пользовательский замер от признака в HTML. |
| `factor:H09:algorithm_and_counterexamples` | Checkout UX | Разработка и проверка | Независимый расчёт и контрпримеры. Отличать реальный пользовательский замер от признака в HTML. |
| `factor:H09:recommendation_ui_pdf_reanalysis` | Checkout UX | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Отличать реальный пользовательский замер от признака в HTML. |
| `factor:H12:source_contract` | Error Handling | Разработка и проверка | Источник, дата, полнота и область данных. Отличать реальный пользовательский замер от признака в HTML. |
| `factor:H12:algorithm_and_counterexamples` | Error Handling | Разработка и проверка | Независимый расчёт и контрпримеры. Отличать реальный пользовательский замер от признака в HTML. |
| `factor:H12:recommendation_ui_pdf_reanalysis` | Error Handling | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Отличать реальный пользовательский замер от признака в HTML. |
| `factor:H14:source_contract` | Social Proof | Разработка и проверка | Источник, дата, полнота и область данных. Отличать реальный пользовательский замер от признака в HTML. |
| `factor:H14:algorithm_and_counterexamples` | Social Proof | Разработка и проверка | Независимый расчёт и контрпримеры. Отличать реальный пользовательский замер от признака в HTML. |
| `factor:H14:recommendation_ui_pdf_reanalysis` | Social Proof | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Отличать реальный пользовательский замер от признака в HTML. |
| `factor:H15:source_contract` | Objection Handling | Разработка и проверка | Источник, дата, полнота и область данных. Отличать реальный пользовательский замер от признака в HTML. |
| `factor:H15:algorithm_and_counterexamples` | Objection Handling | Разработка и проверка | Независимый расчёт и контрпримеры. Отличать реальный пользовательский замер от признака в HTML. |
| `factor:H15:recommendation_ui_pdf_reanalysis` | Objection Handling | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Отличать реальный пользовательский замер от признака в HTML. |
| `factor:I08:source_contract` | Pop-ups | Разработка и проверка | Источник, дата, полнота и область данных. Отличать реальный пользовательский замер от признака в HTML. |
| `factor:I08:algorithm_and_counterexamples` | Pop-ups | Разработка и проверка | Независимый расчёт и контрпримеры. Отличать реальный пользовательский замер от признака в HTML. |
| `factor:I08:recommendation_ui_pdf_reanalysis` | Pop-ups | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Отличать реальный пользовательский замер от признака в HTML. |
| `factor:I09:source_contract` | Layout stability | Разработка и проверка | Источник, дата, полнота и область данных. Отличать реальный пользовательский замер от признака в HTML. |
| `factor:I09:algorithm_and_counterexamples` | Layout stability | Разработка и проверка | Независимый расчёт и контрпримеры. Отличать реальный пользовательский замер от признака в HTML. |
| `factor:I09:recommendation_ui_pdf_reanalysis` | Layout stability | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Отличать реальный пользовательский замер от признака в HTML. |
| `factor:I10:source_contract` | Error messages | Разработка и проверка | Источник, дата, полнота и область данных. Отличать реальный пользовательский замер от признака в HTML. |
| `factor:I10:algorithm_and_counterexamples` | Error messages | Разработка и проверка | Независимый расчёт и контрпримеры. Отличать реальный пользовательский замер от признака в HTML. |
| `factor:I10:recommendation_ui_pdf_reanalysis` | Error messages | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Отличать реальный пользовательский замер от признака в HTML. |
| `factor:I11:source_contract` | User engagement | Разработка и проверка | Источник, дата, полнота и область данных. Отличать реальный пользовательский замер от признака в HTML. |
| `factor:I11:algorithm_and_counterexamples` | User engagement | Разработка и проверка | Независимый расчёт и контрпримеры. Отличать реальный пользовательский замер от признака в HTML. |
| `factor:I11:recommendation_ui_pdf_reanalysis` | User engagement | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Отличать реальный пользовательский замер от признака в HTML. |
| `factor:I12:source_contract` | Scroll depth | Разработка и проверка | Источник, дата, полнота и область данных. Отличать реальный пользовательский замер от признака в HTML. |
| `factor:I12:algorithm_and_counterexamples` | Scroll depth | Разработка и проверка | Независимый расчёт и контрпримеры. Отличать реальный пользовательский замер от признака в HTML. |
| `factor:I12:recommendation_ui_pdf_reanalysis` | Scroll depth | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Отличать реальный пользовательский замер от признака в HTML. |
| `factor:I13:source_contract` | CTA interactions | Разработка и проверка | Источник, дата, полнота и область данных. Отличать реальный пользовательский замер от признака в HTML. |
| `factor:I13:algorithm_and_counterexamples` | CTA interactions | Разработка и проверка | Независимый расчёт и контрпримеры. Отличать реальный пользовательский замер от признака в HTML. |
| `factor:I13:recommendation_ui_pdf_reanalysis` | CTA interactions | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Отличать реальный пользовательский замер от признака в HTML. |
| `factor:I14:source_contract` | Repeat visits | Разработка и проверка | Источник, дата, полнота и область данных. Отличать реальный пользовательский замер от признака в HTML. |
| `factor:I14:algorithm_and_counterexamples` | Repeat visits | Разработка и проверка | Независимый расчёт и контрпримеры. Отличать реальный пользовательский замер от признака в HTML. |
| `factor:I14:recommendation_ui_pdf_reanalysis` | Repeat visits | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Отличать реальный пользовательский замер от признака в HTML. |
| `factor:I15:source_contract` | Navigation paths | Разработка и проверка | Источник, дата, полнота и область данных. Отличать реальный пользовательский замер от признака в HTML. |
| `factor:I15:algorithm_and_counterexamples` | Navigation paths | Разработка и проверка | Независимый расчёт и контрпримеры. Отличать реальный пользовательский замер от признака в HTML. |
| `factor:I15:recommendation_ui_pdf_reanalysis` | Navigation paths | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Отличать реальный пользовательский замер от признака в HTML. |
| `factor:I16:source_contract` | Mobile usability | Разработка и проверка | Источник, дата, полнота и область данных. Отличать реальный пользовательский замер от признака в HTML. |
| `factor:I16:algorithm_and_counterexamples` | Mobile usability | Разработка и проверка | Независимый расчёт и контрпримеры. Отличать реальный пользовательский замер от признака в HTML. |
| `factor:I16:recommendation_ui_pdf_reanalysis` | Mobile usability | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Отличать реальный пользовательский замер от признака в HTML. |
| `factor:I17:source_contract` | User friction | Разработка и проверка | Источник, дата, полнота и область данных. Отличать реальный пользовательский замер от признака в HTML. |
| `factor:I17:algorithm_and_counterexamples` | User friction | Разработка и проверка | Независимый расчёт и контрпримеры. Отличать реальный пользовательский замер от признака в HTML. |
| `factor:I17:recommendation_ui_pdf_reanalysis` | User friction | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Отличать реальный пользовательский замер от признака в HTML. |
| `factor:I18:source_contract` | Interface clarity | Разработка и проверка | Источник, дата, полнота и область данных. Отличать реальный пользовательский замер от признака в HTML. |
| `factor:I18:algorithm_and_counterexamples` | Interface clarity | Разработка и проверка | Независимый расчёт и контрпримеры. Отличать реальный пользовательский замер от признака в HTML. |
| `factor:I18:recommendation_ui_pdf_reanalysis` | Interface clarity | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Отличать реальный пользовательский замер от признака в HTML. |
| `factor:P18:source_contract` | Mobile UX Improvements | Разработка и проверка | Источник, дата, полнота и область данных. Отличать реальный пользовательский замер от признака в HTML. |
| `factor:P18:algorithm_and_counterexamples` | Mobile UX Improvements | Разработка и проверка | Независимый расчёт и контрпримеры. Отличать реальный пользовательский замер от признака в HTML. |
| `factor:P18:recommendation_ui_pdf_reanalysis` | Mobile UX Improvements | Разработка и проверка | Рекомендация, сохранение, экспорт и повторный анализ. Отличать реальный пользовательский замер от признака в HTML. |

## P0 · 2 · Данные магазина

| ID | Объект | Тип работы | Что проверить |
|---|---|---|---|
| `factor:M11:source_contract` | Merchant Center data | BLOCKED_EXTERNAL | Источник, дата, полнота и область данных. Нужна реальная выгрузка Merchant Center и независимая сверка варианта, цены и валюты. |
| `factor:M18:source_contract` | Stock information | BLOCKED_EXTERNAL | Источник, дата, полнота и область данных. Нужен датированный срез склада с подтверждённым артикулом и наличием. |
| `factor:M22:source_contract` | Purchase funnel | BLOCKED_EXTERNAL | Источник, дата, полнота и область данных. Нужны реальные обезличенные события и контрольные итоги одной группы за период. |

## P0 · 6 · №24,25 — данные

| ID | Объект | Тип работы | Что проверить |
|---|---|---|---|
| `data:account` | Все применимые account/project data категории имеют завершённый lifecycle. | Разработка | Сопоставить локальные результаты с полным условием и проверить отказ. |
| `data:cleanup` | Полный retention apply/holds/audit/restore/scheduled cleanup проверен. | Разработка | Проверить охват инвентаризации, ручное подтверждение и восстановление. Автоудаление отключено. |
| `data:retention-approval` | Утверждены сроки/исключения/финансовые и audit категории. | Решение владельца | Срок пересмотра 180 дней задан. Уточнить исключения для финансов и аудита. |

## P0 · 7 · №27,42 — backup/restore

| ID | Объект | Тип работы | Что проверить |
|---|---|---|---|
| `backup:recovery` | PITR/failover и production-like restore приняты локально в согласованном профиле. | Тест восстановления | Сопоставить локальные результаты с полным условием и проверить отказ. |
| `backup:offsite` | Offsite/key escrow действительно доступны и восстановление принято. | BLOCKED_EXTERNAL | Нужна проверка на разрешённой внешней системе. |

## P0 · 8 · №41 — production подготовка

| ID | Объект | Тип работы | Что проверить |
|---|---|---|---|
| `production:local` | Threat model/security review/runbooks/policy drafts/Go-No-Go завершены локально. | Локальный аудит | Сопоставить локальные результаты с полным условием и проверить отказ. |
| `production:infrastructure` | Домен/HTTPS/почта/секреты/централизованные внешние alerts настроены. | BLOCKED_EXTERNAL | Нужна проверка на разрешённой внешней системе. |

## P1 · 9 · №35 — реальные выгрузки

| ID | Объект | Тип работы | Что проверить |
|---|---|---|---|
| `imports:real-examples` | Реальные обезличенные CSV/JSON проверены с согласованным происхождением. | BLOCKED_EXTERNAL | Данные двух сайтов проверены после преобразования. Сверить исходные заголовки, кодировки и экспорт GA4. |

## P1 · 10 · №14,23 — импорты

| ID | Объект | Тип работы | Что проверить |
|---|---|---|---|
| `imports:factor-chain` | Полный применимый факторный анализ больших импортов и рекомендации проверены. | Разработка | Проверены восемь метрик и типы рекомендаций GSC/GA4. Проверить другие форматы, частичные данные и полезность рекомендаций. |
| `imports:schemas` | Утверждённые дополнительные dimensions/metrics/currencies/timezones/corrections обработаны. | Разработка | Сопоставить локальные результаты с полным условием и проверить отказ. |

## P1 · 11 · №38 — GSC/GA4

| ID | Объект | Тип работы | Что проверить |
|---|---|---|---|
| `integration:google` | Подтверждены согласие Google, права, квоты и отзыв доступа. | BLOCKED_EXTERNAL | Работа одного проекта подтверждена владельцем. Квота и отказ проверены с имитацией ответов, реальные разрешения не отзывались. |

## P1 · 15 · №11,12 — клиентский сценарий

| ID | Объект | Тип работы | Что проверить |
|---|---|---|---|
| `ui:pages` | Все согласованные страницы V8.13 клиента/админки/блога реализованы. | Разработка | Сопоставить локальные результаты с полным условием и проверить отказ. |
| `ui:states` | Loading/error/empty/offline, mobile, EN/RU/UA проверены. | Разработка | , черновик и повторный вход. Подтвердить историю переходов и возврат из фона в Safari. |

## P1 · 16 · №3,5,30 — локализация/доступность

| ID | Объект | Тип работы | Что проверить |
|---|---|---|---|
| `ui:accessibility` | Формы/таблицы/графики/errors поддерживают клавиатуру/focus/контраст. | Разработка | Проверены переходы к экспорту и фокус при устаревшей форме. Проверить объявление диктором и клавиатурную навигацию по таблицам. |
| `ui:manual` | Firefox/Safari и screen-reader сценарии приняты. | MANUAL_REQUIRED | Провести ручную проверку и записать версии программ. |

## P1 · 17 · №31 — PDF

| ID | Объект | Тип работы | Что проверить |
|---|---|---|---|
| `pdf:ua` | Reading order/tagged PDF/PDF-UA подтверждены применимыми машинными и ручными проверками. | MANUAL_REQUIRED | 161 файл без декларации. Требуются проверка диктором и валидация выпуска. |
| `pdf:visual` | Все 35 сервисов/локали/таблицы/переносы/Unicode визуально приняты. | MANUAL_REQUIRED | 402 страницы отрисованы при двух разрешениях. Требуется ручной просмотр. |

## P1 · 18 · №17 — операторы

| ID | Объект | Тип работы | Что проверить |
|---|---|---|---|
| `operators:archives` | Поиск/фильтры/pagination/indexes больших архивов прошли нагрузку. | Разработка | Восемь архивов по 100 000 тестовых строк. В ArchivePage.php используется OFFSET. Вставка между запросами может сдвинуть страницу. Вставить запись после чтения первой страницы и сверить ID второй. При дублях использовать курсор по ключам сортировки и ID. |
| `operators:finance` | Права/audit/финансовые отчёты/сверка приняты на тестовых данных. | Разработка | Сопоставить локальные результаты с полным условием и проверить отказ. |
| `operators:refund-policy` | Категории возврата и полномочия операторов утверждены. | Решение владельца | Получить и зафиксировать решение владельца. |

## P2 · 20 · №39 — цены/условия

| ID | Объект | Тип работы | Что проверить |
|---|---|---|---|
| `payments:commercial` | Себестоимость, цены и условия утверждены. | Решение владельца | Получить и зафиксировать решение владельца. |

## P2 · 23 · №40 — PayPal Sandbox

| ID | Объект | Тип работы | Что проверить |
|---|---|---|---|
| `payments:sandbox` | PayPal Sandbox payment/webhook/refund/reconciliation приняты. | BLOCKED_EXTERNAL | Нужна проверка на разрешённой внешней системе. |

## P3 · 25 · №16 — сравнение

| ID | Объект | Тип работы | Что проверить |
|---|---|---|---|
| `history:presentation` | Причины и разрезы правильно выводятся UI/PDF EN/RU/UA. | Разработка | Проверены статусы и причины в 234 случаях. Ещё нужны все разрезы, валюты, методики, часовые пояса и ручная проверка. |

## P4 · 34 · №45 — пилот/Go-No-Go

| ID | Объект | Тип работы | Что проверить |
|---|---|---|---|
| `pilot:real` | Реальные клиенты/затраты/support/feedback и финальное Go-No-Go приняты. | BLOCKED_EXTERNAL | Нужна проверка на разрешённой внешней системе. |
