# Единая ручная матрица экранного диктора для 35 сервисов

**Статус: NOT VERIFIED.** Это единый протокол и место для результата, а не доказательство успешной проверки. В текущем рабочем окружении нет установленного экранного диктора и нет подключённой сессии с реальным диктором, поэтому ни одну строку нельзя честно отметить PASS.

## Область проверки

Одна запись матрицы применяется ко всем 35 сервисам и заменяет 35 отдельных описаний одной и той же ручной проверки. Это не сокращает охват: для каждого сервиса проверяются его экран, состояния результата и связанный отчёт на русском, украинском и английском языках. Общие элементы кабинета проверяются один раз в первой строке и затем только повторно там, где сервис меняет их состояние или подпись.

Использовать настоящий системный экранный диктор и записать название/версию диктора, ОС, браузер, дату, локаль, ревизию приложения и идентификатор сессии. Axe, дерево доступности браузера и программная имитация озвучивания не заменяют ручное чтение.

Перед проверкой одной сессией заполнить общие сведения: **ревизия приложения:** __________; **дата и часовой пояс:** __________; **проверяющий:** __________; **экранный диктор и версия:** __________; **ОС и версия:** __________; **браузер и версия:** __________; **ID сессии/ссылка на запись:** __________.

## Сценарий для каждой локали сервиса

1. Открыть сервис с клавиатуры и пройти заголовок страницы, навигационные области, основной регион и заголовки. Убедиться в понятном порядке чтения и перехода.
2. Пройти все доступные поля, селекты, переключатели и кнопки. Проверить имя, роль, состояние и инструкцию каждого элемента; имя должно сохранять смысл на выбранном языке.
3. Проверить состояния загрузки, пустых данных, ошибки, результата и повторного запуска. Динамическое изменение статуса должно быть объявлено один раз и не уводить фокус неожиданно.
4. Прослушать результат: оценку, единицы, приоритет и объяснение. Для графика должна быть доступна эквивалентная текстовая сводка; для таблиц — подпись, заголовки и состояние сортировки.
5. Перейти к рекомендации/следующему действию и открыть связанный отчёт. Проверить подписи ссылок, структуру заголовков, порядок содержимого и обозначение языка. Для PDF сверить чтение с машинным протоколом PDF/UA; машинный PASS сам по себе ручной PASS не даёт.
6. Проверить, что возврат из отчёта сохраняет ожидаемый фокус, а кнопки и ссылки не имеют неоднозначных повторяющихся имён.

В каждой ячейке локали записать `PASS`, `FAIL` или `NOT VERIFIED`, плюс короткую заметку и ссылку на общую запись сессии/видео. `PASS` разрешён только после фактического чтения экранным диктором. Любой FAIL должен включать воспроизводимый шаг и дефект.

## Матрица покрытия

`NOT VERIFIED` — начальный статус строк до реальной сессии; он не является результатом проверки.

| ID | Сервис | RU: экран + отчёт | UK: экран + отчёт | EN: экран + отчёт | Запись/заметка сессии |
|---|---|---|---|---|---|
| `page_seo` | SEO-анализ страницы | NOT VERIFIED | NOT VERIFIED | NOT VERIFIED | — |
| `technical_seo` | Технический SEO | NOT VERIFIED | NOT VERIFIED | NOT VERIFIED | — |
| `metadata` | Мета-теги и сниппеты | NOT VERIFIED | NOT VERIFIED | NOT VERIFIED | — |
| `content` | Анализ контента | NOT VERIFIED | NOT VERIFIED | NOT VERIFIED | — |
| `keyword_recommendations` | Рекомендации по ключевым словам | NOT VERIFIED | NOT VERIFIED | NOT VERIFIED | — |
| `gsc_queries` | Текущие запросы Google | NOT VERIFIED | NOT VERIFIED | NOT VERIFIED | — |
| `rank_tracking` | Проверка позиций | NOT VERIFIED | NOT VERIFIED | NOT VERIFIED | — |
| `competitor_analysis` | Анализ конкурентов | NOT VERIFIED | NOT VERIFIED | NOT VERIFIED | — |
| `content_gaps` | Контентные пробелы | NOT VERIFIED | NOT VERIFIED | NOT VERIFIED | — |
| `search_intent` | Поисковое намерение | NOT VERIFIED | NOT VERIFIED | NOT VERIFIED | — |
| `ai_page_analysis` | Анализ страницы с ИИ | NOT VERIFIED | NOT VERIFIED | NOT VERIFIED | — |
| `geo_readiness` | Видимость в ИИ (GEO) | NOT VERIFIED | NOT VERIFIED | NOT VERIFIED | — |
| `ai_mentions` | Упоминания в ИИ | NOT VERIFIED | NOT VERIFIED | NOT VERIFIED | — |
| `pagespeed` | PageSpeed / CWV | NOT VERIFIED | NOT VERIFIED | NOT VERIFIED | — |
| `mobile` | Мобильная оптимизация | NOT VERIFIED | NOT VERIFIED | NOT VERIFIED | — |
| `schema` | Schema.org | NOT VERIFIED | NOT VERIFIED | NOT VERIFIED | — |
| `images` | Изображения | NOT VERIFIED | NOT VERIFIED | NOT VERIFIED | — |
| `internal_links` | Внутренние ссылки | NOT VERIFIED | NOT VERIFIED | NOT VERIFIED | — |
| `broken_links` | Битые ссылки и редиректы | NOT VERIFIED | NOT VERIFIED | NOT VERIFIED | — |
| `indexability` | Индексируемость | NOT VERIFIED | NOT VERIFIED | NOT VERIFIED | — |
| `robots_sitemap` | Правила обхода и карта сайта | NOT VERIFIED | NOT VERIFIED | NOT VERIFIED | — |
| `backlinks` | Обратные ссылки | NOT VERIFIED | NOT VERIFIED | NOT VERIFIED | — |
| `gsc` | Google Search Console | NOT VERIFIED | NOT VERIFIED | NOT VERIFIED | — |
| `ga4` | Google Analytics 4 | NOT VERIFIED | NOT VERIFIED | NOT VERIFIED | — |
| `ctr_opportunities` | Возможности CTR | NOT VERIFIED | NOT VERIFIED | NOT VERIFIED | — |
| `ranking_opportunities` | Возможности позиций | NOT VERIFIED | NOT VERIFIED | NOT VERIFIED | — |
| `conversion_opportunities` | Трафик без результата | NOT VERIFIED | NOT VERIFIED | NOT VERIFIED | — |
| `decline_detection` | Обнаружение падений | NOT VERIFIED | NOT VERIFIED | NOT VERIFIED | — |
| `growth_opportunities` | Новые возможности роста | NOT VERIFIED | NOT VERIFIED | NOT VERIFIED | — |
| `action_plan` | План рекомендаций | NOT VERIFIED | NOT VERIFIED | NOT VERIFIED | — |
| `fix_verification` | Проверка исправлений | NOT VERIFIED | NOT VERIFIED | NOT VERIFIED | — |
| `post_fix_impact` | Результаты оптимизации | NOT VERIFIED | NOT VERIFIED | NOT VERIFIED | — |
| `history` | История анализов | NOT VERIFIED | NOT VERIFIED | NOT VERIFIED | — |
| `monitoring` | Мониторинг и уведомления | NOT VERIFIED | NOT VERIFIED | NOT VERIFIED | — |
| `reports` | Отчёты и PDF | NOT VERIFIED | NOT VERIFIED | NOT VERIFIED | — |

## Правило зачёта

Одна итоговая запись этой матрицы может быть приложена как доказательство к gate `accessibility_and_pdfua` каждого из 35 сервисов. Зачёт всех сервисов допустим только если все применимые локали и связанные отчёты в 35 строках фактически проверены и имеют PASS, а файл матрицы и материалы сессии привязаны хешами к проверяемой ревизии. Незаполненная или частичная матрица не меняет KPI и не повышает `0/35`.
