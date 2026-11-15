# Groq: runtime, тестовый исполнитель и сверка

11 ноября 2026. Production-вызовы и клиентские списания выключены. Старый SandboxExecution предназначен для disposable MySQL. Новый постоянный исполнитель реализован под выключенными production-флагами; постоянный deployment-runtime ещё не принят; изолированный Actions-runtime подтверждён ниже.

## Runtime-секрет

Загрузчик `src/AI/GroqRuntimeSecret.php` поддерживает ровно один источник:

- `GROQ_API_KEY`, переданный процессу worker через защищённую конфигурацию окружения;
- `GROQ_API_KEY_FILE`, абсолютный путь к смонтированному приватному файлу вне `public/`.

Не задавать оба источника одновременно. Файл должен принадлежать UID процесса, иметь права0400 или0600 и не проходить через symlink. Проверяется совпадение inode/device открытого файла с проверенными метаданными. Значение не записывается в Git, отчёт или диагностику. Для ротации обновляют защищённый источник и проверяют новый процесс; старое значение не копируют в чат. GitHub Repository Secret автоматически в worker не передаётся; извлечь его через GitHub API нельзя.

```sh
php scripts/groq_runtime_check.php
```

Exit0 означает только корректную конфигурацию/формат, не успешную аутентификацию. Exit2 — отсутствие/ошибка конфигурации. Статус не раскрывает значение или путь. Последняя проверка постоянного локального worker (не Actions): **GROQ_SECRET_NOT_CONFIGURED**. [Наблюдение](../verification/groq-client-completion-2026-11-11/runtime-observed.json). Для постоянного deployment-процесса секрет ещё нужно безопасно предоставить отдельно; в runtime worker Actions ключ уже проверен реальными вызовами. Валидный ключ сам по себе production не включает.

## Автоматический тестовый проход

`GroqSandboxExecution` выполняет подготовку запроса, резерв тестового кошелька, единственный claim, внедрённый transport, валидацию ответа/usage, сохранение отчёта и атомарное изменение кошелька/ledger. CLI: `scripts/groq_sandbox_run.php` принимает один JSON-файл с `synthetic_fixture=true`, tenant/user/project, service/facts, request_key, lang, pricing, test_quote_cents и response_json. Полный проверенный пример строится в [CLI-тесте](../tests/integration/groq_sandbox_cli_20261111.php).

Защита одновременно требует `AIVISIORY_ENV=test`, `AIVISIORY_DISPOSABLE_DB=YES`, MySQL и фактическую БД `aivisiory_integration_test`. Переданный response_json используется как тестовый ответ, реального HTTP-вызова CLI не делает. Тесты создают фиктивный ключ самостоятельно; настоящий ключ им не нужен.

Повтор CHARGED возвращает существующий report_id даже после удаления runtime-ключа. Неопределённый результат удерживает резерв в REVIEW_REQUIRED; автоматического повтора или возврата нет. Ошибка settlement откатывает изменение кошелька и операции; сам отчёт мог быть сохранён раньше и сохраняется для разбора. **Сохранение отчёта и settlement — разные транзакции.** Это не доказательство единой транзакции «отчёт + списание» и не готовый production-dispatch.

## Сверка счёта

```sh
php scripts/groq_reconcile_invoice.php /private/receipts.json /private/invoice.json
```

Оба файла — канонические JSON-массивы, не PDF и не произвольная CSV-выгрузка. Пример синтетической строки счёта:

```json
[{"provider_request_id":"fixture-request","model":"openai/gpt-oss-120b","currency":"USD","prompt_tokens":100,"completion_tokens":10,"amount_micro_usd":21}]
```

В receipts вместо `provider_request_id` можно передать `request_id_sha256` (SHA256 исходного ID); остальные пять полей те же. Новые импорты сохраняют хеш ID, если он присутствует в исходном envelope. Старые Actions-отчёты без ID нельзя достоверно сопоставить по одной сумме/времени.

Проверяются дубликаты, модель/валюта, целые суммы/токены, отсутствующие строки и расхождения. Порядок ключей JSON не влияет на результат. Выход содержит хеши ID, не исходные ID. Exit0 — MATCHED_UNVERIFIED_INPUTS; exit2 — расхождение/пустой набор; exit1 — неподдержанный ввод. Совпадение импортов не подтверждает подлинность счёта, полноту периода или право на списание.

Для настоящей сверки нужны подлинный счёт/экспорт Groq, соответствующий полный usage-export с request IDs, одинаковые аккаунт и период, правила cache-discount, округлений и налогов. Такой счёт здесь не предоставлен. Адаптер реального формата выгрузки и сверка подлинности остаются открытыми. Расчёт по публичной ставке не заменяет счёт.

## Приёмка

Все9 адаптеров сохраняют импорт как unverified и отделяют его от native-расчётов. Проверены 517 Chromium/HTTP/PDF сценариев, 436 unit/432 MySQL assertions для адаптеров, 81 проверка границ, 27 runtime/invoice assertions, 41 sandbox assertion, 7 CLI assertions и10 race checks. Envelope, ключи и строки счёта в этих новых тестах синтетические. Production и полная смысловая приёмка этим не сертифицируются.

[Receipt этапа](../verification/groq-client-completion-2026-11-11/receipt.json).


## Постоянная очередь под выключенными флагами

`GroqJobService` использует миграции055 и056. При развёртывании сначала штатно проверить/применить миграции, затем обновить приложение. Синтетические проверки допустимы только одновременно с `AIVISIORY_ENV=test`, `AIVISIORY_DISPOSABLE_DB=YES`, `AIVISIORY_GROQ_TEST_MODE=YES` и фактической MySQL БД `aivisiory_integration_test`. Нельзя включать TEST_MODE в production. Внедрённый транспорт требует явного callback/fixture; тестовый режим не делает настоящие запросы.

Сервер читает `AIVISIORY_GROQ_CLIENT_PRICES_FILE` и `AIVISIORY_GROQ_PROVIDER_PRICES_FILE` (по умолчанию `.local/groq/client-prices.json` и `.local/groq/provider-prices.json`). Не принимать эти пути или цены от клиента. Файлы вне public, без symlink и без group/world-write, до64KiB. Клиентский формат — существующий FixedJobQuoteRegistry: `services.<service> = {verified:true,billing_model:"FIXED_PRICE",currency:"USD",client_price_cents:<integer>}`. Не устанавливать verified=true для неутверждённого тарифа. Provider pricing — строгий формат GroqUsageCost, актуальность до24ч; публичная оценка не подтверждает invoice. Consent использует отдельный HMAC-ключ, производный от приватного `AIVISIORY_RATE_SECRET` (минимум32символа).

API: POST существующего `/aivisiory/api/local-reports` с действующей сессией, CSRF, project_id, report_kind=service. Операции: `groq_action=job_quote` (+service,facts,request_key,lang), `job_confirm` (+job_id,confirmation_token), `job_status`/`job_cancel` (+job_id). Quote показывает цену и срок15минут; confirm допустим только после явного согласия пользователя с этим снимком. Цена и тестовые флаги из запроса отклоняются. Статус не возвращает token, input или provider envelope. Клиентская форма новых операций подключена к Analysis Workspace, но по умолчанию показывает выключенный запуск; старый интерфейс импорта не делает платных вызовов.

```sh
php scripts/groq_worker.php --once
php scripts/groq_worker.php --recover
php scripts/groq_worker.php --loop
```

При выключенных флагах CLI возвращает DISABLED до подключения к БД. Реальный путь требует одновременно `AIVISIORY_GROQ_PRODUCTION_DISPATCH=ENABLED`, `AIVISIORY_GROQ_CUSTOMER_BILLING=ENABLED` и отдельного разрешения Groq в центральной ExternalIntegrationPolicy. Последняя сейчас запрещает Groq: изменение env само по себе запуск не разрешает. Не менять эти защиты ради теста. Штатный scheduler/production supervisor не подключён.

В disposable-тесте можно передать `--fixture-response=/absolute/private/reply.json`: это полный синтетический envelope с уникальным provider ID; реального HTTP нет. Не использовать один ID для разных работ. Восстановление каждые5с в loop: незапущенное истёкшее задание отменяется, RUNNING старше300с переводится в REVIEW_REQUIRED. Предел восстановления50заданий за проход, максимум8активных/неразрешённых работ пользователя. REVIEW_REQUIRED удерживает резерв до отдельного разбора; прямой общий wallet reconcile для Groq заблокирован. Операторский waiver ниже освобождает резерв без клиентского списания.

Для нового пути отчёт + wallet/ledger + итог job действительно коммитятся вместе. Отметка INJECTED_TEST сохраняется в синтетических отчётах; invoice_verified=false. SUCCEEDED означает завершение выполнения и структурной проверки, не полную смысловую приёмку или подтверждённую истинность входов. [Текущий scope и остаток](GROQ_CLOSURE_RU.md).


## Операторский разбор и supervisor (production выключен)

В `admin/jobs` ссылка на `/aivisiory/admin/groq-review`. Owner/operator с активной2FA-сессией расследует инцидент, сохраняет доказательства вне public и вводит SHA256, причину NO_DELIVERABLE/CUSTOMER_PROTECTION и обязательное признание возможных расходов Groq. Поддержан только отказ от клиентского списания без отчёта: job CANCELLED, финансовая reconciliation с charged_cents=0, полный резерв возвращается, аудит коммитится в одной транзакции. Повтор с теми же оператором/доказательствами/причиной не возвращает деньги дважды; конфликт отклоняется. Не принимать hash за подтверждение подлинности документов. Не отмечать счёт Groq оплаченным/возвращённым: provider_outcome=UNCONFIRMED. Waiver не запускает повторный запрос и не разрешает дебет.

Существующий `php scripts/queue_health.php` теперь учитывает Groq stale RUNNING, REVIEW_REQUIRED и возраст QUEUED. Старый scheduler health-task пишет через AlertSpool очищенные локальные QUEUE_ATTENTION/QUEUE_RECOVERED. Возраст backlog>900с даёт attention. Команды не устраняют инцидент автоматически; автоматическая внешняя доставка алертов не настроена.

Шаблон `infra/systemd/aivisiory-groq-worker.service` предназначен для Linux deployment: код `/opt/aivisiory`, PHP `/usr/bin/php`, user/group www-data, private EnvironmentFile `/etc/aivisiory/groq-worker.env`, `.local` для записи. До установки проверить эти пути, пользователя, наличие PHP/PDO/cURL/CA, доступ к БД и нагрузочные лимиты: MemoryHigh384MiB/MemoryMax512MiB,1CPU/32tasks (включая parent+child;PHPheap256MiB отдельно). Шаблон не установлен и не включён.

EnvironmentFile хранится вне Git и public, owner root, права0600; содержит runtime paths/DB-конфигурацию/приватный AIVISIORY_RATE_SECRET. GROQ_API_KEY_FILE указывает на отдельный файл, принадлежащий www-data с0400 или0600; root-owned0400 worker читать не сможет. Значения вводятся через защищённую конфигурацию хоста, не чат. Не задавать ENV-ключ одновременно с FILE. GitHub Repository Secret оттуда извлечь нельзя. Не включать production flags или TEST_MODE в production ради проверки unit. Перед реальным включением нужны реальный тариф, runtime-authentication, финансовая/смысловая/эксплуатационная приёмка и отдельное разрешение.

Невключённый unit, синтетические HTTP-тесты, SIGKILL отдельного PHP-процесса и локальные алерты не доказывают отказоустойчивость production MySQL/сети/контейнеров или полноценную delivery-chain уведомлений.

## Настоящий worker в Actions — 12 ноября 2026

Имеющийся GitHub Secret теперь проверен непосредственно процессом приложения,а не только Python-preview: GroqJobService::executeAcceptance использует фиксированный HTTPS transport, очередь и сохранение в disposable MySQL. Для режима одновременно нужны GITHUB_ACTIONS=true,этот repository,explicit acceptance authorization,test/disposable flags и фактическая БД aivisiory_integration_test. Обычная ExternalIntegrationPolicy для production не менялась.

В Actions → Groq manual quality вручную включают authorize_requests и worker_acceptance. service=all означает максимум9EN-positive requests,не полный benchmark. continue_quality_failures разрешает только продолжение разных случаев после semantic FAIL;HTTP/transport failures останавливают проход,автоматических retries нет. GROQ_API_KEY передаётся только реальному acceptance-step. В этом режиме нельзя выбирать review_findings;это фильтр старого benchmark.

Checkpoint в config/groq_worker_acceptance_checkpoint_20261112.json связывает saved source reports,request hashes и oracle/validator hashes. Его итоговый набор содержит9подтверждённых случаев;неизменённые запросы повторно не вызываются. При0новых вызовов статус REUSED_PASS и authenticated=false:ключ заново не проверялся. После изменения провайдера/модели/критериев старое доказательство нельзя считать новой приёмкой.

Реальный финальный run43174339581:3новых PASS и6reused. Совокупно9positive EN PASS,но не полный смысл/все языки/все контрпримеры. Во всём новом пакете24вызова и13718reported tokens;reference cost3670microUSD не является выставленным счётом. [Полный scope/остаток](GROQ_CLOSURE_RU.md),[receipt](../verification/groq-worker-live-2026-11-11/receipt.json).

Настройка ключа в Actions worker не переносит его в постоянный deployment-процесс. API key chat-completions не заменяет подлинный invoice и независимую выгрузку кабинета. Пустой config/verified_fixed_prices.json и тестовые20центов нельзя считать утверждённым коммерческим тарифом. Production и реальные customer debits остаются выключенными.

Отмена принадлежащего пользователю QUOTED/QUEUED задания не требует включённого dispatch: отключение запуска не должно запирать незапущенный резерв. Проверки scope/ACL/CSRF и запрет отмены RUNNING/REVIEW_REQUIRED сохраняются.
