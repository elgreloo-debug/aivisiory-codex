# Подсказка дневного режима P05

База `68d96efb`. Дневной режим наследовал подсказку произвольного ряда. В результате форма не сообщала о последовательных календарных днях, целых счётчиках и допустимом максимуме. Эти требования теперь видны рядом с вводом ряда на EN/RU/UA. Порог 20% и ограничения интерпретации сохранены в общей части подсказки.

- [Воспроизведение](before.log) на исходной форме с добавленной проверкой дневной подсказки.
- [Chromium](browser.json) — 84 проверки, включая видимость подсказки и ветку произвольных наблюдений.
- [Сравнение 35 схем](schema-diff.log) — изменилась только подсказка дневного ряда.
- [Целевые проверки PHP](targeted.log) — 1654 проверки календаря, расчёта, источника и отображения в HTML/PDF.

Команды — `php -l src/ServiceWorkbench/FormSchemas.php`, `python3 tests/browser_decline_form_contract_20261117.py --out verification/local-continuation-2026-12-11/p05-daily-form-contract` и PHP-тесты `decline_content_calendar_20261115`, `decline_content_semantics_20261115`, `decline_source_scope_20261116`, `decline_semantic_presentation_20261116` в `tests/`. Для браузерного теста в каталог вывода предварительно экспортируется `FormSchemas::all()['decline_detection']` в `schema.json`.
