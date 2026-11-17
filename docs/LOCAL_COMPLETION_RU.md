Актуализация16ноября: [шесть локальных задач](LOCAL_SIX_TASKS_RU.md) завершены6/6. Это отдельный объём, полная приёмка35/349 не повышена. Снимки ниже исторические.

# Единый локальный объём и критерии завершения

Текущий индекс16ноября: [overlay](../config/local_acceptance_overlay_20261116.json),[summary](../verification/local-completion-matrix-2026-11-16/summary.json). Команда `python3 scripts/local_acceptance_status_20261116.py` показывает статусы; `--criterion <id>` возвращает статус, condition, evidence/ABSENT, blocker и следующее действие. Существующие1779 строки не копируются и не считаются независимыми баллами готовности. Новые bounded proofs добавлены к соответствующим OPEN gates. Выбранные retention/RPO baseline имеют PARTIAL вместо повторного запроса уже делегированного выбора; исторический nativeCLI PASS требует source-review, что не означает новый runtime-дефект. [Шесть последних задач](LOCAL_SIX_TASKS_RU.md):5/6,не процент проекта.

Исторический baseline от10ноября: [summary](../verification/local-completion-matrix-saved-metrics-2026-11-10/summary.json), [1779 критериев JSON](../verification/local-completion-matrix-saved-metrics-2026-11-10/matrix.json), [полный список CSV](../verification/local-completion-matrix-saved-metrics-2026-11-10/criteria.csv). Это декомпозиция требований, а не1779 независимых дефектов или оценка времени: сервисные/факторные и общие критерии пересекаются. Приблизительные проценты из переписки не заменяют эти статусы.

350 критериев =35 сервисов×10 полных локальных gates;1396 =349 факторов×4 группы: смысл, контракт источника, расчёт/контрпримеры, сквозная цепочка. Ещё33 пункта охватывают общие направления плана. Для каждого указаны id, область, проверяемое условие завершения, evidence иследующее действие. Полные gates остаются OPEN при наличии bounded PASS. Реестр r22 используется как исторический baseline:146 bounded/203 unproven,полные0/35 и0/349.

Статусы снимка:1765 OPEN,1 COMPLETE_LOCAL (imports:native-cli),4 NEEDS_DECISION,3 NEEDS_MANUAL,1 NEEDS_REAL_DATA,5 DEFERRED_EXTERNAL. OPEN включает задачи с частичными доказательствами; это не отсутствие реализации. Отдельные scoped milestones проверяют hashes и результат прогона. Изменение runtime требует REVIEW_REQUIRED; documentation drift выводится отдельно. Browser proofs без корневого status поддержаны только при hash-bound completed=true, непустых PASS checks иclean cleanup. Устаревшие proofs не переписываются и не повышают полную приёмку. Новая защита D18 проверена отдельно в текущем этапе; старый D18 milestone закономерно требует ревью изменённого source hash.

## Решения продукта

По прямому делегированию владельца выбран [консервативный baseline пилота](PILOT_BASELINE_RU.md):7/30/90 дней дляpreview/import/report, целиRPO24ч/RTO4ч, бесплатный режим, минимальные роли и ограниченный профиль обработки. [Конфигурация](../config/local_launch_decisions_20261110.json) имеет DELEGATED_BASELINE_SELECTED_NOT_APPLIED:runtime её не читает, scheduled deletion apply и платные операции не включены. Подпись ручного approval не подделывается; источник выбора — делегирование владельца.

Сроки financial/audit/legal требуют фактической юрисдикции и категорийной политики; blanket TTL не выбран. Holds блокируют удаление; backup expiry иповторное удаление после восстановления должны проверяться отдельно. Performance/RPO/RTO — engineering targets, не измеренные гарантии. Критерии полного завершения не закрываются одним выбором политики. Старый linked snapshot сохраняет исторические decision statuses; новый baseline не выдаётся за их техническую приёмку.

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

## Сверка полного decline/P05 gate —17ноября

В [действующем overlay](../config/local_acceptance_overlay_20261116.json) обновлены14критериев:10сервисных и4P05. Для каждого указаны bounded evidence scope, действующие ссылки иточный остаток fullgate. СтатусыосталисьOPEN,полные0/35 и0/349. Это исправление traceability,непереименование subset вfullacceptance.

[Applicability review](../verification/pilot-full-gate-traceability-2026-11-17/applicability.json) сравнилSHAзаписи12receipts:втрёх есть runtime drift. Такие исторические протоколы не объявлены текущим полным подтверждением;совпадение частифайловнеобновляетвесьreceipt. Машинныйтест проверяет immutablebaselinehash,существование14IDs,ссылки,непустыеscope/остаток и0promotions. Массовыетесты/PDF/импорты неповторялись.

СледующийP0 — branchinventory по фактическому Executor/ServiceInputProtocol иregisteredmodes,включаяlegacy/generic,contentdaily,разрешённыеorigin/importветви. Затем независимые критерии каждого применимого режима;provider/manual/SLA/restore/deployment блокеры остаются отдельными. Данныйпакет1/1:обновлениесвязейобщейматрицы завершено,полнаяуслуганепринята.

[Статический branch inventory decline](../config/decline_branch_inventory_20261117.json) связывает2расчётныеветви×2origin,quality/provenance modifiers иemptyNEEDS_DATA. HTML иGroqimport не являются применимыми режимами decline:runtimeихотклоняет;универсальныйversiondiscriminator нерасширяетSUPPORTED. Найден registrygap:старыйmanifest знаеттолькоobservations,аFormSchemas/Executor — ещёcontentdaily. Следующийлокальныйпункт — добавитьсовместимыйliteralfixture иобновитьmanifest вместе ссуществующимrunner;неподставлятьвнегоfixtureдругойформы. Этостатическийreview,неfreshruntimeacceptance.

Актуализация17ноября: registrygap contentdaily закрыт [новым fixture](../tests/fixtures/decline_registered_modes_20261117.json) иexistingrunners. Contentthreshold100→80 иcounter100→81 записаныliterals;protocol44checks/2modes иStore132checks/2modesPASS. P2mode-selection10PASS. ПроверкаверсиивStore-runnerтеперьиспользуетданные,какExecutor/Store;требованиестрогогосовпаденияверсиисохранено. Этоselectedmodecoverage,неfullP05/branch-originпереприёмка. [Proof](../verification/decline-registered-mode-2026-11-17/receipt.json).

Актуализация17ноября: [четыреbranch-originсочетания](../verification/decline-branch-origins-2026-11-17/receipt.json) провереныназарегистрированныхliteralfixtures:439PASS/12профилейEN/RU/UA. Дварасчётныхрежима×USER_SUPPLIED_DATA(absentmodifier)/USER_IMPORTED;числовойрезультатсогласован,sourceразный. SamekeyreplayсохраняетID;сменаoriginспрежнимkeyдаётIDEMPOTENCY_CONFLICT. НедопустимыйPROVIDER_VERIFIEDотклоняетсябезwrite/незакрытойtransaction;сохранённаяисториянеизменна. Cleanupтолькособственныхdisposablefixtures. Это4/4selectedcombinations,неallpredicate/fullgateприёмка.

Актуализация17ноября: [input/qualityматрица](../verification/decline-input-quality-matrix-2026-11-17/receipt.json)1050PASS/12профилейEN/RU/UA/4branch-origin. Literalнегативы:empty/null/onepoint,duplicate/reversed/nonexistentdates,negative/string/unsafeinteger,malformedquality,unknownfield;contentдополнительноmissinghistory/nullcontext/wrongunit/fraction/gap/timezoneconflict. Отказбезwrite/transactionleak,исправленныйвводспрежнимkeyсохраняется. Семьexplicitqualityсценариев:genericincomplete/sampledсохраняютalert−20%,adviceblocked;contentincompleteconflictотклоняется. Independentlyverifiedвсегдаfalse. ПустойобъектNEEDS_DATA/metrics[]/advice[],ненулевойрезультат. Ownfixturecleanup;runtime/UI/PDFнеизменены. Старыеproofsпровереныпохешам/наличиюcriticalbindings;историческийgenericreceiptнефиксируетвсётекущееruntime,contentreceiptимеетdrift. Fullgatesнеповышены.

Актуализация17ноября: [boundaryматрица](../verification/decline-boundaries-2026-11-17/receipt.json)88PASS/4branch-origin. Сохранён365pointreportсодним20%alert,366точекотклоняются;safe-integerliteralsпроверяютобестороны20%иexactпорог. Unsafeintegerотклоняетсявообеихветвях,unsafefloat/exponent—вcontentcountветке;genericfloatконтрактнепереопределён. Inputoverflowотклоняетсядозаписи. Syntheticexact/+1reportbytes(2MiBgeneric/6MiBcontent)иPDFlinepolicy25000/+1 провереныдляобоихorigin,providerнеполучаетрасширенныелокальныепределы. Этоpolicyboundary,неPDFгенерация/hostSLA/peak364alerts. Ownfixturecleanup;runtimeнеизменён. Предыдущиеproofsрассмотреныкакhistoricalscope,неполнаяактуальнаяприёмка.
