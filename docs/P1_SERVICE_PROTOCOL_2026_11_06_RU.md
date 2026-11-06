# P1: общий протокол поддержанных входных режимов

6 ноября 2026. Реестр: `config/service_input_modes_20261106.json`. Проверяемое покрытие: [35 сервисов и их режимы](../verification/p1-input-mode-inventory-2026-11-06/protocol.md), [59 режимов с независимыми ожиданиями](../verification/p1-input-mode-inventory-2026-11-06/modes-59.csv). Функциональный receipt: `verification/p1-services-2026-11-06/receipt.json`.

## Область завершения

P1 выполнен как общий протокол top-level input/transport/authorized-context dispatch текущего локального workbench: все 35 основных сервисов, 48 основных режимов, четыре feature-aliases с 11 вариантами (39 executor identities всего), плюс отсутствие данных для всех 35. Каждому режиму сопоставлены допустимый источник, обязательные business fields, отдельно разрешённый server context/API-resolved fields, независимый положительный пример и контрпример. Registry features не считаются четырьмя дополнительными сервисами.

Это не исчерпывающий перебор всех комбинаций числовых/quality-предикатов алгоритмов. Полная семантика сервисов, branch-specific числовые границы и общие лимиты/ACL/races, полная UI/PDF/доступность остаются отдельными критериями. P1 не повышает полные service gates в PASS. Старые fixtures используются только с сохранением независимо написанных expected paths; вывод реализации не превращался в oracle.

Native Google envelopes и server CSV wrappers проверены как предоставленные данные, не API-интеграция. Batch/retained-dataset API и CLI отмечены отдельными workflow, не дополнительными Executor modes. Миллионный импорт не повторялся: его расчётные модули и браузерный uploader не менялись.

## Общий входной контракт

`ServiceInputProtocol` применяется и в Executor, и на входе Store до нормализации и поиска idempotent результата. Общие проверки типа/UTF-8/секретных полей/nonfinite/depth/encoded JSON size выполняются до выбора P0-ветви. Raw native/CSV envelope не может содержать поля другого режима: неизвестные top-level envelope поля отклоняются, а не молча исчезают при нормализации. После преобразования снова проверяется нормализованный размер, если данные изменились.

Лимит 1 MiB относится к JSON-представлению PHP, включая escaping; это не обещание принять любой UTF-8 файл такого же размера. Большие импорты используют отдельные ранее описанные API. Empty input в PHP представлен []; история может прочитать разрешённый server slice, остальные сервисы возвращают NEEDS_DATA/NEEDS_CONNECTION. Это не фиктивные нулевые измерения.

HTML допустим только для 14 явно перечисленных сервисов. Раньше неподдержанный HTML также отклонялся, но после разбора документа; теперь отказ происходит раньше. Смешивание mobile HTML с геометрией, intent HTML с model facts, monitoring schedule с readings, lab score с field samples явно отклоняется. Сохранены специфичные P0-коды смешивания keyword/technical режимов. Legacy canonical validators не превращены в универсальную строгую allowlist всех полей: неизвестные поля вне описанных режимных конфликтов по-прежнему требуют отдельного source/algorithm контракта.

## Исправление mobile

Положительный HTML-режим mobile раньше доходил до DatasetFactorEvidence и пытался прочитать observed_at/viewport geometry, которых нет в HTML input. Воспроизведение сохранено в первоначальных protocol reports. Теперь HTML не передаётся в imported-dataset factor processor, а режим supplied geometry продолжает рассчитываться отдельно. Новый mobile analyzer version — `mobile-20261106-input-modes`; методики прочих сервисов не менялись. Новых миграций нет, старые отчёты не переписаны.

Два исходных ожидания контрпримеров cannibalization были уточнены: пустые supplied rows дают нулевой счётчик supplied overlaps в PARTIAL результате, а не доказательство отсутствия проблем на сайте. Пересчёт реализации не подгонялся под эти ожидания. Первоначальный INVALID_TEXT для mobile был причиной отказа положительного режима, а не кодом его empty counterexample; после исправления пустой HTML по-прежнему INVALID_HTML.

## Доказательства и оставшийся объём

- 972 проверки P1: 59 режимов с positive/counter/repeat и общий негативный протокол для 35 сервисов.
- 1598 существующих сквозных проверок 35 сервисов: независимые ожидания, counterexample, empty, invalid project, секреты/UTF-8/nonfinite/depth/size, HTML/CSV локали и неизменность exports.
- 43 MySQL-проверки восьми native/CSV/mobile режимов, replay/owner isolation и атомарного отказа сырых конфликтующих envelopes; дополнительно 86 P0 persistence/ACL проверок.
- P0 unit, native import, graph/inventory и workbench compatibility прошли. Временные сбои и исправленные ожидания сохранены в отдельных отчётах; прежние sealed receipts не переписывались.

Из-за общего входного контракта проверены все 35 сервисов целевым matrix runner. Полная регрессия проекта, браузеры, PDF и 1M не запускались повторно; текущие изменения не затрагивают шаблоны/JS. Реальный Store проверен на собственных disposable fixtures с cleanup. Новые образы/контейнеры, внешние API, платежи и production не использовались.

P1 отмечен COMPLETE_BOUNDED_STAGE в указанном input-mode scope. Следующий пакет — P2: действительные лимиты, сохранение/ACL/revocation, повтор/отмена/гонки для применимых ветвей. Числовые/quality/source-semantic oracle-пробелы не скрываются этой отметкой. Полная приёмка остаётся 0/35 сервисов и 0/349 факторов; 143 bounded /206 unproven факторов.
