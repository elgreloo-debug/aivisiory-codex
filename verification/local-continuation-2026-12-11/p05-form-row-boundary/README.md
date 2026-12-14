# Границы ряда P05 в браузере

На базе `083da461` Chromium воспроизвёл пропущенную проверку нижней границы. Предварительная проверка при отправке формы и загрузке файла теперь читает обе границы из схемы. Пройдено 132/132 проверки, включая 48 проверок границ в двух ветвях и четырёх языковых вариантах. Сценарий различает отсутствие поля и явно переданный пустой массив. [До исправления](before.log), [после исправления](browser.json).

Команды — `node --check public/assets/js/service-workbench.js`, `python3 tests/browser_decline_form_contract_20261117.py --out verification/local-continuation-2026-12-11/p05-form-row-boundary` после экспорта `FormSchemas::all()['decline_detection']` в `schema.json`.

## Сверка 25 правил

Последняя колонка связывает классы с прогонами на предыдущем SHA `fbd886d1`. Отмеченные примеры не исчерпывают каждый класс. Проверка уровня PHP означает тест правила, а не сквозное прохождение. Изменение в этом пакете затрагивает только предварительную проверку размера ряда.

| Классы | Форма | HTTP, MySQL и очередь |
|---|---|---|
| root-shape, utf8, value-types, finite-values, secret-fields, depth, bytes | Форма и импорт разбирают JSON; исчерпывающего браузерного прогона нет | Проверки общих ограничений через PHP Gateway и Executor. Полное сопоставление с серверными путями ещё открыто. [Лог](../p05-rule-coverage/guard-inventory.log) |
| origin, root-keys, history-shape-size, point-keys | Границы 2/365 проверены в Chromium. Полная матрица происхождения и структуры в форме открыта | Два происхождения, неизвестный ключ, отсутствующие поля, 365/366. Очередь проверена для выбранных структур, не для всех пограничных объёмов. [Структура](../p05-rule-coverage/shape-controls.json), [объём](../p05-rule-coverage/boundaries.json) |
| date-syntax-calendar, date-order, generic-number-domain, threshold | Форма описывает требования и порог. Предельные значения проходят серверную проверку | Неверный календарь, обратный порядок, дробные и предельные числа, ноль и точный порог. [Структура](../p05-rule-coverage/shape-controls.json), [числа](../p05-rule-coverage/numeric.json) |
| content-object, content-field-types, url-syntax-identity, content-enums, timezone-calendar, content-count, daily-continuity | Поля и подсказки проверены в Chromium. Полный набор отклонённых вводов через браузер открыт | Выбранные ошибки URL, календаря, допустимых значений контекста, дробных счётчиков и пропусков. [Границы](../p05-rule-coverage/extended.json) |
| quality-context, declaration-consistency, scope-metadata | Поля декларации доступны. Матрица расхождений метаданных в браузере открыта | Проверены выбранные сочетания качества и подавление рекомендаций. Полная проверка метаданных по всем путям открыта. [Качество](../p05-rule-coverage/quality.json), [границы](../p05-rule-coverage/extended.json) |
