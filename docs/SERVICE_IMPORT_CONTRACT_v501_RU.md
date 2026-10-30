# Контракт импорта Service Workbench v501

Все входные файлы — пользовательские данные. При загрузке через интерфейс формируется `input_provenance.origin=USER_IMPORTED`; сохранение метрики не подтверждает её независимую подлинность. Fixture/example всегда должен быть `DEMO` и не должен визуально выглядеть как реальная аналитика.

Общие ограничения: файл до 1 MiB; CSV до 1000 строк данных; заголовки непустые и уникальные; каждая строка имеет то же количество полей, что заголовок. CSV распознаётся по расширению `.csv`, UTF-8 BOM снимается. Поля с числами принимают неотрицательное десятичное число; `nofollow` принимает true/false, 1/0, yes/no. GA4-файл должен содержать единую валюту. Сервисные даты и timestamp нормализует/проверяет серверный обработчик; импорт не меняет серверный контракт источника.

| Workbench service | Обязательные CSV columns / JSON envelope | Выходной envelope |
|---|---|---|
| `gsc`, `gsc_queries` | `date,query,url,clicks,impressions`; `position,device,country` optional; JSON `{start,end,rows}` | `{start,end,rows}`; период выводится из минимальной и максимальной даты строк |
| `ga4` | `date,url,channel,sessions,converted_sessions,conversions,revenue_cents,currency`; валюта одна и ISO-подобная `AAA` | `{start,end,currency,rows}`; период выводится из дат строк |
| `rank_tracking` | `url,position`; JSON `{observed_at,keyword,location,rows}` | `{rows}`; `observed_at`, `keyword`, `location` задаются профильными полями |
| `backlinks` | `source_url,target_url`; `anchor,nofollow` optional; JSON `{observed_at,target_url,rows}` | `{rows}`; `observed_at` задаётся профильным полем |
| `ctr_opportunities`, `ranking_opportunities` | `query,clicks,impressions,position` | `{gsc_metrics: rows}` |
| `pagespeed` | ровно одна строка: `observed_at,kind`; `lcp_ms,inp_ms,cls,lighthouse_performance` optional; массивы LCP/INP/CLS задаются JSON-текстом в ячейке | `{observed_at,kind,lcp_ms?,inp_ms?,cls?,lighthouse_performance?}`; kind `field_samples` или `lab` |
| `ai_mentions` | до 100 строк: `provider,model,observed_at,prompt,answer`; `citations` optional, JSON-массив строк | `{responses}`; поле `entity` задаётся профильным полем |
| `competitor_analysis`, `content_gaps` | `url,keyword`; каждый URL содержит набор переданных ключевых слов | `{pages:[{url,keywords}]}`; период задаётся профильными полями, в набор нужно включить собственную страницу и конкурентов |
| `decline_detection`, `growth_opportunities` | `date,value`; дата — календарная, значение неотрицательное | `{history:[{date,value}]}`; повтор даты отклоняется; ключевые слова growth задаются отдельно |
| `action_plan` | `code,severity`; severity: `critical,high,medium,low` | `{findings:[{code,severity}]}` |

Браузерная нормализация до отправки отклоняет отсутствующие обязательные заголовки и пустые обязательные значения; GSC/GA4 периоды формируются из дат строк. v503 расширяет локальные CSV-конвертеры конкурентных keyword sets, content gaps, временных рядов и action-plan findings. Это только переданные пользователем данные; алгоритм не делает crawl, SERP lookup или семантическую оценку. Целостность URL и согласованность содержимого с первичным источником не подтверждаются этим шагом. Неизвестные заголовки, неверные даты/время, числовые типы, повторы и лишние единицы отклоняются. Полная сверка каждого runtime branch и error state ожидает тестовую фазу; изменения кода v502–v503 не запускались.

