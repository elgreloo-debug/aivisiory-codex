# Локальный worker: приёмка выбранного этапа

**6/6 —100% этого локального этапа.** [Критерии](../config/local_worker_stage_20261117.json),[доказательства](../verification/local-worker-stage-2026-11-17/receipt.json). Это unlinked local offline jobs; production/real provider dispatch и клиентские списания выключены.

| Критерий | Подтверждение |
|---|---|
| Реальное исполнение | JobSupervisor запускает production run_claimed_job.php отдельным PHP-процессом:2declineветви×2origin. SUCCEEDED/result/source/однократность; не копия RUNNING в памяти. |
| Крупный результат | Максимально сформированный contentcase365points/358alerts/длинныйURL проходит Store→actualworker→resultstore/read безобрезки. |
| Отмена до dispatch | REJECTED идемпотентен, повторный claim отклонён, результата и финансовой связи нет. |
| Отмена RUNNING | Собственный дочерний процесс удержан приватным namedlock; cancel отклонён JOB_NOT_CANCELLABLE. После освобождения завершился один раз. Гонка контролируемая,безhostkill. |
| Сбой и восстановление | Собственный child exit37/SIGKILL/timeout подтверждён остановленным; FAILED, безчастичногорезультата. Прямой SQL и FOR UPDATE NOWAIT подтверждают rollback и освобождение rowlock. Старое задание не перезапускается, новый явный запрос успешен. |
| Ограниченная очередь | Фактический run_offline_queue.php LIMIT1; другой проект не затронут, оставшееся задание выполняется отдельно, пустой повтор ничего не исполняет. |

Авторитетный прогон:84checks PASS. Плюс8адресных regression scripts PASS и35financialworkflowchecks с DEMOкошельком,безреальныхплатежей/API. Все созданные fixtures, result/input/job/report rows и приватный marker удалены. Рабочие контейнеры не перезапускались; свободно около3,1GiB на момент проверки. PDF,миллионныйимпорт иобщаярегрессия не повторялись.

## Исправленный дефект

До изменения обычные jobs проходили,но допустимый content-report больше1MiB завершалсяFAILED:OfflineJobResultStore имел единый1MiB предел и длязаписи,идлячтения. InitialFAILсохранён. Теперь только report-prefixed job с неизменяемым DBservice=decline_detection и текущими native source/method метаданными использует существующий ReportBudget:generic2MiB/content6MiB. Абсолютный максимум6MiB. Non-report,other-service,provider-execution,unknownsource/method сохраняют1MiB;подмена больших metadata проверена отказом и rollback. Чтение проверяет предел до и послеJSONdecode. SQLсхема не менялась.

Доверенный серверный writer остаётся границей: публичныйклиент не получает права подставлятькоманду/workerresult илирасширятьлимит. Existingfinanceintegration проверена на синтетических данных,но linkedlarge-declineproductionsettlement этим этапом не принят.

## Эксплуатационные границы

Отмена безопасна **до запуска**. RUNNING не превращается в CANCELLED только по запросу браузера: принудительная остановка требует supervisor/операторского подтверждения,неизвестный исход не основание для автоматического retry/возврата. Бесконечный daemon/deployment,host/kernel/cgroup/RSS/CPU/networkpartition/SLA,productionalarms и внешние providers не являются этим локальным этапом. Для них остаются отдельные критерии. Полная приёмка0/35 и0/349,NO_GO.
