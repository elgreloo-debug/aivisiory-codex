# Краткий журнал Codex — 9 ноября 2026

## Текущий проверенный этап

База Git0179652. Два содержательных изменения безвнешних API:

1. Подписанное распределение выручки: first/last-touch иlinear принимают предоставленные отрицательные minor units. Симметричный остаток сохраняет точную сумму;101→34,34,33 и−101→−34,−34,−33. Версия `revenue-attribution-20261109-signed`;старые JSON неизменны,разные методики несопоставимы. Это не payment/refund provider и не причинная выручка.
2. A21/E08: добавлены независимые supplied HTTP capture расчёты,разделение all/same-origin targets,typed evidence ирекомендации EN/RU/UA.404/410→NEEDS_REVIEW,2xx→OBSERVED только измеренного поднабора,неизвестные/restricted/missing→NOT_MEASURED. Никаких live илиsite-wide выводов. Версия `service-workbench-20261109-link-factors`.

Контракт иограничения: [SIGNED_ATTRIBUTION_LINK_FACTORS_2026_11_09_RU.md](SIGNED_ATTRIBUTION_LINK_FACTORS_2026_11_09_RU.md).

## Проверки и доказательства

- Attribution:436 signed/legacy/version+248 прежних+15 limit assertions;19 version contracts.210 MySQL P2,86 P1 сGSC/GA4 regression,75 Store→HTML/PDF. Chromium78 PASS:реальный JSON upload,JS/SSR,EN/RU/UA,390/1280px.9PDF/9pages geometry PASS.
- A21/E08:236 factor/Store/HTML/PDF assertions,308 HTTP regression,28 link-label assertions,114 MySQL P2,50 P1.3 shared factor presentation/recommendation suites PASS,включая420 locale/source checks.6PDF/25pages geometry PASS.
- Исходные неудачные прогоны сохранены:новыйtest сперва неверно перебиралlegacy negative cases какpositive;исправлено. Старый link-regression ожидалglobal metadata version,хотяMetadataCanonical уже имелсобственную;исправленoracle безизмененияmetadata. Selenium отсутствует вконтейнере;вместо установки использован host Playwright/Chromium. Его локальный proxy иpassword-form selector диагностированы иисправлены;authoritative browser result completed=true.

[Общий receipt](../verification/attribution-signed-2026-11-09/receipt.json), [A21/E08 receipt](../verification/link-factors-2026-11-09/receipt.json), [Chromium](../verification/attribution-signed-2026-11-09/playwright-confirmed/browser.json), [текущее P2-покрытие](../verification/attribution-signed-2026-11-09/p2-current-coverage.json).

## Актуальная приёмка

Новый immutable [реестр r21](../verification/acceptance-control-2026-11-09-r21/summary.json):145 bounded/204 unproven из349. Добавлены только A21/E08,безповышения full/local acceptance. Полные0/35 сервисов и0/349 факторов. Production NO-GO. Старыйr20 неизменен.

Ограниченное сохранениеP2:59/59 режимов;4 изменённых method/fixture режима проверены заново,55 переиспользованы послеревью области изменений. GSC/GA4/keywords/cannibalization method bodies вAnalytics совпадают с0179652;Store/helper неизменны. Это не полная матрица numerical/quality/resource/concurrency/UI/PDF/source приёмки.

Предыдущий этап: [59-mode P2 и6conversion labels](../verification/service-p2-completion-2026-11-09/receipt.json). Его вычислительные/ACL результаты не повторялись безизменений. Предыдущий backend lifecycle/queue этап5cee038: [receipt](../verification/queue-lifecycle-2026-11-09/receipt.json),17account+8race+65lifecycle+85inventory+111queue fault checks;300с/960jobs/4workers. Retention остаётсяpreview.

## Остаток и продолжение

Владелец поручил весь локальный список;обычные технические действия не требуют повторного разрешения. Следующий приоритет — содержательные source/algorithm contracts инезависимые доказательства оставшихся204 факторов,сохранение→рекомендации→UI/PDF→повторный анализ;затем полные semantic/resource/quality критерии сервисов,большие импорты,история/сравнение,интерфейс,данные,нагрузки,backup,операторы иproduction preparation по [очереди](EXECUTION_QUEUE_RU.md).

Не закрывать human screen-reader/PDF-UA/все браузеры,retention/RPO/RTO approval,полнуюдлительную нагрузку,внешние источники,live-платежи ипилот наосновании fixtures. Реальные интеграции иproduction не подключать. Полную регрессию,миллионный импорт иPDF всех35 сервисов не повторять безобоснованного изменения. Рабочие данные,ключи,backup иисторическиеreceipts сохранять;убирать только собственные временные файлы.
