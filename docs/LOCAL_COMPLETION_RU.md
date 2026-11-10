# Единый локальный объём и критерии завершения

Актуальный снимок: [summary](../verification/local-completion-matrix-saved-metrics-2026-11-10/summary.json), [1779 критериев JSON](../verification/local-completion-matrix-saved-metrics-2026-11-10/matrix.json), [полный список CSV](../verification/local-completion-matrix-saved-metrics-2026-11-10/criteria.csv). Это декомпозиция требований, а не1779 независимых дефектов или оценка времени: сервисные/факторные и общие критерии пересекаются. Приблизительные проценты из переписки не заменяют эти статусы.

350 критериев =35 сервисов×10 полных локальных gates;1396 =349 факторов×4 группы: смысл, контракт источника, расчёт/контрпримеры, сквозная цепочка. Ещё33 пункта охватывают общие направления плана. Для каждого указаны id, область, проверяемое условие завершения, evidence иследующее действие. Полные gates остаются OPEN при наличии bounded PASS. Реестр r22 используется как исторический baseline:146 bounded/203 unproven,полные0/35 и0/349.

Статусы снимка:1765 OPEN,1 COMPLETE_LOCAL (imports:native-cli),4 NEEDS_DECISION,3 NEEDS_MANUAL,1 NEEDS_REAL_DATA,5 DEFERRED_EXTERNAL. OPEN включает задачи с частичными доказательствами; это не отсутствие реализации. Отдельные scoped milestones проверяют hashes и результат прогона. Изменение runtime требует REVIEW_REQUIRED; documentation drift выводится отдельно. Browser proofs без корневого status поддержаны только при hash-bound completed=true, непустых PASS checks иclean cleanup. Устаревшие proofs не переписываются и не повышают полную приёмку. Новая защита D18 проверена отдельно в текущем этапе; старый D18 milestone закономерно требует ревью изменённого source hash.

## Решения продукта без включения операций

[Варианты](../config/local_launch_decisions_20261110.json) имеют статус DRAFT_NOT_APPROVED. Runtime этот файл не читает; применение автоматического удаления не включалось. Default durations, цены, выбранный RPO/RTO иподписи утверждения остаются null.

Предложены варианты preview7/30 дней, import30/90, report90/365. Это варианты для рассмотрения, не юридически или коммерчески рекомендованные сроки. Финансовым/audit/legal данным срок не назначен: требуется отдельное решение. Holds блокируют удаление, срок hold не выводится из обычного retention. Архивы/ключи требуют отдельной политики; удаление live data не означает очистку всех backup.

Recovery варианты: daily backup с целями RPO24h/RTO4h либо enhanced RPO15min/RTO1h, который требует PITR/failover. Это цели для обсуждения, не измеренные гарантии. Duration/load profile/SLA и цены не назначены. Refund categories и роли перечислены как варианты, без изменения действующего ACL и без выдачи финансовых write/refund или secret-export полномочий.

## Что можно делать автономно

Продолжать OPEN критерии: контракт → независимые fixtures → реализация → адресная проверка → сквозная проверка → отдельное ревью полного gate. Частичный результат не превращается в полную приёмку. Новый неизвестный gate или заявленный полный PASS требует пересмотра baseline, а не автоматического зачёта генератором.

Ручные UI/PDF проверки не требуют реального API, но требуют подходящего браузера/assistive technology и реального прохождения сценария. Отмеченный NEEDS_MANUAL не запрещает исправлять код или готовить автоматические проверки этого направления. Реальных обезличенных файлов сейчас не добавлено: имеющиеся fixtures остаются синтетическими. Google/PayPal/production/offsite/пилот не выполняются в offline scope.

Пересборка только в новый каталог: `python3 scripts/build_local_completion_20261110.py --out verification/<новый-снимок>`. Изменять план можно в [local_completion_plan](../config/local_completion_plan_20261110.json). Генератор не запускает тесты, контейнеры, очистку данных или внешние запросы. Общий процент намеренно не вычисляется: веса работ и полнота всех gates пока не утверждены.

## Реализация этого этапа: защитный контракт D18

Проверка fromSignals теперь отвергает противоречивые counts/status, нецелые/отрицательные/слишком большие counts, несовпадение сумм, неправильные canonical dates, duplicates, смешанную точность/конфликт с неверными flags и claims actual_update_verified/freshness_measured. Такие данные становятся NOT_MEASURED; исходные неподтверждённые claims не переносятся в evidence. Валидные расчёты сохранены. Guard version видна в evidence; page_seo method отделён версией page-seo-20261110-dates-guard. [Тесты и доказательства](../verification/local-completion-baseline-2026-11-10/receipt.json).

Дополнение native CLI: cross-cutting COMPLETE_LOCAL допускается только при актуальном hash-bound proof, явном id закрытого критерия иуспешном сохранённом verification report сassertions. Runtime drift возвращает REVIEW_REQUIRED. Это не закрывает service/factor full gates. [Критерий и proof](NATIVE_CLI_2026_11_10_RU.md).

Native schemas: [dual event consistency](NATIVE_EVENT_METRICS_2026_11_10_RU.md) закрыта как ограниченный подпункт; imports:schemas остаётсяOPEN. imports:native-cli повторно подтверждён scoped GA4 regression безповторного большогоGSC прогона.

История: [контексты источника обеих сторон](COMPARISON_CONTEXT_2026_11_10_RU.md) теперь валидируются до сравнения;missingfilters не приравниваются к[];старые отчёты не переписываются. history:identity остаётсяOPEN для полнойматрицы.

Backend истории: [compound periods иnested scalar metrics](COMPARISON_PERIODS_NESTED_2026_11_10_RU.md) исправлены. General-service compare UI/API иполнаяhistoryматрица не объявляютсяготовыми.
