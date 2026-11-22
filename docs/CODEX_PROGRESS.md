# Точка продолжения Codex — 22 ноября 2026

## Текущий этап: явная граница методик decline и legacy jobs

От canonical `8e967f84`: воспроизведён дефект привязки:legacy report-job принимался под прежним ID после исправления percent runtime. Новые generic/content IDs: `decline-exact-percent-20261122` / `decline-content-exact-percent-20261122`. Предыдущие ID использовались до и после PR27,поэтому не доказывают вариант округления. Исторические отчёты не переписываются;старые storage/PDF бюджеты и чтение сохранены. Prepare и pre-claim отклоняют legacy;queued job сохраняет VALIDATED/revision/input,без child result. Старый request_key даёт conflict;новый анализ требует нового ключа. Cross-method comparison явно INCOMPARABLE,legacy self comparison при допустимом source/context сохранён. Provider budgets не расширены.

[Локальный журнал](../verification/decline-method-transition-20261122/local-checks.json):44 actual HTTP/MySQL transition checks;480 numeric surfaces,505 branch/origin,266 Fraction,revocation16,security22;unit/budget/precision/calendar/quality и56PHP+16PDFtext PASS.17PHP lint,Python AST,JSON/YAML,diff-check PASS. Обновлены текущие method labels в manifest/fixtures/active expectations;legacy budget cases иsealed proofs сохранены. В старом quality-test исправлен устаревший limits count и проверяется конкретный localized suppression warning. Первый CI P05 FAIL:PDF_TOO_LARGE на maximum content. Найдены ещё2legacy-only PDF content/dedup predicates;переведены на общий реестр без повышения лимита. После исправления46transition+47maximum(365points/358alerts/2047-byteURL,EN/RU/UK/UA)+56PHP/16PDFtext PASS. [Repair receipt](../verification/decline-method-transition-20261122/pdf-version-repair.json). Новый CI PENDING.

Не full P05/security/UI/manual/PDF-UA/provider/production приёмка. Следующее: остальные смысловые контрпримеры/предикаты P05 и scoped security review. Manual/PDF-UA/real source/restore gates открыты.0/35,0/349,NO_GO;local8/31 без изменений.

## Подтверждённые PR канонической ветки

- PR28:`8e967f84`,7/7 CI head+merge.56 PHP+16 PDFtext checks/8PDF/EN-RU-UK-UA:два percent-регресса вadvice/HTML/PDF,reanalysis иimmutable render.Неvisual/PDF-UA. [Подтверждение](https://github.com/elgreloo-debug/aivisiory-codex/pull/28#issuecomment-7078437858).
- PR27:`4efdcd96635e478b502bb2a2df4916a69ad9b10a`:7/7 CI head,8/8 canonical(дополнительноpath-triggered container-crash-recovery). Исправлен percent binary64-rounding:точные canonical decimal products +≤14 binary-search comparisons;alert threshold/method IDs неизменны,историю не переписывать.266 Fraction cases,480 HTTP/Store/worker checks/20profiles;365-point local processor11.347ms/2MiB,неSLA. [Receipt](../verification/decline-exact-percent-20261122/local-checks.json),[canonical CI](https://github.com/elgreloo-debug/aivisiory-codex/actions/runs/45016643312).
- PR26:`94fd667c`,7/7 CI head+merge. Исправлен false positive HTTP CSRF/ACL:реальные CRLF/Cookie,anonymous401/authenticated403,positive/recovery200,no rejected persistence;55checks. [Подтверждение](https://github.com/elgreloo-debug/aivisiory-codex/pull/26#issuecomment-7077697644).
- PR25:`4decd56c`,7/7 CI head+merge.122 Fraction oracle cases и352 HTTP/Store/worker checks/16profiles;bounded numeric coverage. Расширение текущего этапа имеет отдельный новый receipt,старые proofs не переписаны.
- PR24:`65a198b9`,7/7 head+merge.58 authenticated Chrome/HTTP/Fetch/MySQL checks EN/RU/UK/UA:comparison oracle,foreign deny,stale output/export,recovery/revocation,immutable JSON/cleanup;неmanual/PDF-UA.
- PR23:`b664351f`,7/7 head+merge.33 authenticated Chrome/Fetch/MySQL checks;graceful Browser.close исправил cleanup race.Расширено PR24;bounded fixture page,неfull workspace.
- PR22:`33a1b6af`,7/7 head+merge. Исправлен выбор сравнения по локализованному заголовку: стабильный data-service в server/Fetch rows. Chrome DOM regression EN/RU/UK/UA и comparison/PDF text PASS. Перенесены лишь три runtime-правки из stash; сам stash/его старые статусы и чужие proofs сохранены.
- PR21:`1674cb49`,7/7 head+merge. CLI migration hash checks,explicit legacy baseline и nonwaiting MySQL lock; fixture SQL в отдельной пустой CI-БД. Не full DDL/restore.
- PR20:`d68fa1cf`,7/7 head+merge.16 local MySQL metadata batch/rollback/hash assertions. PR19:`8cf5618c` backup alert LOCK_NB/child contention; PR18:`a6ca74d3` восстановление PHP lint/P05 HTTP CI. У обоих7/7 head+merge; подробности и bounded scope в PR/Git/verification.

## Порядок и ограничения

Работать автономно по AGENTS.md и [плану P0–P4](LAUNCH_PRIORITY_PLAN_RU.md), продолжая независимые разрешённые пункты. Production, публикации, платежи и реальные API выключены. Полная приёмка **0/35 сервисов, 0/349 факторов, NO_GO**. Исторический baseline:146 bounded/203 unproven; ограниченные тесты эти счётчики не повышают. [Baseline r22](../verification/acceptance-control-2026-11-10-r22/summary.json).

Restore-drill заблокирован подходящими maintenance-правами. Предыдущий wildcard ALL PRIVILEGES отклонён auto-review; отказ не обходить, права приложения не расширять. [Runbook](RESTORE_RUNBOOK_2026_11_06_RU.md). Данные, ключи, backup и sealed proofs сохранять.

## Порученная очередь31

Владелец поручил весь [список31](../config/authorized_local_31_20261117.json) без повторного «продолжай». Сохранены порядок и критерии. Закрыто8/31:№18 — локальный lifecycle;№19 — локальный retention;№16 — локальные отказы worker/MySQL;№17 — локальный мониторинг;№6 — ревью применимости CLI-доказательств (не полная приёмка импортов);№1 — контракт текущей локальной реализации;№3 — конечные классы канонических входов decline;№4 — локальная цепочка рекомендаций. Остальные пункты комплексные,scoped проверки не закрывают их автоматически. При внешнем/ручном блокере продолжать независимое.

## Текущий P0: decline/content и P05

[Канонический контракт](DECLINE_CANONICAL_CONTRACT_RU.md): generic_history и content_daily × USER_SUPPLIED_DATA/USER_IMPORTED. Generic описывает переданные наблюдения; content — заявленные page/metric/count/IANA/complete/day,2–365 точек. Точное условие соседнего падения20% не устанавливает причину, качество контента, статистический тренд или успешное исправление. Источник не аутентифицирован; analyzed_at не подтверждает свежесть выгрузки.

[Матрица 14 критериев](../config/decline_acceptance_gates_20261117.json): все OPEN, оставшиеся LOCAL/MANUAL/EXTERNAL действия разделены. Матрица — снимок контракта, новые bounded proofs добавляются через [overlay](../config/local_acceptance_overlay_20261116.json). Не считать завершение документационного пакета полной приёмкой сервиса/P05. [Пилотная матрица](FIRST_PILOT_ACCEPTANCE_RU.md) сохраняет NO_GO.

## Применимые локальные основания

[Localworker](../verification/local-worker-stage-2026-11-17/receipt.json):6/6scope;84checks актуально повторены после новой claim ACL ниже. Native result budget2MiB generic/6MiB content,default/provider1MiB. [Numeric oracle](../verification/decline-numeric-oracle-2026-11-17/receipt.json):122 независимые пары. [Filebrowser](../verification/decline-file-http-2026-11-17/receipt.json),[comparison semantics](../verification/decline-comparison-semantics-2026-11-17/receipt.json),[sourceHTTP](../verification/decline-source-http-2026-11-17/r2/browser.json):исторические scoped proofs,применять после source/scope review. Подробности прежних этапов в Git/receipts.

## Локальная цепочка и общий Gateway

[Advice](../verification/decline-advice-local-acceptance-2026-11-17/receipt.json):1560PASS,8критериев текущего declineконтракта;№4 COMPLETE_LOCAL. НеfullP05/provider/manual/deployment. [Общий guard](../verification/local-gateway-common-guard-2026-11-17/receipt.json):закрыт пропускapi_key через action_plan,весьexecuteLocal используетbasic безнормализацииисточника.12nondecline+76decline+247fixture+16Unicode иverified/operational/batchPASS;№5PARTIAL. [25классов](../config/decline_guard_class_inventory_20261117.json):№3COMPLETE_LOCAL текущегоcanonicalконтракта,неallservices/fullP05. [Displaynames](../verification/service-display-names-2026-11-17/receipt.json):8server+4clientPASS,35rootcatalogtitlesEN/RU/UKнепустые,ID/linkнеизменны;№14PARTIAL.

## Исторические CLI и диск

Ревью применимости CLI №6 COMPLETE_LOCAL, не полная приёмка импортов: [receipt](../verification/native-cli-applicability-final-2026-11-17/receipt.json). Два unresolved source-снимка не использовать. [Диск/backup, 17 ноября](../verification/disk-audit-2026-11-17/receipt.json): данные/ключи/sealed proofs сохранены; прежнее свободное место не считать текущим измерением. Сведения прежних прогонов — в Git и receipts, без повторного запуска тяжёлых нагрузок.

## Проверенные границы доступа

Текущиеfixes/proofs: [linkedreport](../verification/linked-report-revocation-2026-11-17/receipt.json),[SEOclaim](../verification/seo-claim-revocation-2026-11-17/receipt.json),[genericoffline](../verification/generic-job-revocation-2026-11-17/receipt.json),[runningstop](../verification/running-job-access-stop-2026-11-17/receipt.json). Tenant/projectmembership проверяютсяenqueue/claim/commit;watchdogостанавливаетсвойchildприотзыве,резервдержитсядляreview. НеpublicRUNNINGcancel/remoteproviderfencing/fullsecurityacceptance. №5PARTIAL.

## Завершённые локальные этапы №16–19

[Resilience](../verification/local-resilience-final-2026-11-17/receipt.json):169 PASS, №16 COMPLETE_LOCAL; не whole-host/OOM/network/SLA/provider. [Monitoring](../verification/local-monitoring-final-2026-11-17/receipt.json):199 PASS, №17 COMPLETE_LOCAL; private local spool, не production/email/SLA. [Lifecycle/retention](../verification/data-lifecycle-current-2026-11-17/receipt.json):№18/19 COMPLETE_LOCAL; проверены собственные fixtures, ACL/holds/active-work/financial exceptions/audit rollback. Business/legal сроки не определены, schedule не включён, remote OAuth revocation не подтверждён. Исторические числа не складывать с повторными запусками и не выдавать за текущий CI.

## Следующий шаг и блокеры

P0:№2/5(P05/полныйsecurityreview);далееP1импорт/result/history/UIпоочереди. №1/3/4/6/16/17/18/19COMPLETE_LOCAL. Businessretentiondurations/productionдоступы/realexports/manualбраузеры/PDF-UA/restore/hostостаютсявнешнимиусловиями. Полные0/35,0/349,NO_GO;production/API/billingoff.
