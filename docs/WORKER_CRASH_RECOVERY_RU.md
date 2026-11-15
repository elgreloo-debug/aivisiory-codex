# Диск и аварийная остановка worker — 15 ноября 2026

Локальная область: [этап](../config/disk_worker_stage_20261115.json), [receipt](../verification/worker-recovery-2026-11-15/receipt.json). Это не включение production worker или настоящих списаний.

## Постоянный локальный контроль диска

Плановый health callback scheduler проверяет filesystem исходников и configured backup directory (ближайший существующий parent для будущего каталога). При свободном месте менее1GiB **или** менее10% возвращается LOW; невалидная/недоступная метрика — UNKNOWN. Любое такое состояние требует внимания. Проверка входит в существующий health interval; scheduler healthcheck отклоняет requires_attention. При недоступной БД health-задача остаётся FAILED; это также сигнал неготовности, но отдельная дисковая выборка в этом цикле не гарантирована.

AlertSpool пишет приватный локальный QUEUE_ATTENTION с disk_state LOW/UNKNOWN и QUEUE_RECOVERED при восстановлении. Повтор одного состояния не дублирует запись; изменение отдельных байтов не создаёт поток сообщений. В сигнале нет путей/SQL/секретов. Существующая ротация локального журнала1MiB сохранена. Письма/внешние уведомления не подключены. Автоматическое удаление файлов/retention не включается.

Это измерение файловых систем, видимых scheduler, не отдельная метрика MySQL volume/хоста Docker на другой машине. Запас диска остаётся конечным; для production нужны host/DB-volume monitoring, алерты с доставкой и согласованная политика binlog/backup/PITR.

## Где реально применён ресурсный профиль

Использованы существующие Compose cloud + worker-budgets и PHP-образ, без сборки/скачиваний. Реальные отдельные application worker/drill контейнеры имели memory+swap512MiB, CPU1, PID32, read-only root/source, tmpfs16MiB/noexec/nosuid/nodev. Единственный дополнительный RW bind — отдельный каталог доказательств. Производственные Groq dispatch/billing DISABLED. Для синтетического теста disposable_DB=YES передан только его контейнерам; обычный guarded запуск Groq завершился DISABLED без запроса.

Внутри профиля выполнен существующий JobSupervisor и paid workflow:42 assertions, batch2, реальный MySQL, синтетические wallet/quote/reserve/settlement. Прежняя memory/deadline политика PHP child сохраняется. Контейнеры после проверки удалены. Постоянный production daemon не создавался; этот результат доказывает запуск приложения в профиле, а не deployment всех возможных worker/браузеров/провайдеров.

## Проверенная аварийная цепочка

Для каждого сценария создавался собственный tenant/project, синтетический баланс5000 и резерв125. После claim RUNNING worker начал незавершённую транзакцию с изменением баланса и записал тестовую готовность. Далее один контейнер получил docker kill(SIGKILL), другой реально превысил cgroup memory limit выделением768MiB с намеренно снятым PHP heap-limit **только в тесте**. Оба exit137, OOM-сценарий OOMKilled=true.

После подтверждения host-инспекцией точного container ID и stopped state новая PDO-сессия увидела откат незавершённой транзакции. Резерв125 сохранился, CHARGE отсутствовал, reconcile RUNNING вернул MANUAL_REVIEW. Затем тестовый оператор после доказанного stop перевёл **только своё** local job в FAILED и вызвал штатный reconcile: CANCELLED, баланс5000, один RELEASE. Повтор вернул ALREADY_RELEASED. Ledger integrity PASS, все собственные DB fixtures удалены.

Это намеренно **не** автоматическое снятие резерва по таймеру. Неизвестный результат внешнего API, потеря связи с worker или истёкшая lease не доказывают остановку/отсутствие результата. Для реального оператора нужны fencing/точная идентификация процесса, остановка dispatch, проверка committed результата и remote outcome; при неопределённости оставлять REVIEW. Тестовые stopped.json — артефакты оснастки, не API авторизации и не основание доверять загруженному клиентом JSON.

## Повторение и границы

Оснастка: `tests/worker_container_recovery_20261115.py`; требует существующий документированный dedicated Compose project, private env, локальные образы и свободный диск. Отказывается перезаписывать непустой каталог доказательств. Для обоснованного повторения подготовить новую версию/output scope, не удалять sealed receipts. После ошибки сначала проверить именованный drill-контейнер и собственный fixture, не повторять blindly и не выполнять общий prune. Новые PHP-сценарии имеют disposable DB guards.

Подтверждено:15 disk/alert,11 scheduler-state,8 real scheduler/backup,8SIGKILL+8OOM recovery и42 paid-workflow assertions. Scheduled disk monitoring перезапущен под execution lock и подтверждается свежим state. Открыты production-wide rollout, автоматизированный операторский fencing/recovery, полная потеря MySQL/сети/хоста, удалённый provider outcome, длительная нагрузка и host/volume disk quotas. Полная приёмка35/349 этим не повышается.
