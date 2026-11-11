# Groq: результаты scoped-набора и аудит импорта

11 ноября 2026. Модель `openai/gpt-oss-120b` через Groq; секрет использовался только в GitHub Actions. Новых вызовов других провайдеров не было.

## Адресное исправление ai_mentions r2

Промпт теперь явно требует наличие обоих полей, различает пустой evidence и явно переданное отсутствие цитат, требует обе ссылки. Oracle и валидатор не ослаблялись. [Run 42981117108](https://github.com/elgreloo-debug/aivisiory-codex/actions/runs/42981117108) на `afad937`: **9/9 PASS**, 5431 reported tokens, без retries. Все шесть ошибочных ответов прежней версии по-прежнему отклоняются; 21 новый regression assertion, 625 связанных assertions и 87 Python→PHP chain checks PASS.

[Текущая матрица](../verification/groq-mentions-r2-2026-11-11/matrix-current.json): 81/81 PASS по последнему применимому промпту каждого случая. Это 72 неизменённых r1 запроса и 9 новых ai_mentions r2, а не запуск всех81 на новом commit. Сравнением правил подтверждено, что остальные восемь инструкций не менялись. Всего за оба scoped-этапа 90 запросов и 47 860 reported tokens; старые6 FAIL сохранены. [Receipt r2](../verification/groq-mentions-r2-2026-11-11/receipt.json).

Просмотр трёх новых положительных текстов: ссылки и LOW корректны, но RU verification остаётся общим, а UK формулировка «хоча вони зазначені як none provided» неудачна. Узкий контракт пройден; качество естественного текста для клиентов не объявлено полностью принятым. Исправление относится к операторскому benchmark; общий customer dispatch по-прежнему не подключён.

## Реальные тесты r1 — сохранённая история

[81 уникальный сценарий](../verification/groq-scoped-acceptance-2026-11-11/matrix.json): **75 PASS, 6 FAIL**, без повторов, 42 429 токенов по usage провайдера. Каждый сценарий: одна услуга × EN/RU/UK × положительный, непустой отрицательный или пустой ввод. Код запросов зафиксирован на `617bdbef4d137e704041656a7d8bd45dbd449c15`. Actions run ID сохранены в строках матрицы и отдельных отчётах. Старый benchmark не заменён новым.

| Контракт | PASS / всего |
|---|---:|
| content | 9/9 |
| content_gaps | 9/9 |
| search_intent | 9/9 |
| ai_page_analysis | 9/9 |
| geo_readiness | 9/9 |
| action_plan | 9/9 |
| keyword_recommendations — дополнительный кандидат | 9/9 |
| ctr_opportunities — дополнительный кандидат | 9/9 |
| ai_mentions — дополнительный кандидат | 3/9 |

`ai_mentions`: три положительных ответа не покрыли все необходимые facts; ещё три ответа на пустые facts содержали вывод без ссылок. Это действительные ошибки модели, блокируемые проверками. Нельзя считать их исправленными, удалять из статистики или ослаблять oracle. Новых повторов ради зелёного результата не делали.

Просмотрены сохранённые тексты положительных ответов. Они в целом следуют заданным языкам, но PASS проверяет только узкие синтетические условия. Например, CTR-ответ EN называет данные campaign, а RU предлагает оптимизацию рекламных материалов, хотя тип источника из этих фактов не установлен. Общие методы проверки вроде «проверка данных в аналитике» тоже недостаточно конкретны для полной приёмки услуги. Это дополнительные смысловые ограничения; машинные результаты не переклассифицированы задним числом. Независимая пользовательская приёмка не выполнена.

## Реализованная цепочка сохранения

`GroqWorkbenchAdapter` принимает импортированный envelope для `search_intent` и `ai_page_analysis`. Другие услуги намеренно не объявлены поддержанными этим адаптером. Серверная PHP-библиотека теперь доступна через отдельную форму Analysis Workspace и существующий authenticated local-reports API (`groq_action=prepare/import`). Автоматического customer transport пока нет.

Проверяются модель, полный ответ, usage, ссылки, 1–20 facts, локаль, соответствие текущего входа его снимку, безопасный текст. В результат сохраняются версия, SHA входа/ответа/полезной нагрузки и reported usage. SHA подтверждает целостность внутри данного потока, но любой импорт остаётся пользовательским, не подписанным Groq и независимо не проверенным. Это не доказательство сетевого вызова или суммы счёта.

Существующий Store обеспечивает ACL, историю и повторные запросы; ACL проверяется до разбора импорта и повторно при сохранении. Рекомендация, способ проверки, модель и receipt доходят до результата, SSR и PDF. Методика двух режимов обновлена, сохранённая история не переписана.

## Проверки и ограничения

- 100 новых unit assertions: привязка, privacy, неподдержанные услуги, пустые/избыточные facts, unsafe draft, refs и целостность.
- 96 новых MySQL assertions: два режима × EN/RU/UK/UA, сохранение, replay, неизменность истории, другой пользователь/проект, отзыв доступа и атомарность неверного ввода.
- 72 Chromium/HTTP/PDF проверки: два режима × четыре языковых маршрута, реальная disposable БД, desktop/mobile, локализованные draft/verification, модель и изоляция. Envelope здесь синтетический; не выдаётся за сохранение сырого live-ответа.
- Связанные протоколы: 1176 + 201 + 43 assertions; семь профильных PHP suites PASS. Незатронутые массовые PDF и миллионный импорт не повторялись.

Первоначальные ошибки тестовых проверок сохранены рядом с итоговыми PASS. Браузерная фикстура очищает только созданные ей записи и собственный PHP server. Рабочие данные, ключи и backups не удалялись. Проверка PDF означает генерацию и извлечение текста, а не ручную визуальную приёмку или PDF/UA. Проверен Chromium; Safari и screen-reader не проверены.

## Что остаётся

1. Расширить независимые смысловые и языковые контрпримеры, особенно CTR и естественность рекомендаций ai_mentions. Шесть ошибок узкого benchmark ai_mentions r1 исправлены и перепроверены на r2.
2. Реализовать и принять остальные customer producer adapters и фактический live dispatch с согласием на передачу данных. UX импорта двух режимов реализован и ограниченно проверен, см. ниже.
3. Подтвердить тарифы, стоимость input/output, атомарное резервирование/settlement, возврат резерва и финансовую сверку. Reported usage не используется как основание списания.
4. Принять реальную эксплуатацию: секреты runtime, квоты, реальные отказы/timeout, отзыв ключа, наблюдаемость и безопасность. Mock-проверки не заменяют реальную приёмку отказов провайдера.
5. Пройти ручную доступность и визуальную приёмку PDF, полный смысловой объём услуг.

Production/customer billing выключены. Полная приёмка проекта остаётся **0/35 услуг и 0/349 факторов**. Данный этап завершает ограниченный benchmark и импорт двух режимов, но не все работы Groq до production.


## Клиентский импорт двух режимов

Добавлены серверный обработчик и форма EN/RU/UK/UA. Identity и CSRF проверяются существующим endpoint до вызова helper; проектный ACL проверяется до разбора импорта и повторно в Store. Подготовка не пишет отчёты и не делает внешних вызовов. Импорт использует строгий адаптер, существующие ограничения Store, идемпотентность и историю. Неизвестные поля запроса, неподдержанная услуга, пустые/избыточные facts и изменившийся снимок отвергаются. SHA не стал провайдерской подписью.

125 Chromium/HTTP/MySQL/PDF проверок PASS: реальное прохождение формы, фиксирование/инвалидация снимка, локализованная ошибка и focus, подписи, мобильная ширина, импорт/replay/PDF, CSRF, anonymous и отозванный доступ. Потеря ответа сымитирована ПОСЛЕ фактической записи сервером: повтор через ту же форму вернул тот же report_id. Все envelope синтетические; не заявляется сохранение raw live-ответа. Четыре связанные PHP/MySQL suites PASS:100+96+1176+201 assertions; 17 непустых ключей EN/RU/UK/UA совпадают. Новых Groq calls:0.

Два начальных сбоя относились к тесту: строковый eval в Playwright ожидании блокировался CSP; второй fixture-проект действительно был доступен пользователю. Исправлены ожидание и настройка отозванного доступа, защиты приложения не ослаблялись. [Receipt](../verification/groq-import-ui-2026-11-11/receipt.json). Это ограниченная машинная проверка Chromium и текста PDF, не ручная доступность/Safari/PDF-UA.


## Стоимость и привязка резерва

Выявлена слабая проверка pricing в GroqExecutionGate: раньше достаточно было `status=VERIFIED` и любой непустой даты. Теперь нужны согласованные provider/model/USD, положительные целые ставки, допустимый официальный источник, корректная UTC-дата не старше24h и не из будущего. Это проверка серверных метаданных; доверенный источник загрузки всё равно обязателен и одним флагом не доказывается.

Добавлен GroqUsageCost: без float, суммы в microUSD; округление вверх отдельно для input/output. Input/output caps ограничены, usage должен быть целочисленным и согласованным. Превышение отправляется в REVIEW_REQUIRED, не разрешает списание. Gate требует input cap, денежный cap не ниже рассчитанного потолка и request_sha256, соответствующий точным endpoint/method/body. Новый prompt нельзя обслужить прежним резервом. Даже полностью корректные метаданные оставляют LIVE_DISPATCH_NOT_IMPLEMENTED; DB-backed ownership и settlement этим не реализованы.

46 новых assertions PASS, семь связанных PHP suites PASS. Legacy test усилен: прежний неполный тариф теперь обязан выдавать PRICE_NOT_VERIFIED и ошибки отсутствующих input/request bindings. Ожидания не ослаблены.

Общая pricing-страница была доступна HTTP200, но не содержала строки модели; поэтому отдельно прочитана официальная [страница модели](https://console.groq.com/docs/model/openai/gpt-oss-120b), HTTP200: input$0.15, cached input$0.075, output$0.60 за1M. Сохранены время, hash HTML и выдержки. Это публичное наблюдение, не договорный тариф аккаунта. Расчёт по90 сохранённым scoped usage (включая6 исторических failures), без скидок за cache —10889microUSD=$0.010889; независимый Decimal cross-check PASS. 47860tokens, новых paid calls0, invoices не проверялись, клиентских списаний0. Старый legacy54/smoke в эти90 не входят.

[Receipt](../verification/groq-cost-2026-11-11/receipt.json). Остаток: применение доверенного тарифа runtime, client price/quote, DB-backed dispatch/reservation/atomic settlement и invoice reconciliation. Нельзя использовать этот estimator как готовый биллинг. Цена cached input зафиксирована как reference, скидка не рассчитывается без подтверждённого cache usage.


## Девять клиентских адаптеров и завершение после восстановления окружения

Актуальная сводка: [GROQ_CLOSURE_RU](GROQ_CLOSURE_RU.md). Все9 импортных контрактов поддержаны отдельной веткой: общий валидатор reviewable suggestions, собственная версия методики и строгий отказ при смешении с html/rows/topic. Native-счётчики/факторы из текста AI не выводятся. Receipt проверяет фиксированную модель и при наличии ID envelope сохраняет только SHA256 ID для будущего сопоставления.

517 Chromium/HTTP/PDF checks PASS, включая9 услуг и EN/RU/UK/UA;436 unit/432 MySQL assertions, native1176+201 assertions PASS. 81 boundary assertion проверяет mixed inputs, пустые findings и подмену модели даже с пересчитанным payload hash. Часть старых меток scope в первоначальных логах унаследована от теста двух услуг; фактические9 услуг подтверждены names проверок и расширенным списком SERVICES.

Runtime loader проверяет ENV/private mount, owner/0400–0600/symlink/inode и не раскрывает ключ. 27 runtime/invoice assertions PASS. Canonical invoice matcher допускает исходный ID в invoice и hash ID в receipt, проверяет дубликаты/суммы/токены/пропуски, не подтверждает подлинность импортированных файлов. Реального invoice или usage export здесь нет; старые Actions без provider IDs нельзя достоверно сопоставить.

Автоматический runner/CLI работает только с physical disposable MySQL и fake injected transport;41 sandbox assertion и7 CLI assertions PASS. Уникальный dispatch claim, replay после удаления ключа, insufficient funds и отсутствие секрета до резерва проверены. Конфликт ledger намеренно вызвал ошибку settlement: обновления кошелька/операции откатились, резерв остался в REVIEW_REQUIRED. Отчёт сохраняется отдельной транзакцией раньше settlement — общей атомарности «отчёт+списание» нет. Это тестовый путь, а не live customer dispatcher.

Два независимых worker:10 race checks PASS на финальном коде; один вызов fake transport, один отчёт, один reserve/settlement, повтор без дополнительного debit. Новых real provider calls0. Рабочая среда временно стала unavailable; после восстановления код и старые логи сохранились, только прерванная race-проверка завершена. Начальные ошибки скобки тестового envelope и пути fixture исправлены без обхода защит.

Фактический runtime checker вернул GROQ_SECRET_NOT_CONFIGURED. GitHub Secret не скопирован/не извлекался. Production-вызовы и списания выключены. Настоящий runtime secret, аутентичная сверка invoice, полный смысл услуг/рекомендаций и production-dispatch остаются открытыми. [Инструкция](GROQ_RUNTIME_AND_RECONCILIATION_RU.md), [receipt](../verification/groq-client-completion-2026-11-11/receipt.json).


## Реальный ответ → клиентский preview в Actions

Run43015849243 наacfbedb:9EN/positive requests,9/9 технических PASS,5480reported tokens,0retries. Использован существующий GitHub Secret, не runtime worker. Новая цепочка применяет product GroqWorkbenchAdapter/Executor/View/Pdf к декодированным реальным ответам, не реконструированным по сохранённым findings. Девять уникальных provider IDs сохраняются только как hashes; response_sha256 относится к повторно сериализованному JSON. HTML проверен на наличие рекомендации и verification; PDF — генерация,prefix,size,hash. DB не использовалась; persistence,invoice,visualPDF и полная приёмка этим не подтверждаются.

Локально36 client assertions+625 quality assertions,9 synthetic Python→PHP client chains и34 Python unittest cases PASS. В Actions те же guards выполнены до секретного network step. Client metadata фиксированы, без raw envelopes/headers/keys. Checkpoints без client scope отклоняются; no_evidence продолжает только исходный validator, поскольку адаптер требует1–20facts. В новом запуске выбран толькоpositive. Старые81кейса не повторялись.

Просмотр всех9EN findings:CTR арифметика1/200=0.5% верна, но слово campaign вводит неподтверждённый контекст;content_gaps неясно указывает, чьё содержимое нужно менять;search_intent имеет слишком общий verification. Это3смысловых reservations, а не снятие требований или новая human-приёмка. [Summary](../verification/groq-live-clients-2026-11-11/summary.json),[semantic review](../verification/groq-live-clients-2026-11-11/semantic-review.json),[receipt](../verification/groq-live-clients-2026-11-11/receipt.json). Runtime key/invoice/production остаются прежними открытыми пунктами.


## Адресное устранение трёх замечаний: r3/r4/r5

Content_gaps теперь явно предлагает менять собственный контент,verification сравнивает own_topics/supplied_competitor_topics. Search_intent требует конкретно проверить query на buy. CTR проверяет formula/position1–10 без предположения о рекламной кампании;после нового обнаруженного совета о creatives/targeting усилен нейтральный совет сначала подтвердить source. Отдельно исправлен английский текст verification для RU/UK positives. Проверки находятся в scoped benchmark/Actions,не объявлены универсальным semantic validator клиентских импортов.

Форматирование полей Markdown и Unicode-дефисы/словесные эквиваленты диапазона принимаются с теми же полями и границами. Отсутствие формулы/position/границ или source по-прежнему отвергается. Два исторических R3 EN/RU метода не были сохранены старым failure-format:нельзя утверждать,что именно оформление вызвало их FAIL. Новый handler сохраняет sanitized finding при detail-rejection,без raw envelope/keys;offline selftest с фиктивным ключом подтвердил redaction.

Текущий набор **27/27PASS** —18 неизменённых r3 content_gaps/search_intent +7CTR-r4 +2CTR-r5 RU/UK positives.18непустых cases прошли client adapters/HTML/PDF generation;9empty только исходный validator. Это не один27-case run на одной версии,не DB persistence и не визуальная/PDF-UA приёмка. Общий81набор не повторялся.

История:run43023705414 дал18PASS и429на19-й попытке;после подтверждённой паузы204s run43024296621 выполнил9CTR (7PASS/2FAIL);r4 run43025375869:9PASS,но просмотр выявил2английских verification;адресные r5 RU43026422524 иUK43026433807 по1PASS. Все исходные результаты сохранены.39API attempts,38с usage/24327tokens,один429без usage;автоматических retries0. Платёжный счёт не сверялся,customer wallets не затрагивались,production выключен.

51quality detail assertions,36client,625quality,34Python unittest cases PASS;fake client chain и failure diagnostic PASS. Просмотр9актуальных positives подтвердил три конкретных исправления;фраза UA search_intent «покупкову намірність» остаётся редакторским замечанием. Полная смысловая/human-приёмка не присваивается. Для будущих real runs использовать небольшие пакеты и учитывать квоты,не слепые повторы после429.

[Summary](../verification/groq-detail-r3-2026-11-11/summary.json),[история](../verification/groq-detail-r3-2026-11-11/attempt-history.json),[semantic review](../verification/groq-detail-r3-2026-11-11/semantic-review.json),[receipt](../verification/groq-detail-r3-2026-11-11/receipt.json).
