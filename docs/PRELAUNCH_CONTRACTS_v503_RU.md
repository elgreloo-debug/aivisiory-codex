# Предзапускные контракты v503 — статический handoff

## Рекомендации

Сохранять `recommendation_id`, project, URL, service, category/factor, problem, evidence, data source, severity/priority, impact estimate, effort, confidence, dependencies, cost basis, verification method, current status, timestamps и analysis version. UI/PDF показывают эти поля, если они есть. Пустое поле не синтезируется. Влияние на трафик, конверсии, выручку или AI-видимость не гарантируется.

## Сравнение и повторный анализ

Считать два результата сопоставимыми только при совместимых источнике, методе, версии, временном периоде и scope. Отсутствующее наблюдение должно оставаться `NOT_MEASURED`, а не считаться разрешённой проблемой. До browser/DB acceptance сохранять новый отчёт как самостоятельное наблюдение.

## Факторные состояния

`PASS`/`ISSUE` разрешены только когда точный фактор получил свои минимальные данные, источник, scope и метод. Использовать `NOT_MEASURED`, `BLOCKED`, `NEEDS_DATA`, `NEEDS_CONNECTION` и `NOT_APPLICABLE` там, где доказательств нет или фактор неприменим. Общий category candidate path не означает точного факторного соответствия.

## Estimates и финансы

`config/cost_assumptions_v503.json` определяет обязательные поля источника себестоимости, единиц, даты проверки, TTL, диапазона неопределённости, markup, версии и клиентского estimate. Unknown cost — `UNKNOWN_NOT_ZERO`. Demo prices не служат себестоимостью; dispatch и дебет выключены.

## Table API и провайдеры

`config/table_api_acl_v503.json` сохраняет только dataset `projects`; все остальные запрещены. Наличие секретов не подтверждает подключение. `config/provider_fail_closed_v503.json` описывает состояния, но не доказывает работу каждого экрана или интеграции.

## HTML data path

`config/local_html_pipeline_v503.json` формализует общий ожидаемый evidence contract и ограничения, однако пути `LocalPageAnalyzer`, `LocalPageBundle`, Service Workbench и `PageReportPipeline` ещё фактически не объединены.

## Статус

Все контракты и матрицы статические. Никаких acceptance PASS в v503 нет. Текущая сквозная сертификация: **0/35 сервисов, 0/349 факторов**.
