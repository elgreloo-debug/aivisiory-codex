# Очереди и бюджеты worker

Локальный пакет завершён 15 ноября 2026; начат 13 ноября. [Критерии](../config/project_queue_resource_stage_20261115.json), [доказательства](../verification/project-queues-resources-2026-11-13/receipt.json). Production не запускался.

## Очереди

При `AIVISIORY_PILOT_LIMITS=YES` допускается суммарно не более **2 ожидающих и1 активного задания на проект во всех трёх очередях offline + SEO + Groq**, включая разных пользователей. Offline ожидание — VALIDATED, SEO — queued, Groq — QUEUED; активные — RUNNING/running, а Groq REVIEW_REQUIRED также удерживает слот. При выключенном флаге сохранена прежняя политика. [Текущие доказательства](../verification/shared-queue-budget-2026-11-15/receipt.json).

Offline: `VALIDATED` означает ожидание, `RUNNING` — выполнение. Проверки стоят в enqueue/claim, подготовке из отчёта, переходах репозитория и финансовом запуске. Превышение не продвигает задание и не начинает финансовую операцию; отказ постановки из отчёта не создаёт job. Отмена освобождает место. Batch-worker обозначает нехватку места как `SKIPPED_PROJECT_LIMIT`, а не как неуспешный анализ или финансовую сверку. CREATED-записи без входа в очередь не считаются ожидающим выполнением.

SEO: новая постановка проверяет предел, повтор того же активного URL возвращает прежний job без расходования квоты. Отказ откатывает все rate counters. Claim пропускает проекты с running-job; другой проект продолжает работу. Retry не переполняет очередь: при двух ожидающих заданиях текущая неудачная попытка завершается `PILOT_RETRY_QUEUE_FULL`.

Истёкшая SEO lease **не доказывает остановку**. В pilot-режиме она не вызывает автоматический повтор running-job или освобождение слота. Штатный parent после подтверждённого выхода своего child может оградить только его worker token. Старые неопределённые процессы требуют проверки оператором; не меняйте статус только ради освобождения очереди.

Границы сериализованы MySQL named locks перед транзакцией, ключ включает БД и проект. Все writers/claimers должны иметь одинаковый pilot-флаг и работать с одной MySQL primary. Смешанное развертывание YES/NO обходит политику. При NO/отсутствующем флаге прежнее поведение сохранено.

## Ограниченные процессы

Штатные CLI при pilot-флаге используют отдельный PHP child с heap limit **256 MiB**:

| Worker | Таймер parent | Дополнительное поведение |
|---|---:|---|
| Offline | прежний default 60 s, явный запрос не выше 300 s | резерв сверяется после подтверждённого выхода; committed success сохраняется |
| SEO | 120 s | меньше lease 180 s; parent ограждает только свой остановленный token |
| Groq | 300 s на один child | daemon запускает bounded `--once`; неопределённый запрос не отправляется повторно |
| Local monitor | 300 s | tick транзакционный, уведомления только локальные; timeout не считается успехом |

SIGTERM имеет короткий grace, затем применяется SIGKILL; при неподтверждённой остановке сохраняется ручной разбор. Это контроль прямого child, не гарантия остановки process group или обработки на стороне провайдера. CLI `--bounded-child` — внутренняя граница, вручную её не используйте. Произвольные server-owned тестовые команды задают собственную memory policy.

## Профиль контейнера — подготовлен, не применён

[Compose overlay](../infra/compose.worker-budgets.yml) дополняет `infra/compose.cloud.yml`:

- memory 512 MiB, memory+swap 512 MiB: запас на PHP parent, child и native allocations; это не обещание общего RSS 256 MiB;
- CPU quota 1, PID limit 32;
- read-only root и исходники;
- tmpfs `/tmp` 16 MiB, nosuid/nodev/noexec;
- Docker json-file `1m` × 2 файла;
- cap_drop ALL, no-new-privileges;
- одинаковый pilot-флаг web/runner, mock/destructive test modes выключены, worker использует обычную тестовую DB-роль вместо admin;
- Groq production dispatch и customer billing явно выключены.

Профиль относится к локальной тестовой конфигурации; он не является production environment/secret/role acceptance. [Systemd-шаблон Groq](../infra/systemd/aivisiory-groq-worker.service) согласован: MemoryHigh 384 MiB, MemoryMax 512 MiB, CPUQuota 100%, TasksMax 32; unit не установлен/не включён.

Проверка конфигурации без вывода секретов:

```bash
python3 tests/validate_worker_budget_compose_20261113.py
```

Для повторного прогона проверки нужен новый verification-каталог: сохранённые результаты не перезаписываются. Применение требует проверки существующего Compose project/network, прав БД и ключей, единообразия флагов и достаточного места. **Не выполнять `up --force-recreate` над существующими данными ради этого профиля.** В текущем VFS-окружении для полного нового PHP-контейнера недостаточно диска; рабочие контейнеры не пересоздавались.

## Что подтверждено

6 целевых PHP-профилей: межпроцессные гонки разных пользователей, все offline entry points, SEO retry/fencing/progress, реальные Groq(fake transport)/SEO(empty)/monitor(empty) parent-child CLI, финансовые отказы, режим NO и прежние input/batch контракты. 44 HTTP/Chromium проверки EN/RU/UA: понятный offline quota error, отмена и повтор, cleanup.

21 изолированная Docker-проверка: kernel memory.max 512 MiB, cpu.max 1 CPU, pids.max 32, отказ записи в root, фактический tmpfs 16 MiB, CPU accounting и реальный cgroup OOM при выделении 768 MiB (exit137/OOMKilled). Из-за недостатка диска использован маленький локальный static test probe из существующего compiler, без скачиваний и копирования PHP-образа. Это тестовая оснастка, не новая зависимость продукта. Контейнеры — без сети, mounts, credentials и БД; собственные probe-контейнеры и образ удалены. После resume cgroup-проверка повторена, старое доказательство сохранено.

Не подтверждены: применение профиля к приложению/production, промышленная нагрузка общего межочередного счётчика, end-to-end recovery приложения при cgroup OOM, квоты физических DB/backup volumes и всего Docker-диска, длительная нагрузка, настоящие внешние запросы и остановка удалённого провайдера. Эти задачи не закрываются локальными probes.


Уточнение15ноября: профиль затем применён к изолированным реальным application-worker drills; подтверждены whole-container SIGKILL/OOM и финансовая сохранность с операторским confirmed-stop recovery. [Протокол и ограничения](WORKER_CRASH_RECOVERY_RU.md). Это не постоянный production rollout всех worker.

## Общий межочередной бюджет — локальное обновление15ноября

ProjectQueueLimits использует единый именованный mutex на схему MySQL, полученный до начала транзакции. Это устраняет гонки между разными типами очередей и устаревший snapshot. Блокировка удерживается только в короткой транзакции допуска/claim; ожидание до5сек. Provider I/O, анализ и выполнение задания проходят без неё. Это сериализует допуск разных проектов, но не их работу; не заявляется production throughput/fairness.

Счётчик учитывает три таблицы. Требуются все актуальные миграции очередей и единообразный pilot-флаг у web и всех writer/claimers. SEO/Groq candidate selection пропускает проекты с активной работой в другой очереди. Offline repository и платный start используют тот же gate. Подтверждённое завершение освобождает слот; REVIEW_REQUIRED не освобождается автоматически. Новый отказ Groq происходит до резервирования, сохранены прежние error codes и понятные сообщения EN/RU/UA.

Безопасный rollout: остановить приём новых queued заданий и claimers, обновить все три writer/claimer пути вместе, проверить схему/роли и единообразие флага, затем возобновить обработку. Старые и новые lock namespaces нельзя смешивать при включённом pilot-флаге. Пакет не включал флаг глобально,production,API или списания.

Проверено15 PHP-профилей,включая смешанные гонки6 admissions/3 пары claims,двух пользователей,financial rollback/replay,review hold,прогресс другого проекта,disabled policy иsynthetic paid workflow batch2. Chromium/HTTP:42 Groq+44 offline. Собственные fixtures/деньги/конфигурации очищены. Первые падения относились к старому имени mutex в тесте и ошибочному предположению о повторном offline enqueue; они исправлены без изменения старого enqueue-контракта.

Это предел только для зарегистрированных queued состояний. Он не ограничивает synchronous HTTP-анализы, все CREATED/QUOTED записи,CPU/RSS/диск/кластер и длительность исполнения. Перед крупными архивами нужны workload/EXPLAIN review и составные индексы project_id+status/state при подтверждённой необходимости. Эта performance-приёмка не объявлена завершённой;полные0/35,0/349 иNO_GO сохранены.

## Индексы общего счётчика — миграция057

В локальной disposable БД применена057_shared_queue_budget_indexes.sql: offline(project_id,status),SEO(project_id,status),Groq(project_id,state). Новые индексы покрывают счётчик без чтения JSON и перебора архивных строк проекта. Старые migration hashes не менялись,51 миграция применена,INTEGRITY_VERIFIED. Реальные очереди были пусты перед DDL; пользовательские строки не удалялись. Production/pilot-флаг этим не включается.

Профиль:150000 синтетических строк в connection-local TEMPORARY LIKE-копиях актуальных схем. Взята настоящая countSql из ProjectQueueLimits; заменены только имена таблиц,предикаты сохранены.50k строк/таблицу,90% архивных строк целевого проекта,10% состояний других проектов. После индексирования отдельные положительные probes подтверждают queued3/active4,включаяREVIEW_REQUIRED.64 проверки PASS.

Для10 запросов:queued Handler reads500030→30,active500040→40. В этом локальном прогоне время358.0→1.06мс и350.0→1.01мс соответственно. EXPLAIN/ANALYZE подтверждают все три новых covering index. Это query-level/cache-dependent измерение,не ускорение всего сервиса или production SLA. Главный итоговый профиль: [archive-r3](../verification/shared-queue-index-2026-11-15/archive-r3.json).

Оснастка повторяема после057: новые индексы снимаются только во временных копиях; прежний неявный offline FK-индекс там восстанавливается для честного baseline. InnoDB может заменить его составным в реальной таблице. Временные таблицы удаляются в finally/при закрытии соединения; исходные таблицы не подменяются. Первый smoke выявил запрет MySQL одинакового имени LIKE-источника/копии; исправлено на уникальные временные имена. Промежуточныйr2 baseline был уточнён из-за замены FK-индекса;он не является итоговым сравнением.

После локальной DDL прошли6 адресных PHP-профилей: смешанные гонки,project gates,Groq atomic finance/races иmigration CLI/splitter. Одна encrypted backup обновлена:новая копия проверена до удаления предыдущей,keep1;новыйrestore этим не подтверждён. [Receipt](../verification/shared-queue-index-2026-11-15/receipt.json).

Для другого окружения057 выполняется штатным migrate CLI после проверки хешей,backup,размеров таблиц/свободного места ивыбора окна DDL. Индексы можно оставить при откате кода;автоматически удалять их не нужно. Общая производительность candidate selection,много проектов/lock contention,длительность очереди иhost/cluster CPU/RSS/disk остаются отдельной приёмкой.

## Выбор после занятого префикса и конкуренция mutex

Запросы pilot-выбора SEO/Groq вынесены в ProjectQueueLimits::candidateSql, чтобы тестировать SQL приложения. При active cap1 eligibility использует три NOT EXISTS: достаточно отсутствия активного задания в каждом источнике. Списки состояний едины с countSql;полный SQL queued/active счётчика остался побайтно прежним. Groq REVIEW_REQUIRED учитывается;окончательный допуск/claim по-прежнему проверяется под mutex. Default/off не менялся.

Профиль:500 занятых проектов с источниками offline RUNNING,SEO running,Groq RUNNING/REVIEW_REQUIRED иодин свободный вконце. SEO/Groq выбирают свободный хвост,возвращают IDLE когда заняты все,после подтверждённого terminal снова находят тот же хвост. Только собственные disposable fixtures;Groq snapshot stubs используются для SELECT иникогда не передаются исполнителю.63 проверки PASS. [Итоговый профиль](../verification/queue-selection-contention-2026-11-15/optimized-profile.json).

Для10 выборок logical reads:SEO31720→26770,Groq30050→25100. Локальное время30.13→15.18мс и25.44→11.74мс соответственно;cache/нагрузка влияют на время,это не скорость всего приложения. Базовый SQL/patch ихеши сохранены; [сравнение](../verification/queue-selection-contention-2026-11-15/comparison.json). [Parity](../verification/queue-selection-contention-2026-11-15/sql-parity-guards.json) позволяет повторно использовать только прежний архивный профиль самого счётчика;новый фильтр кандидатов проверен отдельно.

Восемь независимых DB-клиентов разных проектов/очередей одновременно получают общий gate. Каждый намеренно держит критическую секцию20мс. Интервалы Linux monotonic не пересеклись,ошибок нет;максимальное ожидание≈155мс именно вэтом искусственном профиле,не production latency/SLA. После завершения gate повторно доступен. Подтверждена сериализация коротких транзакций,не справедливость распределения и не throughput длительных реальных задач.

7 регрессионных PHP-профилей PASS:смешанные бюджеты/гонки,175 проверок Groq atomic finance,отказы/rollback/review/прогресс другого проекта иpreflight.7SQL parity/guard checks PASS. Собственные проекты/задания/URL удалены,DB/operationsREADY,очереди пусты;pilot/production/billing глобальноoff. [Receipt](../verification/queue-selection-contention-2026-11-15/receipt.json). Полные0/35,0/349 иNO_GO не изменены.

Следующий отдельный P0:допуск одновременных синхронных HTTP-анализов. Текущий budget покрывает зарегистрированные очереди,не все synchronous вызовы;host/cluster CPU/RSS/disk,длительнаянагрузка иproduction rollout также остаются открытыми.

## Синхронный HTTP admission — отдельный opt-in предел

При pilotYES SynchronousAnalysisGate допускает один новый синхронный запрос на проект в `/api/local-reports`: POST local,page_set,обычный service иGroq response import. Проверяются identity/CSRF ичленство до busy-ответа. Не допускается захват внутри транзакции или повторный захват той же PDO-сессией. Неблокирующий GET_LOCK возвращает429/SYNCHRONOUS_ANALYSIS_BUSY с Retry-After1 ипонятным сообщением EN/RU/UA;service UI показывает сообщение,alert/focus иоставляет возможность повтора.

Допуск удерживается одной непостоянной PDO-сессией до finally. Нормальный ответ иошибка освобождают его;kill процесса/закрытие соединения также освобождает MySQL lock. Во время pilot-запроса PHP session записывается/закрывается после CSRF доанализа,поэтому другой HTTP-запрос с тем же cookie может получить busy иличитать отчёт,а не ждать session lock. При выключенном флаге прежний режим сохранён.

GET чтение/экспорт,monitor controls иGroq prepare/job_quote/job_confirm/job_status/job_cancel не занимают этот admission-слот. Их обычная авторизация,бизнес-правила иDB-locks сохраняются;это не обещание отсутствия любого ожидания. Формат отчётов,цены,резервирование ипроизводственные вызовы не менялись.

Фактическая проверка:два настоящих PHP HTTP-сервера,одна сессия,первый POST удерживается DB-барьером внутри Store. Второй сервер быстро возвращает429;GET иprepare доступны,ошибочныйCSRF403 проверяется раньше допуска. Проверены local/page_set/import busy,успех/replay local иpage_set,однократное service сохранение иsame-key повтор,422/finally release,EN/RU/UK/UA UI/error/focus.40 checks PASS. Отдельный Groq HTTP профиль42 иlegacy-off113 PASS;всего195 HTTP/Chromium checks.

33 новых PHP guard checks:cross-user immediate busy,tenant/revocation,другой проект науровнеgate,caller transaction,reentrant rejection,off mode,kill/reacquire исловари.9 уникальных целевых PHP-профилей PASS сзависимостями,включая Store ACL/replay иGroq atomic finance. Первый browser probe не имел proxy bypass локального DockerIP;исправлена оснастка,fixtures очищены. [Receipt](../verification/synchronous-analysis-gate-2026-11-15/receipt.json).

Это **отдельный** sync-предел,не объединённый с offline/SEO/Groq:один sync иодна queued работа могут выполняться одновременно. Не охвачены GET PDF/CSV/compare,другие HTTP endpoints,входной parse доauth/admission,CLI иhost/cluster CPU/RSS/deadline. При потере DB-соединения lock не является доказательством остановки всего CPU-кода. Применение требует единого флага иMySQL backend у web-процессов. Флаг глобальноoff,production/billingoff;полные0/35,0/349 иNO_GO сохранены. Следующий отдельный P0 — тяжёлые GET export/compare исуммарный sync+queue бюджет.

## Продолжение: тяжёлые GET,15 ноября2026

Текущий gate дополнительно охватывает GET service report PDF/CSV, service comparison JSON/PDF иpage_set PDF. Precedence совпадает сAPI:groq_action/monitor_action обрабатываются раньше export/compare;простое чтение/списки исключены. Все защищённые запросы делят прежний sync1/project,ACL проверяется раньшеbusy. Исторические исключения GET выше относятся кпредыдущему этапу.

При прямой браузерной навигации(Sec-Fetch-Mode:navigate) busy429 — HTML EN/RU/UK/UA сmain/h1,без внутренних кодов,отраженияURL,attachment илиавторетрайцикла. Fetch/API сохраняетJSON,Retry-After1 иno-store. Сообщения теперь явно называют анализ,экспорт исравнение. PageSetPdf исправлен:явно подключён PageSetText;реальныйHTTPexport доисправления падал.

47PHPguards+5зависимыхPHP-профилей PASS.65HTTP/Chromium checks:реальные2PHPservers/onecookie/DBbarrier,отказтяжёлымGET приPOST,обычныеreads,локали,валидныеservicePDF/CSV/page_setPDF,JSON/PDFcomparison,ошибочныйcomparison422 иrelease. Раннийнеуспешныйпрогон сохранён,авторитетныйhttp-r3. [Receipt](../verification/heavy-get-admission-2026-11-15/receipt.json). OwncleanupPASS;DB/operationsREADY,queues empty. Флагглобальноoff;production/billingoff.

Остаётся независимостьsync отdurablequeues:одинsync иодинworker могутработатьодновременно. Другиеroutes/CLI,host/clusterCPU/RSS/disk/deadline иостановкаCPUприDBloss не приняты. Это локальныйэтап4/4,а не полные35/349;NO_GO сохраняется.

## Общий активный бюджет HTTP и worker — 15 ноября 2026

Текущий этап заменяет прежнюю независимость sync и durable очередей. При `AIVISIORY_PILOT_LIMITS=YES` проект получает **один общий активный слот**: защищённый синхронный анализ/экспорт/сравнение либо offline RUNNING, SEO running, Groq RUNNING/REVIEW_REQUIRED. Лимит двух ожидающих заданий сохранён; занятый HTTP-слот не запрещает постановку в очередь.

HTTP после ACL захватывает существующий короткий schema mutex, открывает транзакцию, проверяет активные очереди и sync lock, захватывает свой connection lock, завершает транзакцию и освобождает mutex. Работа выполняется вне mutex и транзакции допуска. Worker проверяет sync lock под тем же mutex; SEO/Groq SQL selection пропускает занятые HTTP-проекты, сохраняя возможность выбора другого проекта. Реентрантный захват и caller transaction отклоняются. При busy HTTP сохраняет429/Retry-After1; ожидание короткого общего mutex ограничено существующими5секундами. Это уже не обещание нулевого ожидания всего admission.

Проверено: шесть реальных гонок sync против трёх очередей с двумя порядками старта; sync-процесс удерживает lock до получения обоих исходов. Детерминированно проверены offline refusal/retry, активные worker→HTTP busy, выбор другого проекта, REVIEW hold, резерв без запуска операции/transport, disabled policy. Финальный shared профиль100 checks; всего9 PHP-профилей PASS. HTTP72, Groq UI42, offline UI44 — **158 PASS**, собственные fixtures очищены. Первый расширенный race probe имел broken-pipe notices в тестовом протоколе; исправлена отправка RELEASE только удерживающему sync-child, финальный профиль без notices.

Старый `tests/integration/seo_queue_mysql_v81.php` защищённо отказался запускаться: требует отдельную пустую БД, `AIV_TEST_ALLOW_DESTRUCTIVE=YES` и удаляет таблицы. В отчёте runner это FAIL с выводом SKIP/exit2, а не ошибка текущего продукта. Флаг не включён, таблицы не удалялись. Текущие реальные SEO claim/selection проверены shared и project queue integration profiles. [Receipt](../verification/combined-work-budget-2026-11-15/receipt.json).

Rollout: остановить приём новой работы, дождаться завершения/разобрать неопределённые операции, обновить и перезапустить **все** web/worker процессы, проверить единую MySQL schema и единый pilot-флаг, затем выполнить admission smoke в выбранном deployment. Не смешивать старый HTTP gate и новый worker. Флаг в этом окружении глобально не включён; production и списания выключены. Откат требует такого же drain/restart; возвращение старого кода отменяет общий sync+queue предел.

Ограничения: один общий MySQL backend и согласованная конфигурация; это не host/cluster CPU/RSS/диск/deadline и не гарантия fairness. Потеря DB connection освобождает sync lock, но не доказывает остановку CPU. Другие HTTP endpoints/CLI и максимальная длительная нагрузка остаются. Полная приёмка0/35 и0/349, NO_GO.

## Offline supervisor: потеря родительского DB-соединения — 15 ноября 2026

`JobSupervisor` теперь запоминает ID своего соединения до claim и наблюдает за ним, пока работает child. Проверка выполняется отдельным доверенным CLI-процессом `scripts/probe_mysql_connection.php`: только read-only проверка собственного MySQL account/schema/connection ID через PROCESSLIST, без прав PROCESS, без вывода credentials и внутренних исключений. Проверка не использует сломанный PDO родителя. Отдельный `ProcessDeadline` ограничивает probe двумя секундами; следующая проверка — через секунду после завершения предыдущей. Это дополнительная стоимость запуска PHP/подключения к MySQL, а не бесплатный heartbeat.

`ProcessDeadline::run` получил необязательный доверенный bounded health callback; прежние callers без callback сохраняют свой deadline. Отказ/исключение probe запускает TERM, затем существующую эскалацию KILL и проверку остановки. Монотонное время обновляется после probe; никаких неограниченных сетевых запросов в основном watchdog нет. Общая задержка включает probe и grace/подтверждение остановки; это не жёсткий контейнерный SLA.

При отказе probe supervisor возвращает `RUNNING`, `MANUAL_REVIEW`, `DEPENDENCY_UNAVAILABLE` и фактический `stop_confirmed`. Не переподключается для автоматического изменения статуса/settlement, не повторяет работу и не освобождает резерв. Даже подтверждённая остановка не доказывает отсутствие ранее закоммиченного результата; операторская сверка должна учитывать фактическое состояние. Guard действует в этих supervisor-путях и при выключенном pilot-флаге; production dispatch/списания не включены. При deployment обновлять JobSupervisor, ProcessDeadline и probe script одним согласованным комплектом, перезапуская долгоживущие процессы; смешанную версию не считать защищённой.

Доказательства:11 process-health checks,6 реальных MySQL loss/deadline checks,111 queue-fault checks,21 heap/limits checks иещё2 существующих профиля — всего6 PHP-профилей; отдельный DEMO paid workflow47 assertions сpilotYES/batch2. Разорвано только собственное временное соединение supervisor через KILL CONNECTION; общий MySQL/контейнер не останавливался. Резерв125 fixture cents сохраняется, операция RUNNING не списывается, recovery требует review; только явное подтверждение остановки в тестовой сверке разрешает release. Финальные профили без stderr/warnings. Ранние ошибки тестового helper `dl` и отсутствующего поля audit сохранены; исправлены через отдельный helper и прямую проверку reserved_cents, ожидания не ослаблялись. [Receipt](../verification/offline-db-loss-2026-11-15/receipt.json).

Границы: это наблюдение **родительского** соединения, не child PDO при живом родителе; Groq/SEO/синхронный HTTP этим guard не покрыты. PROCESSLIST должен разрешать чтение соединений собственного account; иначе fail closed/manual review. Не доказаны stop всего дерева процессов, сбой узла/сети/контейнера, host/cluster CPU/RSS/диск и жёсткий deadline. DB/operations READY, очереди пусты; полные0/35,0/349 иNO_GO сохраняются. Следующий P0: guard остальных исполнителей/HTTP с учётом различия parent и child connection, затем контейнерные пределы и изолированные сбои.

## Offline child PDO при живом parent — 15 ноября 2026

Штатный `JobSupervisor::run` теперь запускает `run_claimed_job.php` с доверенным `--report-connection`. Child до чтения входа/вычисления сообщает первым stdout-сообщением `AIVISIORY_CHILD_DB <id>`. Supervisor принимает только строгий формат в начале ограниченного stdout; на получение сообщения даётся3секунды после claim, не включая ожидание mutex. Нет сообщения — fail closed/остановка/manual review. Старый запуск script безфлага сохранён длясовместимости, но сам по себе без supervisor не получает этот guard. Доверенные custom commands поумолчанию сохраняют parent-only guard; наблюдение child включается явным серверным bool, не HTTP-параметром.

Один прежний bounded probe проверяет оба connection ID собственного account/schema; дополнительных probe-процессов на проверку не добавлено, появился второй readonly SQL check. Внешние API/новые привилегии не нужны. При потере child PDO, даже если parent здоров, child останавливается, durable RUNNING и финансовый резерв остаются для сверки. В результате только диагностический bool `child_connection_reported`, не ID илисекрет.

Учтена гонка: завершившийся child нормально закрывает PDO. Если отказ probe совпал с уже подтверждённым завершением процесса, оно обрабатывается как завершение, а не искусственный dependency failure; committed result не перезаписывается. Финальные stdout/stderr при этом дочитываются до прежнего лимита64KiB каждый. Монотонное время после bounded probe сохраняется. Обновлять supervisor/deadline/probe/run_claimed_job согласованным комплектом, перезапуская долгоживущие процессы; не смешивать версии.

6 PHP-профилей PASS:12 health/race checks,10 реальных parent/child DB-loss/deadline/handshake checks,111 queue faults,21 heap/limits и2контракта. Финансовый DEMO профиль52 assertions сpilotYES/batch2: собственные parent иchild connections, резерв125 cents не списывается/не освобождается автоматически; явная тестовая reconciliation после подтверждения stop разрешает release. Штатный реальный run_claimed_job иdrain также проходят. После финального исправления дочитывания вывода повторены только3 затронутых process/limits профиля; финансовыйкод не менялся. Браузеры,массовыйPDF иимпорты не повторялись. [Receipt](../verification/offline-child-db-2026-11-15/receipt.json).

Проверки относятся к disposable connections, не общему отказу MySQL/сети/узла. Остались Groq/SEO/monitor/синхронныйHTTP, прямые unsupervised пути, stop дерева процессов иhost/containerCPU/RSS/диск/deadline. Probe interval/grace не являются SLA. DB/operationsREADY,очереди пусты; production/billing/pilotoff,полные0/35,0/349 иNO_GO.

## Groq/SEO/monitor bounded CLI: child DB guard — 15 ноября 2026

При pilotYES штатные bounded parent-пути `groq_worker.php`, `seo_worker.php`, `service_monitor_worker_v276.php` используют общий `ChildConnectionGuard`. Child сообщает собственный MySQL connection ID сразу после connect, до claim/recover/tick; parent принимает строгий начальный протокол, grace3s. Один bounded readonly probe проверяет соединение за2s, следующая проверка через1s после завершения предыдущей. Используется существующий ProcessDeadline с проверенной гонкой завершения; credentials/ID не передаются в бизнес-результат.

Родитель удаляет только первое валидное служебное сообщение, сохраняя прежний stdout/JSON. При guard failure Groq завершает запуск с требованием review, не продолжает --loop и не пересылает запрос автоматически. SEO требует review, не вызывает автоматический stoppedWorker/reset на этом пути. Monitor завершает запуск с ошибкой, не изображает успешный tick. Durable неопределённые операции и резерв не освобождаются этим механизмом. Default-off/disabled и CLI options сохраняются; production/customer billing не включены.

Проверено8 PHP-профилей: общий guard11 checks с разрывом только собственной disposable child connection, здоровым JSON worker и missing/malformed handshake; реальные bounded CLI Groq/SEO/monitor8 assertions (Groq injected response и точное synthetic settlement), CLI disabled/options7, Groq core175, Groq queue22, project queue47, process health12 иheap limits21. Общий fault-тест доказывает механизм остановки; реальные wrapper happy paths и финансовые зависимости проверены отдельно. Это не три отдельных provider-outage испытания и не реальные вызовы Groq. [Receipt](../verification/cli-worker-db-guard-2026-11-15/receipt.json).

Rollout: обновить ChildConnectionGuard, worker scripts и актуальные ProcessDeadline/probe согласованным комплектом, перезапустить все долгоживущие процессы и проверить единый pilot-флаг/MySQL account/schema. При глобальном flagNO старые direct/unbounded пути не получают этот guard; самостоятельный --bounded-child без parent также не означает supervision. PROCESSLIST должен разрешать чтение собственных соединений, иначе fail closed.

Остаток: synchronous HTTP, unsupervised/direct execution, реальные provider uncertainty/quotas, stop process tree, host/container CPU/RSS/диск/deadline и отказ узла/сети/контейнера. DB/operationsREADY,очереди пусты; флаг глобальноoff,production/billingoff. Локальныйэтап4/4 не меняет полные0/35,0/349 иNO_GO.

## Web budget и реальная готовность Apache — 16 ноября 2026

В подготовленном overlay `infra/compose.worker-budgets.yml` web получил кандидата лимитов: RAM и RAM+swap512MiB, CPU1, pids64, json-file logs1MiB×2. Явно выключены Groq dispatch/customer billing/test mode, mock workflow выключен; runner policy сохранена. Это конфигурация для приёмки, не применение к действующим контейнерам. Web healthcheck теперь требует одновременно CLI DB_READY и успешный HTTP GET локальной страницы login с max-time5; прежний root CLI probe мог быть здоров при неработающем Apache.

Обнаружен реальный HTTP500: www-data не читал `src/ConnectionRetry.php`, получивший0600. CLI другого пользователя этого не обнаруживал. Read-only инвентаризация src/public нашла32 PHP/JS с такой проблемой. Перед изменением каждый файл проверен на побайтовое совпадение с HEAD и признаки приватных ключей; исправлены только эти32 исходника до0644. Содержимое не менялось. Массовый chmod, включавший config/scripts, был отклонён автоматической проверкой и не выполнен; разрешённая узкая альтернатива не затрагивала config, .local, ключи, backup или данные.

Git не хранит различие0600/0644, поэтому исправление режима не является переносимой Git-правкой. Обязательный read-only preflight: `python3 scripts/check_runtime_source_permissions.py`. Он проверяет tracked PHP/JS src/public, проход по каталогам/корню и отказывает на symlink/missing. Не читает содержимое и не исправляет права. Для каждого отказа отдельно проверить конкретный исходник, владельца и отсутствие приватных данных; не применять chmod -R. Правило новых несекретных runtime-файлов0644 добавлено в AGENTS.md. Проверка относится к POSIX mode, а не полной ACL/SELinux приёмке.

18 Compose checks, включая отрицательные мутации лимитов/production flags и запрет CLI-only web health, PASS.17 проверок собственного временного Apache: реальные cgroup readback512MiB/CPU1/pids64, readonly source mount, без published ports, внутренняя сеть, DB+HTTP health, www-data authenticated workspace, save/replay/read реального decline report без списания. Fixture создана доверенным CLI; переданы права только её временному session/state-файлу, test sources остались приватными. Свои строки/session/container/env-file удалены. Действующие scheduler/MySQL не перезапускались; новые images/DB/volumes не создавались. [Receipt](../verification/web-budget-policy-2026-11-16/receipt.json).

Ранние Apache ошибки и диагностика сохранены. Дополнительно исправлена оснастка разбора Compose environment и режима тестового временного каталога; ожидания не ослаблены. Старые sealed PDFs/миллионные импорты/общая регрессия не повторялись: source content не менялся. Существующие PHP алгоритмы не выдаются за заново принятые.

До rollout открыты Apache MaxRequestWorkers/concurrency и длительная нагрузка, workspace/upload/writable-layer disk budget, synchronous HTTP deadline/DB-loss и host-wide ресурсы. Короткий smoke не доказывает OOM recovery/SLA или production capacity. DB/operationsREADY,очереди пусты; production/billing/pilotoff, полные0/35 и0/349, NO_GO.

## Apache prefork и выбранная параллельная нагрузка — 16 ноября 2026

Кандидат `infra/apache-pilot-budget.conf` подключается readonly из web overlay. Для существующего prefork: StartServers2, MinSpare1/MaxSpare2, ServerLimit4/MaxRequestWorkers4, MaxConnectionsPerChild100; keep-alive50 requests/2s. RequestReadTimeout header10–20s иbody20–60s сMinRate500. Модуль reqtimeout пишет диагностические timeout-события наinfo, остальные логиwarn. Это ограничения чтения запроса, не CPU/deadline PHP после получения тела. Конфигурация не применена к действующим контейнерам.

Выбранный короткий профиль:60.826s,8clients,1519 циклов чтение+повтор того же сохранённого малого отчёта;1519 GET200,1501 replay200,18 ожидаемых429/SYNCHRONOUS_ANALYSIS_BUSY/RetryAfter1. Новых отчётов ровно1,списаний0. p95 пары0.745s,max0.866s; максимум **из выборочных** memory.current27,873,280bytes, pids4, Apache processes3 включаяparent, cgroup OOMkill0. Это не точный memory.peak,не новый алгоритмический/большой отчёт и не production throughput/SLA.

Поскольку этот профиль не насытил4workers, отдельный тест открыл8 собственных неполныхheader sockets: фактически4worker+parent,выше5Apache processes не наблюдалось, первый408 через10.121s,после закрытия сокетовDB+HTTPhealth восстановился. Отдельный form-body контроль8000байт:полное тело быстро403(CSRF),переданные6байт из8000 завершились403 через20.020s с независимым `AH01382: Request body read timeout`. Health восстановился. Максимум60s для постоянно продвигающегосяbody задан политикой,но этим20s inactivity-тестом не доказан.

Ранние body probes объявляли100,000bytes иошибочно ожидали другойкод,не учтя существующий login cap16KiB;413 был корректным size refusal. Предположение о маппинге mod_php не подтвердилось. Не меняли контракт/login-код радиPASS:fixture исправлена на8000,проверены complete-body контроль,строгийCSRF403 иtimeout-log. Ранние неуспешные результаты сохранены. Финальная policy24 checks сnegative мутациями,25parallel/23header/23body Apache checks PASS. [Receipt](../verification/apache-parallel-2026-11-16/receipt.json).

60s/header доказательства получены до уточнения body maximum/info logging; prefork/RAM/CPU/PID политика не менялась. Финальная конфигурация проверена policy иbody-тестом;60s не повторяли из-за не затронутой ветки. Apache syntax/конфиг иruntime-пути проверены внутри собственных временных контейнеров существующего image,без published ports/external API. Fixtures/session/env-files/containers удалены,образы/БД/тома не создавались,действующие сервисы не перезапускались.

Остаток: max-report/fresh-compute endurance,проверка steady-progress body у60s boundary, writable-layer/uploads/disk budget,synchronousHTTP CPU deadline/DB-loss,host-wide иproduction rollout. DB/operationsREADY,очереди пусты;pilot/production/billingoff. Локальныйэтап4/4 не меняет полные0/35,0/349 иNO_GO.
