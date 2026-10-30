# Предзапускные контракты v501

## Evidence / recommendation

Рекомендуемая запись должна сохранять ID, project, URL, service, factor/category, issue, evidence с provenance, priority, severity, оценочный бизнес-эффект, effort, confidence, dependencies, cost basis, state/timestamps, version и verification method. В репозитории `DiagnosticReport::FIELDS` уже содержит значительную часть полей; расчёт эффекта — прогнозная оценка, не гарантированный uplift. Записи без измеримого источника должны использовать NOT_MEASURED. Пункт об унификации всех runtime recommendation producers ещё не закрыт.

## History / recheck

Повторная проверка создаёт новый отчёт и сохраняет baseline-ссылку. Сравнивать можно только сопоставимые fields при совпадающих source/method/period/version; отсутствие поля нельзя интерпретировать как исправление. Fix verification ограничен поддерживаемыми полями и выбранной страницей. Доступ каждого отчёта должен проверять tenant/project membership; E2E и race/IDOR подтверждения остаются тестовыми блокерами.

## Table API

Авторитетная static allowlist и error shape описаны в `config/table_api_acl_v501.json`; implementation находится в `src/Pagination/SqlPager.php` и `public/api/tables.php`. Набор `projects` — единственный разрешённый набор. Остальные таблицы запрещены до отдельного data/ACL/output contract.

## Costs

`config/cost_assumptions_v501.json` содержит пустые unknown assumptions, а demo prices являются только демонстрационными данными из `config/demo_prices_v61.json`. Ни реальная себестоимость, ни тарифы не подтверждены этой версией. Paid dispatch/debit запрещены.

