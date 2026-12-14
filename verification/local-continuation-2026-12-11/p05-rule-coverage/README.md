# Проверка правил ввода и расчёта P05 — 14 декабря 2026

Код `fbd886d140d8c48ebf9dd2cefa7345c6ab5ac187`. PHP 8.3 и одноразовая MySQL 8.4, применена полная схема миграций. Реестр 25 классов входов ссылался дважды на отсутствующий `tests/decline_boundaries_20261110.php`. Ссылки теперь ведут на проверенные сценарии граничного объёма и числовых порогов. Все пути из реестра существуют.

| Команда | Проверки | Результат |
|---|---:|---|
| `php tests/integration/decline_surface_predicates_20261117.php --shape-controls` | 677 | [PASS](shape-controls.json) |
| `php tests/integration/decline_surface_predicates_20261117.php --positive` | 265 | [PASS](positive.json) |
| `php tests/integration/decline_surface_predicates_20261117.php --extended` | 1453 | [PASS](extended.json) |
| `php tests/integration/decline_numeric_surfaces_20261122.php` | 480 | [PASS](numeric.json) |
| `php tests/integration/decline_numeric_surfaces_20261122.php --quality-controls` | 468 | [PASS](quality.json) |
| `php tests/integration/decline_boundaries_20261117.php` | 88 | [PASS](boundaries.json) |
| `php tests/integration/decline_input_quality_matrix_20261117.php` | 1050 | [PASS](input-quality.json) |
| PHP-тесты из реестра 25 классов, 10 уникальных файлов вне integration | 2084 | [PASS](guard-inventory.log) |

Итого 4481 интеграционная и 2084 целевые проверки. Подтверждены выбранные граничные входы, пороги с независимыми ожидаемыми значениями, локальное сохранение, повтор и обработка очередью. Для полной приёмки по-прежнему требуется связать каждое правило со всеми применимыми путями, включая форму, и согласовать полный смысл фактора. Ручная доступность, пилотный стенд и решение о допуске остаются открытыми.
