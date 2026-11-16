# Кандидат бюджета временных файлов web

16 ноября 2026. В `infra/compose.worker-budgets.yml` web получил отдельный `/tmp` tmpfs:128MiB,16384 inode,mode1777,rw/nosuid/nodev/noexec. Он расходует память внутри существующего cgroup512MiB, а не добавляет отдельные128MiB сверх него. Worker `/tmp`16MiB иработающие контейнеры не менялись. Это конфигурация для дальнейшей приёмки, не rollout.

Контроль политики требует ровно один `/tmp` и точный набор опций. Отсутствующий mount,другой размер,утрата флагов,конфликтующие `exec`/`size`,повторный `/tmp` отклоняются.33 проверок PASS. Флаги `noexec/nosuid/nodev` прочитаны из реального kernel mount;это не заявление о невозможности интерпретатору читать файлы.

Во временном Apache на существующем image подтвердились обычные login/workspace/save/replay/read иреальные cgroup RAM/CPU/PID. Доверенный CLI probe пишет **один собственный файл** только после проверки флага,точного128MiB tmpfs иnoexec. Запись остановилась после134201344bytes:оставшиеся16384bytes уже принадлежали своей fixture/сессиям. Free space достиг0. После закрытия/удаления только probe-файла восстановились прежние134201344bytes. Во время заполнения memory.current160382976bytes — выборочный снимок,не memory.peak. Actual inode cap16384.

После освобождения квоты:DB+HTTPhealth,авторизованное чтение сохранённого report_id иsame-key replay проходят. Другие файлы `/tmp` не удалялись. Свои fixtures/session/env-files/контейнер удалены вконце.26 Apache checks PASS. [Receipt](../verification/web-tmpfs-2026-11-16/receipt.json).

Первый launcher не передал Docker `--tmpfs`:probe защитно отказался до записи. После диагностики исправлена именно оснастка,предохранители не ослаблялись;ранние результаты сохранены. Проверены PHP syntax,Python AST,отказ при выключенном probe,source-readability иготовность БД/очередей/обслуживания. Длительную нагрузку,PDF иимпорты не повторяли.

Не проверены пользовательские ответы при продолжающемся ENOSPC,исчерпание inode,максимальный импорт одновременно снесколькими reports иполная session/tmp retention. Generic DiskHealth порог1GiB неприменим к128MiB mount;отдельный read-only сигнал добавлен ниже,безавтоматического удаления. Root writable layer,source/persistent upload volumes,MySQL,backup/offsite storage этим tmpfs не ограничены.

Перед будущим применением:согласованно остановить приём временных операций,проверить что persistent data/ключи не хранятся в/tmp,учесть сброс сессий приrestart,проверить максимальные нагрузки иENOSPC recovery. Эти действия сейчас не выполнялись. Production/billing/pilotoff;полные0/35 и0/349,NO_GO.

## Ранний сигнал bytes/inodes — 16 ноября 2026

[Этап4/4 иreceipt](../verification/web-storage-signal-2026-11-16/receipt.json): новый `WebTemporaryStorageHealth` читает только `/tmp` через фиксированный `/usr/bin/stat`, без shell и произвольных путей. Используются available blocks для текущего пользователя и free inode. Процесс ограничен monotonic1s,stdout≤128bytes;невалидный/недоступный счётчик даёт UNKNOWN/attention. Ошибки и пути не выводятся. На другой ОС или image без GNUstat/proc_open требуется отдельная приёмка;UNKNOWN не считается готовностью.

`php scripts/web_storage_health.php` выводит JSON: OK/exit0,LOW либоUNKNOWN/exit1. LOW при **free bytes<8MiB либо<10%**, **free inode<64 либо<5%**. Равенство порогу допустимо,если второй порог тоже выполнен. Порог — локальный кандидат для раннего предупреждения,не admission reserve и не гарантия достаточности конкретному upload/report. Снимки счётчиков не атомарны с последующими записями.

`web_ready.php` теперь проверяет этот сигнал до DB/сессионных GET: LOW/UNKNOWN→WEB_NOT_READY1. Compose уже вызывает эту команду. Docker unhealthy сам по себе не останавливает пользовательские запросы,неперезапускаетконтейнер и не доставляет внешние алерты. CLIJSON доступен для будущего мониторинга;scheduled delivery/rollout не включены. Scheduler видит собственный/tmp,поэтому проверку web нужно запускать **в web-контейнере**,а не выдавать scheduler-пробу за web-сигнал.

Собственный временный Apache: byte-профиль оставил12582912bytes(12MiB),inode-профиль —31inode при~128MiB свободных bytes. Оба распознаны LOW до исчерпания;readiness отказала,после удаления только собственных файлов readiness восстановилась.30Apache assertions,39 независимых boundary/parser checks;UNKNOWN безproc_open,probe refusal,syntax/source-readability иDB/operations/queue PASS. No ports/providers/customer charges. Ключи,backup,sealedproofs,чужие/tmpфайлы ирабочие данные не удалялись;existing containers не менялись.

Открыты: пользовательский ENOSPC UX,actual zero-inode behavior,sessionretention/GC,контроль root/persistent/MySQLdisk,максимальные uploads/reports,внешние alerts иприменение runtime. Общий DiskHealth/alertspool этого этапа не менялись. Полные0/35,0/349,NO_GO.

## Pilot login: понятный отказ до сессии

[Этап4/4](../config/login_storage_refusal_stage_20261116.json),[receipt](../verification/login-storage-refusal-2026-11-16/receipt.json). Только при `AIVISIORY_PILOT_LIMITS=YES` страница `/login` после method/size guards,но **до session_start,CSRF и проверки пароля**,читает storage signal. LOW/UNKNOWN→HTTP503,`Retry-After:60`,`Cache-Control:no-store`,локализованное EN/RU/UA сообщение сrolealert. Нет форм,полей пароля/CSRF иGoogle submit;нет новойsessioncookie. Навигационные ссылки остаются доступны с клавиатуры. Старые сессии/пользователи/данные не удаляются. Поле locale строго нормализуется,ua→uk;введённые credentials не отражаются.

При нормальном storage обычные формы остаются прежними;общий AccountPage имеет необязательный флаг доступности формы сdefaulttrue. Проверены все6 режимов/3локали. 54Apache assertions:LOWbytes,LOWinodes,полныйbyte-tmpfs,GET/POST EN/RU/UA/uk иrecovery;52DOM checks;42Chromium checks среальнымCSS при390/1280px,alert/клавиатура/безoverflow;61зависимаяHTTP/account lifecycle проверка плюсaccountpolicy PASS. Данные fixtures собственные,SMTP/providers не использовались. Нуждающаяся визмененииоснастка обновлена:старые ожидания login200 приENOSPC теперьисторические,новыйконтракт503.

Это **не** middleware всехroutes,неавтоматическое снятие контейнера изтрафика и не гарантиязаписи после preflight:между проверкой изаписью возможнагонка. Другиеaccount/API/upload/report routes иошибкиsession_start/session_write_close требуют отдельной приёмки. Нулевыеinode,Safari/screen-reader,sessionretention,доставкаalerts иruntime rollout остаются открыты. Default pilotflag не включался;полные0/35,0/349,NO_GO.

## Pilot API write refusal

[Receipt](../verification/pilot-api-storage-refusal-2026-11-16/receipt.json),локальныйэтап4/4. Общий `TemporaryStorageGate` добавлен **до session_start** в POST `/api/local-reports` и raw-source обработчик `/api/batch-imports`/`/api/large-datasets`. Существующие method/content-encoding/size guards сохраняютприоритет. ПриpilotYES LOW/UNKNOWN илиошибочнойpilotконфигурации:503,Retry-After60,no-store,JSON SERVICE_UNAVAILABLE сготовым локализованнымmessage. Locale берётсяизquerylang(EN/RU/UA/uk),defaulten;raw-body не читаетсядлявыбора языка приотказе. ПриpilotNO новаяпроверка пропускается. Клиентские обработчики сохраняютсуществующийлокализованныйfallback.

86Apache assertions:LOWbytes иLOWinodes,3routes×3локали×anonymous/authenticated,нетновойcookie,числоreportнерастёт,сохранённыйreportGET200,healthвосстанавливаетсяпослеowncleanup. UNKNOWNбезproc_open,ошибочныйflag иNO-bypass проверенывотдельныхCLIпроцессах;syntax/AST/source/DB/operations/queuePASS. Happy-path анализаsave/replay/read проверенвтомжеApache;полныйraw16MiB/browserпрогоннеповторялся,прежниедоказательстваотносятсякисходномуалгоритмунеизменённомуэтимgate.

Областьограничена:GETreports/control не блокируются,normalized/chunkedимпорты идругиеAPI ещёнепокрыты. Preflightнеявляетсяатомарнымreserve/no-race,непроверяетsessionwriteпослепроверки. Реальныйzero-inode,sessionretention,monitoringdelivery,maxreports ипилотнаясверка остаются. Defaults/deploymentнеизменены;production/API/billingoff,0/35,0/349,NO_GO.

## Общие формы аккаунта: отказ до сессии

[Receipt](../verification/account-storage-refusal-2026-11-16/receipt.json), локальный этап **4/4**. При pilotYES общий обработчик register, forgot-password, verify-email, reset-password и resend-verification (включая ua/register) проверяет LOW/UNKNOWN до session_start, CSRF, throttle и операций БД. Ответ: HTTP503, Retry-After60, no-store, сообщение EN/RU/UA с role=alert, без форм и новой cookie. Токен из query/POST не переносится в навигацию недоступной страницы. Method405, size413 и unknown-route404 сохраняют приоритет; 404 теперь не открывает сессию. Login защищён предыдущим этапом; Google OAuth и другие операции не входят в этот scope.

118 проверок Apache: LOW bytes/inodes, 6 путей × 3 локали × GET/POST, отсутствие форм/cookie/отражения токена, cleanup и recovery. 61 проверка account HTTP lifecycle с pilotYES при здоровом хранилище и 52 DOM-проверки прошли. Syntax, AST, source readability, DB, operations и queue — PASS. SMTP/API не использовались; созданы и очищены собственные fixtures. Шаблон и CSS не менялись: прежний Chromium proof не выдаётся за новую браузерную приёмку.

Нормализованные create/append/finish импорты под pilotYES уже отклоняются RAW_SOURCE_REQUIRED с проверкой ACL; новую проверку503 туда не добавляли. Отмена, чтение и удаление импортов сохранены, отдельный LOW-протокол для них ещё не пройден. Остаток: гонка preflight/write, нулевые inode, прочие routes, session retention, alerts/deployment, HTTP deadline/DB-loss и полная сверка пилота. Флаги глобально выключены, production/billing/API off, полные **0/35 и0/349**, NO_GO.

## Recovery-операции импорта при LOW

[Receipt](../verification/import-storage-recovery-2026-11-16/receipt.json), этап4/4. В собственном Apache с LOW bytes и отдельно LOW inode выполнены чтение status обоих импортов с одной строкой, отказ для другого проекта, cancel и повторный cancel batch, запрет erase без подтверждения, подтверждённый erase large и последующий404. Всего76 checks PASS; после освобождения только своих tmpfs-файлов readiness восстановилась. Продуктовый код менять не потребовалось: общий gate не должен блокировать recovery-операции.

Для теста large dataset enabled включён только в собственном test-контейнере, не глобально. Собственные CLI fixtures создают небольшой batch и large import; HTTP-запросы выполняются от владельца с проверками ACL и confirmation. Cleanup удаляет только свои import metadata/chunks перед удалением собственного tenant. Это не поведение при нулевых inode/bytes, не большие DELETE/MySQL disk full, не legal-hold приёмка и не новый SLA.
