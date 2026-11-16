# Шесть локальных задач — проверяемый остаток

Зафиксирован объём из последнего согласованного списка: **5/6 выполнено (83,3% этого списка)**. Это не процент готовности AIVisiory или приёмки35/349. [Машинный список](../config/local_completion_six_tasks_20261116.json),[summary](../verification/local-completion-matrix-2026-11-16/summary.json).

| Задача | Статус и доказательство | Граница результата |
| --- | --- | --- |
| Browser retry | COMPLETE_LOCAL: [91 Apache/Chromium checks](../verification/browser-pending-recovery-2026-11-16/receipt.json) | EN/RU/UA, та же открытая страница: сервер действительно сохранил отчёт, ответ заменён503 или оборван, повтор кнопкой сохраняет ключ и возвращает тот жеreport_id. Изменение данных получает новый ключ и новый отчёт. Закрытие/перезагрузка вкладки и остальные клиенты не проверены. |
| Дополнительные отказы БД | COMPLETE_LOCAL: [до записи28checks](../verification/http-before-write-disconnect-2026-11-16/receipt.json),[доCOMMIT](../verification/http-precommit-disconnect-2026-11-16/receipt.json),[потеряACK](../verification/http-commit-ack-loss-2026-11-16/receipt.json),[задержкаSELECT](../verification/apache-db-read-timeout-2026-11-16/receipt.json) | Выбранный generic decline/local-reports путь, свой tenant. Не все SQL-фазы, платежи или P05-смысловая приёмка. Автоматического повтора записи нет. |
| Общий HTTP deadline | OPEN_IMPLEMENTATION: [технический обзор](../verification/local-completion-matrix-2026-11-16/deadline-review.json) | Connect2s/read inactivity10s и RequestReadTimeout не ограничивают всё wall-clock время HTTP. В проверенном CLI отсутствует pcntl_alarm; Apache отдельно не проверен на этот механизм. Нужна полная реализация и тест остановки, а не подмена таймером вычисления. |
| Единая матрица | COMPLETE_LOCAL: [индекс1779 критериев](LOCAL_COMPLETION_RU.md) и [текущий resolver](../scripts/local_acceptance_status_20261116.py) | Для каждого критерия доступны статус, evidence/ABSENT, blocker/следующее действие и условие завершения. Полные gates остаютсяOPEN; общий процент не вычисляется из пересекающихся критериев. |
| Локальные storage-уведомления | COMPLETE_LOCAL: [59HTTP+15unit checks](../verification/local-storage-alerts-2026-11-16/receipt.json) | Приватный spool, LOW bytes/inodes,UNKNOWN,recovery,dedup,rotation. Только явный CLI --alerts; внешняя доставка и scheduler не включены. |
| Собственная health-сессия | COMPLETE_LOCAL: [44HTTP+14unit+61account checks](../verification/health-session-cleanup-2026-11-16/receipt.json) | 20 успешных проб без прироста файлов, cleanup после испорченного второгоGET. Только свой pure-CSRF anonymous session; wrongCSRF/authenticated/other-data session запрещены. Не общая retention и не очистка после убийства процесса. |

## Новое поведение health

`web_ready.php` использует in-memory cookie engine, два localhostGET и затем POST `/login` с action=health_session_cleanup и проверенным CSRF. Сервер разрешает удаление только сессии, содержащей один csrf, и возвращает204. Другие поля, в том числе user_id/tenant_id/locale, запрещают удаление. Пользовательские сессии не перебираются и не удаляются по имени или возрасту. При известном токене после ошибки выполняется best-effort cleanup; результат отказа не превращается в READY. Ответы и логи CLI не содержат cookies/CSRF. Успешная проба теперь включает три HTTP-запроса, каждый с прежним timeout2s; внешний Docker health timeout10s не менялся.

POST cleanup не является logout пользователя и не меняет Auth::logout. Default pilot flag и действующие контейнеры не менялись. Первая попытка unit-теста увидела устаревший PHP stat-cache после нативного session_destroy; оснастка исправлена clearstatcache, ожидание реального удаления сохранено. Браузерная оснастка потребовала internal-proxy bypass и видимые structured fields вместо скрытого JSON-поля; setupFAIL/cleanup сохранены, force-fill не использовался.

## Локальные уведомления

`php scripts/web_storage_health.php --alerts=/private/aivisiory/web-alerts` требует существующий приватный0700 каталог вне public, без symlink; файлы0600. В production нужен отдельный допустимый writable mount, не каталог ключей и не слепой запуск в scheduler: проверка должна видеть web/tmp. LOW/UNKNOWN дают exit1; невозможность записи/небезопасный путь дают sanitized UNKNOWN/exit2. Без аргумента сохраняется прежний JSON health.

Сохраняются только allowlisted state/bytes_low/inodes_low и время; счётчики, пути, SQL, exception text и посторонние поля в spool не попадают. Стабильное состояние дедуплицируется. Ротация: текущий журнал и один previous, порог1MiB; это новые собственные operational logs, не удаление backup или пользовательских записей. Lock неблокирующий, состояние заменяется атомарно; сбой между append и заменой state может дать повтор события, не обещается exactly-once при crash. Если само хранилище spool недоступно, гарантировать запись события нельзя — ошибка видна в CLI.

## Следующая работа: HTTP deadline

Нужно выбрать и реализовать контроль всего запроса: session/auth/DB, CPU, запись/COMMIT и выдача результата. Рассмотреть выделенный supervisor/FPM, подтвердить stop/resource release, гонки завершения и timeout, состояние неопределённого COMMIT и тот же ключ при повторе. Существующий ProcessDeadline пригоден для trusted CLI child, но его ограничения stdout64KiB/stdin2MiB и предварительные auth/session фазы не позволяют просто объявить его общим HTTP deadline. Произвольные команды из HTTP и автоматический retry изменяющей транзакции запрещены. Внешние API для этой работы не нужны.

Полная приёмка **0/35 сервисов и0/349 факторов**,146bounded/203unproven без повышения. Production, реальные API, клиентские списания и live-платежи выключены.
