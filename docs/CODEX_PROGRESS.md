# Точка продолжения Codex — 9 декабря 2026

- P0, замер ресурсов штатного CLI импорта GSC. Шесть прогонов JSON/NDJSON по 10 000 строк и ровно 16 MiB завершились за 2,53–2,96 с, пиковый RSS PHP до 28,8 MiB. Четыре отказа на 10 001 строке или 16 MiB + 1 байт оставили БД без изменений. При выключенном пилотном лимите два прогона по 50 000 строк и ≈77 MiB завершились за 13,03–13,70 с, RSS PHP до 28,7 MiB. Проверены агрегаты, исходный SHA-256, первая и последняя строки и очистка собственных данных. [Доказательства](../verification/work-last-20261209/import-resources.json). Пункт №9 остаётся PARTIAL: открыты долгий прогон, параллельные импорты, ресурсы HTTP/MySQL и предел в 1 млн строк. Точный GitHub CI NOT_RUN.
- P0, границы загрузки. Восстановлен общий синтетический GSC/GA4 fixture. PASS: 31 клиентская, 66 серверных, 90 интеграционных CLI/MySQL/raw-source и 48 браузерных проверок. На тестовых загрузках превышение пилотных 10 000 строк и 16 MiB не создаёт состояние, 10 000 строк сохраняются, повтор пакета идемпотентен. В Chromium 10 001 строка отклоняется до POST, 10 000 достигает перехваченного POST. [Доказательства](../verification/work-last-20261209/row-limits.json). Пункт №9 частично подтверждён. Открыты длительные замеры RAM/времени на больших профилях и точный GitHub CI.
- Импорт NDJSON/JSONL. Для синтаксиса и некорректной формы объекта показан номер строки исходного файла с учётом пустых строк и CRLF. Сервер сохраняет код ошибки и возвращает номер без содержимого строки. PASS: 14 проверок клиентского парсера, 60 HTTP/MySQL, 11 проверок заголовка, 42 возобновления и 24 Chromium EN/RU/UA. [Доказательства](../verification/work-last-20261209/import-lines.json). Пункт №7 частично подтверждён. Старый тест клиентского лимита зависит от отсутствующего `tests/fixtures/p1_input_modes_20261106/extra.json`. Точный GitHub CI NOT_RUN.
- История заданий. Смена фильтра отменяет прежний запрос и загружает первую страницу. Запоздалый ответ не меняет выбранный список, сбой пагинации сохраняет предыдущую страницу, повтор запрашивает ту же страницу. PASS: 120 Chromium с тестовыми ответами (24 новых) и 58 Chromium/HTTP/MySQL для истории отчётов на EN/RU/UK/UA. [Доказательства](../verification/work-last-20261209/job-history.json). Пункт №13 частично подтверждён. Точный GitHub CI NOT_RUN.
- P05, сравнение истории. Исправлен статус при фильтрации по одной метрике: измеренная пара сопоставима, неизмеренная показывает конкретную причину, отсутствующая даёт отдельное сообщение. PASS: 121 проверка MySQL/HTTP, 980 календарных, 78 смысловых, 72 HTML/PDF и привязка элементов истории в Chromium на EN/RU/UK/UA. [Доказательства](../verification/work-last-20261209/comparison.json). Пункты №10/11 частично подтверждены. Точный GitHub CI NOT_RUN.
- Английские публичные маршруты (PR 58). На Apache воспроизведён и исправлен 403 главной страницы. PASS: 108 проверок HTTP-метаданных, 6 негативных маршрутов и запрет прямого запроса router.php; Chromium 48 проверок страниц на трёх ширинах и переключение UA → EN. [Доказательства](../verification/work-last-20261209/routes.json). LOCAL_PASS, точный GitHub CI NOT_RUN.
- P0, P05 PDF (PR 57). На 8 PDF обоих режимов: 56 проверок PHP/HTML, 64 текста и 24 структуры PASS. Проверены локализованные подписи, размещение заголовка и начала доказательства на одной странице и порядок чтения по тегам. [Доказательства](../verification/work-last-20261209/pdf.json). LOCAL_PASS, точный GitHub CI NOT_RUN. Визуальная приёмка, PDF/UA и screen reader открыты.
- P0, ошибки JSON-импорта (PR 56). На базе `34c03ad7` воспроизведён сбой обработки повреждённого заголовка. Исправление возвращает HTTP 422 с отдельными кодами заголовка и тела. Локально PASS: 11 проверок заголовка, 50 синтаксических HTTP/MySQL, 42 проверки продолжения загрузки, 70 группировок и 172 проверки точности. [Доказательства](../verification/work-last-20261209/import.json). Статус пакета LOCAL_PASS, точный GitHub CI NOT_RUN. Полная приёмка 0/35 и 0/349, NO_GO.
- База `34c03ad7`: синтаксис 1188 PHP-файлов, 51 миграция с проверкой целостности и повторным запуском, сохранение 349 элементов отчёта и порядок истории в изолированной MySQL 8.4 подтверждены. Методологическая приёмка факторов остаётся открытой.

# Точка продолжения Codex — 23 ноября 2026

- [Сводка проверок базы и кандидата](../verification/work-last-20261209/baseline.json). Три пакета имеют локальные доказательства. Счётчик полной приёмки и 8/31 закрытых пунктов очереди сохранены. Для кандидата `db1ddb8b` GitHub не вернул запусков Actions. Workflow настроены на ручной запуск после исчерпания квоты. Требуется успешный CI на точном SHA при подтверждённом бесплатном запуске.
- P0, восстановление worker после аварии. Прежний ENOSPC устранён для этого прогона запуском одноразовой MySQL на loopback с данными в /tmp. Реальные контейнеры worker завершились с кодом 137 после SIGKILL и OOM. В обоих режимах PASS по 13 проверок: откат незавершённой транзакции, ручное решение для RUNNING, однократный возврат тестового резерва и отсутствие повторных записей или списаний. Отклонены 5 поддельных подтверждений остановки. [Доказательства](../verification/work-last-20261209/worker-recovery.json). LOCAL_PASS на `5ed6ee64`, точный GitHub CI NOT_RUN. Пункт №16 уже учтён в 8/31.
- Дальше по плану остаются локальная приёмка P05 и незакрытые критерии импортов, истории и интерфейса. Обезличенные выгрузки, ручная доступность/Safari/PDF-UA и restore с ограниченными maintenance-правами остаются отдельными зависимостями.

## Текущий этап: точность SQL-группировок retained datasets

От canonical `8607e484`: сохранены новые owner/anonymous HTTP GET/CSV проверки владельца. В LargeDataset::groups GSC CTR делился как integer DECIMAL (малые ненулевые значения округлялись до0),position сначала CAST DECIMAL(24,6). Теперь CTR numerator DECIMAL(50,30),position input DECIMAL(38,30): исходная binary64 точность position сохраняется,ratio выводится decimal string до30fraction digits независимо от div_precision_increment. Integer totals/GA4 currency and six-decimal attribution SQL прежние; summary/retained data не переписываются. Это конечная decimal approximation ratios,не математически точная запись бесконечной дроби.

[Receipt](../verification/retained-group-precision-20261123/local-checks.json): actual isolated MySQL before FAIL rare CTR;after70 PASS,2profiles×3rows. GSC query/url/device/country at division increments0/4/12,independent literal CTR/weighted oracle,zero group null,exact integer strings. Real authenticated HTTP(serverserialize_precision3),cursor/invaliddimension/revocation/recovery/immutable rows;GA4 signed minor units,attributed counts,unknown converted sessions unchanged. Existing import precision172 иsyntax/diff PASS. CI новогоSHA PENDING. Неload/customer/provider/fullservice acceptance. Decline7/8(+0),очередь8/31(+0),полная0/35,0/349,NO_GO.

Следующее: оставшиеся P0 import/result boundaries;manual browsers/PDF-UA,real exports,restore/host открыты. Production/API/payments off.

## Подтверждённые канонические этапы

- PR53:`3b77ecdd`,7/7 head+merge:stable source chunk budgets,320reader/42actual resume checks PASS. [CI](https://github.com/elgreloo-debug/aivisiory-codex/actions/runs/45123051702),[журнал](https://github.com/elgreloo-debug/aivisiory-codex/pull/53#issuecomment-7093236208).

- PR52:`e1a57f4f`,7/7 head+merge:lossless durable import/HTTP JSON,metadata/chunk identities;54unit/172actual checks PASS. [CI](https://github.com/elgreloo-debug/aivisiory-codex/actions/runs/45118403826),[журнал](https://github.com/elgreloo-debug/aivisiory-codex/pull/52#issuecomment-7092540187).

- PR51:`92551ef8`,7/7 head+merge:CSVfloatcells lossless,формулозащита/1MiB прежние;unit45 иactualCSV355 PASS. [CI](https://github.com/elgreloo-debug/aivisiory-codex/actions/runs/45111137556),[журнал](https://github.com/elgreloo-debug/aivisiory-codex/pull/51#issuecomment-7091524147).

- PR50:`bb7705a3`,7/7 head+merge:strictserverCSVquotes;217parser4services и241actual GSC/GA4 HTTP/Store/child PASS,valid currency/numeric contracts сохранены. [CI](https://github.com/elgreloo-debug/aivisiory-codex/actions/runs/45105256197),[журнал](https://github.com/elgreloo-debug/aivisiory-codex/pull/50#issuecomment-7090685541).

- PR49:`57252312`,7/7 head+merge:scope digest связываетdecline advice сmetric provenance;728unit/maximum+400actual HTTP/Store/child PASS,source остаётсяunverified. [CI](https://github.com/elgreloo-debug/aivisiory-codex/actions/runs/45099767400),[журнал](https://github.com/elgreloo-debug/aivisiory-codex/pull/49#issuecomment-7089914963).
- PR48:`1ec4b5a0`,7/7 head+merge:lossless signal/advice identity;unit432 иactual precision3 advice304 PASS. [CI](https://github.com/elgreloo-debug/aivisiory-codex/actions/runs/45093610516).
- PR47:`13ae7b6c`,7/7 head+merge:content controls reset/null-safe/manual retention;209actual browser/62/58/62 PASS. [CI](https://github.com/elgreloo-debug/aivisiory-codex/actions/runs/45088083998).

Ранниеэтапы вGit/PR/verification:46content↔genericguard;45generic sourcequality;44shape677;43strictfileUTF8;42clientrowcap;41latesthistoryfilter;40UTCcomparison;38/39saveraces/queuedrefresh/45sChrome diagnostic;37losslessJSON;36workerquality;29–35methodbudgets/transition иquote/confirm/cancelguards. Старый CI не равен новому full acceptance. Текущиеметоды:decline-exact-percent-20261122/decline-content-exact-percent-20261122;comparison report-comparison-20261122-utc-date-ranges. Legacyread остаётся,prepare/claim старогометода отклоняется.

## Порядок и ограничения

Работать автономно по AGENTS.md и [плану P0–P4](LAUNCH_PRIORITY_PLAN_RU.md), продолжая независимые разрешённые пункты. Production, публикации, платежи и реальные API выключены. Полная приёмка **0/35 сервисов, 0/349 факторов, NO_GO**. Исторический baseline:146 bounded/203 unproven; ограниченные тесты эти счётчики не повышают. [Baseline r22](../verification/acceptance-control-2026-11-10-r22/summary.json).

Restore-drill заблокирован подходящими maintenance-правами. Предыдущий wildcard ALL PRIVILEGES отклонён auto-review; отказ не обходить, права приложения не расширять. [Runbook](RESTORE_RUNBOOK_2026_11_06_RU.md). Данные, ключи, backup и sealed proofs сохранять.

## Порученная очередь31

Владелец поручил весь [список31](../config/authorized_local_31_20261117.json) без повторного «продолжай». Сохранены порядок и критерии. Закрыто8/31:№18 — локальный lifecycle;№19 — локальный retention;№16 — локальные отказы worker/MySQL;№17 — локальный мониторинг;№6 — ревью применимости CLI-доказательств (не полная приёмка импортов);№1 — контракт текущей локальной реализации;№3 — конечные классы канонических входов decline;№4 — локальная цепочка рекомендаций. Остальные пункты комплексные,scoped проверки не закрывают их автоматически. При внешнем/ручном блокере продолжать независимое.

## Текущий P0: decline/content и P05

[Канонический контракт](DECLINE_CANONICAL_CONTRACT_RU.md): generic_history и content_daily × USER_SUPPLIED_DATA/USER_IMPORTED. Generic описывает переданные наблюдения; content — заявленные page/metric/count/IANA/complete/day,2–365 точек. Точное условие соседнего падения20% не устанавливает причину, качество контента, статистический тренд или успешное исправление. Источник не аутентифицирован; analyzed_at не подтверждает свежесть выгрузки.

[Матрица 14 критериев](../config/decline_acceptance_gates_20261117.json): все OPEN, оставшиеся LOCAL/MANUAL/EXTERNAL действия разделены. Матрица — снимок контракта, новые bounded proofs добавляются через [overlay](../config/local_acceptance_overlay_20261116.json). Не считать завершение документационного пакета полной приёмкой сервиса/P05. [Пилотная матрица](FIRST_PILOT_ACCEPTANCE_RU.md) сохраняет NO_GO.

## Исторические локальные основания

Ссылки ниже — исторические scoped proofs,не новый прогон после смены методики. [Localworker](../verification/local-worker-stage-2026-11-17/receipt.json):6/6scope;84checks актуально повторены после новой claim ACL ниже. Native result budget2MiB generic/6MiB content,default/provider1MiB. [Numeric oracle](../verification/decline-numeric-oracle-2026-11-17/receipt.json):122 независимые пары. [Filebrowser](../verification/decline-file-http-2026-11-17/receipt.json),[comparison semantics](../verification/decline-comparison-semantics-2026-11-17/receipt.json),[sourceHTTP](../verification/decline-source-http-2026-11-17/r2/browser.json):исторические scoped proofs,применять после source/scope review. Подробности прежних этапов в Git/receipts.

## Исторические цепочка/Gateway/CLI

[Advice](../verification/decline-advice-local-acceptance-2026-11-17/receipt.json):№4 COMPLETE_LOCAL;1560checks,неfullP05. [Gateway guard](../verification/local-gateway-common-guard-2026-11-17/receipt.json):shared input validation,№5PARTIAL. [25классов](../config/decline_guard_class_inventory_20261117.json):№3 COMPLETE_LOCAL текущегоcanonical input,неallservices. Display names/CLI/disk proofs иранниеизмерения вGit/verification,не считатьихсвежимпрогоном.

[CLI applicability](../verification/native-cli-applicability-final-2026-11-17/receipt.json):№6 COMPLETE_LOCAL именноreview,неmillion/customer/hostприёмка;дваunresolvedsourceснимка неиспользовать. [Disk/backup17ноября](../verification/disk-audit-2026-11-17/receipt.json):данные/ключи/proofs сохранены,свободноеместо измерятьпередновойнагрузкой.

## Проверенные границы доступа

Текущиеfixes/proofs: [linkedreport](../verification/linked-report-revocation-2026-11-17/receipt.json),[SEOclaim](../verification/seo-claim-revocation-2026-11-17/receipt.json),[genericoffline](../verification/generic-job-revocation-2026-11-17/receipt.json),[runningstop](../verification/running-job-access-stop-2026-11-17/receipt.json). Tenant/projectmembership проверяютсяenqueue/claim/commit;watchdogостанавливаетсвойchildприотзыве,резервдержитсядляreview. НеpublicRUNNINGcancel/remoteproviderfencing/fullsecurityacceptance. №5PARTIAL.

## Завершённые локальные этапы №16–19

[Resilience](../verification/local-resilience-final-2026-11-17/receipt.json):169 PASS, №16 COMPLETE_LOCAL; не whole-host/OOM/network/SLA/provider. [Monitoring](../verification/local-monitoring-final-2026-11-17/receipt.json):199 PASS, №17 COMPLETE_LOCAL; private local spool, не production/email/SLA. [Lifecycle/retention](../verification/data-lifecycle-current-2026-11-17/receipt.json):№18/19 COMPLETE_LOCAL; проверены собственные fixtures, ACL/holds/active-work/financial exceptions/audit rollback. Business/legal сроки не определены, schedule не включён, remote OAuth revocation не подтверждён. Исторические числа не складывать с повторными запусками и не выдавать за текущий CI.

## Следующий шаг и блокеры

P0:№2/5(P05/полныйsecurityreview);далееP1импорт/result/history/UIпоочереди. №1/3/4/6/16/17/18/19COMPLETE_LOCAL. Businessretentiondurations/productionдоступы/realexports/manualбраузеры/PDF-UA/restore/hostостаютсявнешнимиусловиями. Полные0/35,0/349,NO_GO;production/API/billingoff.
