# Очереди и бюджеты worker

Локальный пакет завершён 15 ноября 2026; начат 13 ноября. [Критерии](../config/project_queue_resource_stage_20261115.json), [доказательства](../verification/project-queues-resources-2026-11-13/receipt.json). Production не запускался.

## Очереди

При `AIVISIORY_PILOT_LIMITS=YES` в offline и SEO допускается не более **2 ожидающих и 1 активного задания на проект в каждой очереди**, включая разных пользователей. Это раздельные ограничения, а не общий счётчик по offline + SEO + Groq. Для Groq сохраняется ранее принятая отдельная политика.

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

Не подтверждены: применение профиля к приложению/production, суммарный лимит между типами очередей, end-to-end recovery приложения при cgroup OOM, квоты физических DB/backup volumes и всего Docker-диска, длительная нагрузка, настоящие внешние запросы и остановка удалённого провайдера. Эти задачи не закрываются локальными probes.


Уточнение15ноября: профиль затем применён к изолированным реальным application-worker drills; подтверждены whole-container SIGKILL/OOM и финансовая сохранность с операторским confirmed-stop recovery. [Протокол и ограничения](WORKER_CRASH_RECOVERY_RU.md). Это не постоянный production rollout всех worker.
