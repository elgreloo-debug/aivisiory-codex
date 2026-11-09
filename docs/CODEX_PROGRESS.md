# Краткий журнал Codex — 9 ноября 2026

## Последний проверенный этап приложения

Очередь и жизненный цикл данных, Git **5cee038** (сохранён в GitHub). Исправлены закрытие аккаунта при OPEN batch-import/active monitoring и race защищённой записи. Проверки:17 account +8 race +65 lifecycle +85 read-only retention +111 queue faults. Нагрузка300с:960 заданий,4 workers,125968320байт входов,все результаты сохранены без дубликатов/unresolved. Инвентаризация77таблиц не разрешает автоматическое удаление.

Доказательство: `verification/queue-lifecycle-2026-11-09/receipt.json`. Область и ограничения: `docs/QUEUE_LIFECYCLE_2026_11_09_RU.md`. Полная приёмка0/35 сервисов и0/349 факторов;143 bounded/206 unproven. Production NO-GO.

## Последняя приёмочная проверка

Завершён P2-пакет ga4/observations,ga4/native_envelope,ga4/csv_envelope:180 реальных MySQL assertions PASS в EN/RU/UA (uk — внутренний код UA), плюс47 целевых P1 assertions. Независимые ожидания:converted sessions2/20=.1,дробные events3.5/.5,отрицательная USD выручка-125 minor units,KWD1.234→1234 minor units. Events безconverted sessions даютunknown rate. CSV precision loss отклоняется атомарно. Проверены owner/project/tenant/revocation,replay,конфликт ключа,новый запуск иimmutable history.

Результаты: [runner.json](../verification/service-p2-ga4-2026-11-09/runner.json), [store.json](../verification/service-p2-ga4-2026-11-09/store.json), [P1](../verification/service-p2-ga4-2026-11-09/p1/protocol.json), [receipt.json](../verification/service-p2-ga4-2026-11-09/receipt.json). База Git —21b268f. Изменены только тестовый manifest иновые fixtures. Код приложения идрайвер неизменны;последний функциональный этап —5cee038.

## Переиспользование и ограничения

Предыдущие20 P2-режимов идоказательства связаны через `verification/service-p2-gsc-queries-2026-11-09/receipt.json`. Теперь P2 покрывает23 из59 зарегистрированных режимов в ограниченной области сохранения;36 остаются. Проверены неизменные контрольные суммы драйвера,helper,selection ипродуктовых зависимостей;предыдущие пакеты и10 selection checks не повторялись.

GA4 данные предоставлены тестом,не получены отGoogle. Legacy имяrevenue_cents обозначает minor units сучётом валюты;это не всегдасотые. Не доказаны OAuth,реальныеданные,все валюты/часовые пояса/разрезы иUI/PDF. Полная приёмка0/35 и0/349 не повышена.

Copilot producer flow не реализован:вместо synthetic rewrite выдаётся P2_COPILOT_REAL_BASELINE_REQUIRED до создания fixtures. Большой59-mode запуск,PDF,1M import иобщая регрессия не повторялись.

## Оставшиеся проблемы и ограничения

- Полная смысловая/source/manual приёмка35 сервисов и349 факторов остаётся открыта; fixtures не заменяют реальные источники.
- Firefox/Safari, human screen-reader/PDF-UA и production-подобная длительная нагрузка требуют соответствующих проверок.
- Изолированные инфраструктурные/финансовые fault-сценарии и утверждение retention-сроков/apply не закрыты.
- Реальные API, платежи и production не подключать без разрешения.

## Следующий приоритет

Один P2-пакет локальных opportunity-режимов после проверки регистрации иформул. Полный остаток: docs/EXECUTION_QUEUE_RU.md. Не подключать реальные источники иавтоматически следующий крупный этап не начинать.
