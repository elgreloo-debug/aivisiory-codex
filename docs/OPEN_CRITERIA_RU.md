# План работ · 88 открытых критериев

См. [все 45 задач по порядку](LAUNCH_PRIORITY_PLAN_RU.md) и [статус каждой функции](LAUNCH_REPORT_RU.md). Здесь собраны только незакрытые критерии. У нескольких критериев может быть одно исправление. Например, [проверка PDF](PDF_RELEASE_RU.md) общая для 35 сервисов. Внешние и ручные проверки не задерживают локальную разработку.

Внутри P0 сначала проверить жизненный цикл данных, доступ и восстановление. Для M11, M18 и M22 нужны разрешённые обезличенные выгрузки.

| Приоритет | Очередь | Направление | Критериев |
|---|---|---|---:|
| P0 | 1 | №32 — сервисы | 70 |
| P0 | 2 | №33 — факторы | 3 |
| P0 | 7 | №27,42 — backup/restore | 1 |
| P0 | 8 | №41 — production подготовка | 1 |
| P1 | 9 | №35 — реальные выгрузки | 1 |
| P1 | 11 | №38 — GSC/GA4 | 1 |
| P1 | 15 | №11,12 — клиентский сценарий | 2 |
| P1 | 16 | №3,5,30 — локализация/доступность | 2 |
| P1 | 17 | №31 — PDF | 2 |
| P1 | 18 | №17 — операторы | 1 |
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

## P0 · 2 · Данные магазина

| ID | Объект | Тип работы | Что проверить |
|---|---|---|---|
| `factor:M11:source_contract` | Merchant Center data | BLOCKED_EXTERNAL | Источник, дата, полнота и область данных. Нужна реальная выгрузка Merchant Center и независимая сверка варианта, цены и валюты. |
| `factor:M18:source_contract` | Stock information | BLOCKED_EXTERNAL | Источник, дата, полнота и область данных. Нужен датированный срез склада с подтверждённым артикулом и наличием. |
| `factor:M22:source_contract` | Purchase funnel | BLOCKED_EXTERNAL | Источник, дата, полнота и область данных. Нужны реальные обезличенные события и контрольные итоги одной группы за период. |

## P0 · 7 · №27,42 — backup/restore

| ID | Объект | Тип работы | Что проверить |
|---|---|---|---|
| `backup:offsite` | Offsite/key escrow действительно доступны и восстановление принято. | BLOCKED_EXTERNAL | Нужна проверка на разрешённой внешней системе. |

## P0 · 8 · №41 — production подготовка

| ID | Объект | Тип работы | Что проверить |
|---|---|---|---|
| `production:infrastructure` | Домен/HTTPS/почта/секреты/централизованные внешние alerts настроены. | BLOCKED_EXTERNAL | Нужна проверка на разрешённой внешней системе. |

## P1 · 9 · №35 — реальные выгрузки

| ID | Объект | Тип работы | Что проверить |
|---|---|---|---|
| `imports:real-examples` | Реальные обезличенные CSV/JSON проверены с согласованным происхождением. | BLOCKED_EXTERNAL | Данные двух сайтов проверены после преобразования. Сверить исходные заголовки, кодировки и экспорт GA4. |

## P1 · 11 · №38 — GSC/GA4

| ID | Объект | Тип работы | Что проверить |
|---|---|---|---|
| `integration:google` | Подтверждены согласие Google, права, квоты и отзыв доступа. | BLOCKED_EXTERNAL | Проверка источников. Работа одного проекта подтверждена владельцем. На тестовых ответах проверены выбор домена, ограничения данных, выгрузки, ошибки квоты и отказ. На HTTPS проверить реальные права, квоты, отзыв и повторное подключение. |

## P1 · 15 · №11,12 — клиентский сценарий

| ID | Объект | Тип работы | Что проверить |
|---|---|---|---|
| `ui:pages` | Все согласованные страницы V8.13 клиента/админки/блога реализованы. | Разработка | Проверены 29 клиентских адресов в Chromium, Firefox и WebKit на трёх языках в двух режимах импорта, включая гостевые отказы. В трёх движках и трёх языковых версиях проверены смена проекта и отмена, 49 ссылок каждого из двух проектов, отказ другому пользователю и отзыв доступа. Для смешанного критерия V8.13 остаются другие разделы. |
| `ui:states` | Loading/error/empty/offline, mobile, EN/RU/UA проверены. | Разработка | Проверены две вкладки, черновик и повторный вход. В истории заданий и сетевых отчётах проверены повторы, пустая выдача и отказ в доступе. Проверены моделируемые события возврата и отказ 401/403. В аудите проекта проверены смена файла, сброс и тайм-аут в Chromium, Firefox и WebKit на трёх языках. В 49 формах проверены предупреждения при изменении фильтров, возврат фокуса и отмена на трёх языках в трёх движках. Подсказки аудита проверены с клавиатуры при ширине 375 пикселей и при смене данных в трёх движках. Проверен переход №44 → №46 с выбором TOP 100. Для всех 49 сервисов №44–92 проверили по 420 представлений в Chromium, Firefox и WebKit. Отдельно сверили пропуски, выбор города, смену устройства в поиске и соответствие CSV. При потере сети проверены 18 отправок фильтров и 9 попыток смены проекта с возвратом к черновику. Для 35 основных сервисов проверены 630 открытий сохранённых отчётов с синтетическим и пустым вводом, включая заголовки и статусы на трёх языках. Подтвердить переключение приложений на iPhone. |

## P1 · 16 · №3,5,30 — локализация/доступность

| ID | Объект | Тип работы | Что проверить |
|---|---|---|---|
| `ui:accessibility` | Формы/таблицы/графики/errors поддерживают клавиатуру/focus/контраст. | Разработка | Проверены переходы к экспорту, фокус, меню 49 сервисов и 159 состояний HTML в axe-core. Исправлены контраст и пустые кнопки. Для аудита проекта проверены 72 представления в Chromium, Firefox и WebKit на трёх языках, включая открытие 13 месяцев DA, импорт, ошибку и возврат фокуса после сброса. Проверена клавиатура в таблицах Google в Chromium и WebKit. Проверены 49 таблиц сервисов на трёх языках в Chromium, Firefox и WebKit. В Firefox исправлена различимость ссылки возврата на странице удаления аккаунта. В WebKit поле файла теперь помещается на узком экране. Остались ручные проверки VoiceOver и доступности разделов кабинета. |
| `ui:manual` | Firefox/Safari и screen-reader сценарии приняты. | MANUAL_REQUIRED | Провести ручную проверку и записать версии программ. |

## P1 · 17 · №31 — PDF

| ID | Объект | Тип работы | Что проверить |
|---|---|---|---|
| `pdf:ua` | Reading order/tagged PDF/PDF-UA подтверждены применимыми машинными и ручными проверками. | MANUAL_REQUIRED | Единая проверка · 161 файл без декларации. Требуются проверка диктором и валидация выпуска. |
| `pdf:visual` | Все 35 сервисов/локали/таблицы/переносы/Unicode визуально приняты. | MANUAL_REQUIRED | Единая проверка · 402 страницы отрисованы при двух разрешениях. Требуется ручной просмотр. |

## P1 · 18 · №17 — операторы

| ID | Объект | Тип работы | Что проверить |
|---|---|---|---|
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
| `history:presentation` | Причины и разрезы правильно выводятся UI/PDF EN/RU/UA. | Разработка | Проверены статусы и причины в 234 случаях и 12 валют в сравнении HTML и PDF. Проверены 132 группировки HTML/PDF. Проверены 240 пар HTML и PDF для пяти часовых поясов, разных методик и версий. Проверены 9 сравнений на мобильной ширине и 36 запросов PDF по старым ссылкам. Проверены потеря сети, ограничение ожидания и повтор в трёх локалях. В 16 вариантах HTML/PDF проверено отображение дат и параметров источника без JSON. Для 11 сервисов страниц и 13 наборов данных проверены 72 сравнения в Chromium, 192 представления HTML/PDF и 77 отказов из-за различий в данных источника. Для конкурирующих страниц сравниваются одинаковые наборы запросов и адресов с полным контекстом GSC. Для позиций проверено изменение лучшего места каждого URL. Для 30 типов проверен выбор версий, для 9 отдельных типов — пояснение. В четырёх языковых кодах отклонены шесть сочетаний разных групп и неверный разрез. Ручная проверка доступности остаётся открытой. |

## P4 · 34 · №45 — пилот/Go-No-Go

| ID | Объект | Тип работы | Что проверить |
|---|---|---|---|
| `pilot:real` | Реальные клиенты/затраты/support/feedback и финальное Go-No-Go приняты. | BLOCKED_EXTERNAL | Нужна проверка на разрешённой внешней системе. |
