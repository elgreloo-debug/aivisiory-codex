# P05 — измеренный ноль при сравнении отчётов

База `b1bfaccd`. При сравнении двух отчётов Decline из одного проекта отчёт `NEEDS_DATA` без метрик теперь даёт причину `NO_COMPARABLE_METRICS`. Раньше различия пустого отчёта могли приводить к сообщению о несовпадении идентичности. Отчёты из разных проектов по-прежнему отклоняются с прежней причиной. Пара измеренных нулей остаётся сравнимой и показывает 0 → 0.

- [До исправления](before.log) — новый сценарий обнаружил неверное объяснение.
- [Целевые PHP-проверки](checks.log) — семантика P05, причины ошибок, контекст и календарь. Проверен локализованный текст HTML и PDF на EN/RU/UA.
- [HTTP и календарь сравнения](calendar.json) — 116/116. `php tests/integration/comparison_calendar_20261122.php`.
- [MySQL, повторный анализ и PDF](store.json) — 1067/1067. `php tests/integration/decline_comparison_20261113.php`. Для проверки текста PDF учитывается перенос строки внутри ожидаемого предложения.

Целевые команды — `php -l src/ServiceWorkbench/ReportComparison.php`, тесты `decline_comparison_semantics_20261117`, `decline_content_comparison_20261115`, `report_comparison_v514`, `comparison_calendar_20261122` из `tests/`. Готовность пилота остаётся NO_GO.
