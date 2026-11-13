# Остаток локального этапа decline

Фиксированный список из **8 пунктов** после `cb3c4f5`. До этого пакета закрыто0/8; теперь **7/8**, последний запуск **+2** — compact_chronological_pdf и ui_error_states. Прежние исправления сохранены в [приёмке](DECLINE_LOCAL_ACCEPTANCE_2026_11_13_RU.md). Это счётчик оставшегося локального этапа, а не всех задач проекта, не десяти полных service gates и не35/349. [Машинный список](../config/decline_local_stage_20261113.json).

| № | Пункт | Проверяемое завершение | Текущий статус |
|---|---|---|---|
| 1 | Согласованность разрешённых origin-режимов | Default USER_SUPPLIED_DATA и USER_IMPORTED сохраняют допустимые 365 точек/364 сигнала, bounded byte/line budgets и понятные контрактные поля. Provenance остаётся разным и непроверенным. AI/provider/другие service/source не расширяются. | COMPLETE_LOCAL |
| 2 | Дополнительные quality-контрпримеры | Независимые fixtures для absent/partial/complete/sampled/conflicting declarations и обоих origins. Сигналы не превращаются в false zero, советы подавляются по оговорённой политике, independent verification не выдумывается. | COMPLETE_LOCAL |
| 3 | Конкурентные операции | Decline-specific same-key/different-key races, изоляция/revocation и восстановление потерянного ответа. Неприменимость cancel для синхронного пути документирована. | COMPLETE_LOCAL |
| 4 | Ограниченная нагрузка | Зафиксированный локальный профиль 365 точек, повторы/несколько исполнителей, время/RAM/сохранность и ошибки. Измерения не являются production SLA или runtime enforcement. | COMPLETE_LOCAL |
| 5 | История и повторный анализ | Оба origin, методики/периоды/quality, причины несопоставимости, immutable history и UI/PDF. Никакой ложной причинности или автоматического исправления. | COMPLETE_LOCAL |
| 6 | Компактность и хронология PDF | Согласованный summary/хронологический разбор с сохранением всех 364 наблюдений/рекомендаций и полного evidence. Без тихой обрезки; legacy экспорты сохранены. | COMPLETE_LOCAL |
| 7 | Состояния формы | Decline EN/RU/UA: success/empty/invalid/loading/offline/retry, понятная ошибка строгой схемы, клавиатура/mobile. Проверка реального локального HTTP. | COMPLETE_LOCAL |
| 8 | Ручная доступность/PDF-UA | Реальное прохождение screen-reader/Firefox/Safari и визуальной/reading-order/PDF-UA матрицы. Машинные/Chromium проверки не заменяют его. | NEEDS_MANUAL |

Считаются только COMPLETE_LOCAL с доказательствами. Состав и версия меняются явно, с причиной; ручной пункт не закрывается mocks/axe/Chromium. Реальный источник, production и пилот вне этого этапа. Последний результат и +N — в [журнале](CODEX_PROGRESS.md).

Пункт1 подтверждён [receipt](../verification/decline-origin-parity-2026-11-13/receipt.json):169 runtime/HTML,73 MySQL,202 зависимых,5 output-guard и5 PDF-text checks PASS. Планирование и документация не считаются отдельными выполненными задачами.

Пункт2 подтверждён [quality receipt](../verification/decline-quality-table-2026-11-13/receipt.json):12корректныхконтекстов (все9boolean-combinations+контрпримеры claims/absence),22ошибочныхввода,дваorigins,четыреlocalealiases;runtime/HTML иреальноеMySQL. Runtime не менялся.

Пункт3: [конкурентные проверки](../verification/decline-concurrency-2026-11-13/receipt.json),48групп/408проверок,8собственныхfixtures очищены. Независимые PHP-процессы иреальная disposable MySQL;восстановление потерянного результата моделируется повтором послеcommit,не сетевымразрывом.

Пункт4: [нагрузочный профиль](../verification/decline-bounded-load-2026-11-13/receipt.json),522проверки,64максимальныхотчёта/64повтора/64ошибочныхзапроса,4исполнителя. Короткаялокальнаянагрузка неравнаproduction/endurance приёмке.

Пункт5: [сравнение/reanalysis](../verification/decline-comparison-2026-11-13/receipt.json),10независимыхсценариев/обаorigin/4localealiases,1064проверкивключая80PDFtext. Толькоscalarcomparison;legacy snapshots in-memory,HTTP/browser/visualприёмка не заявляется.

Пункты6–7: [финальный локальный пакет](../verification/decline-final-local-2026-11-13/receipt.json),8PHPпрофилей/201ChromiumHTTPchecks/20byte-identicallegacyPDFpairs. Пункт8 остаётсяNEEDS_MANUAL;частичные проверки иточныеблокеры перечисленывприёмке.
