# Эксплуатация локального инкремента v517

Базовые supervisor/queue/snapshot команды и ограничения: `OPERATIONS_v516_RU.md`. Новая миграция: `php scripts/migrate.php --apply`; всего41 миграция, пропуски033–038 сохраняются.

- Локальные DEMO-флаги находятся только в compose тестового стенда. Не переносить их в production. ENV=test + AIVISIORY_ENABLE_MOCK_WORKFLOW=YES + точная БД aivisiory_integration_test обязательны одновременно. Цена125 cents и зачисление5000 cents тестовые.
- `/aivisiory/admin/refunds`: platform login/TOTP, актуальные enabled/role. owner/operator — возврат и разбор; auditor — чтение. Причина минимум10 символов, CSRF, подтверждение, ключ повтора. Возврат и аудит атомарны. REVIEW_REQUIRED допускает reconcile только по сохранённому terminal job; неизвестный RUNNING требует доказанной остановки.
- `php scripts/backup_schedule.php rotate PRIVATE_DIRECTORY 7`: приватный0700 каталог, AES-GCM и SHA-256, flock, хранение последних7 проверенных копий. Повреждённые/посторонние архивы не удаляются. Ключ AIVISIORY_BACKUP_KEY — base64 от32 случайных байт; хранить вне репозитория/журналов.
- `php scripts/backup_schedule.php verify PRIVATE_DIRECTORY`:0 при непустом полностью валидном наборе,1 при повреждении/пустом наборе/ошибке. `rotate` также завершается ненулевым кодом при ошибке. Пример cron: `infra/operations.cron.example`; он не устанавливается автоматически. Часовой пояс расписания задаёт целевой cron; для пользовательского расписания указывать Europe/Kyiv явно и учитывать DST.
- Restore: `php scripts/restore_snapshot.php PRIVATE_PATH aivisiory_restore_HEX12`; только новая тестовая схема. Сравнивать строки/ограничения после восстановления. Предел64MiB, нет offsite/PITR/binlog/key escrow. Системные grants/users/events не входят в snapshot.
- Тест аварии `python3 scripts/container_fault_v517.py` запускается на host с Docker. Он останавливает только уникально названный созданный им worker, не общий MySQL/web. После подтверждённого Docker stop тест явно завершает прерванное задание; это не автоматический retry неизвестного worker.
- Тесты: `scripts/run_increment_v517.py`, `scripts/check_final_v517.py` внутри runner; browser через `bash scripts/run_browser_audit_v517.sh`. Изолированная тестовая БД обязательна. Секреты не печатать.
- После запуска удалить только созданные тестом временные контейнеры и Python cache. Сохранить web/MySQL, исходники, все архивы, .local и aivisiory-dev_db. Не выполнять глобальный prune с volumes.

Production process manager/cron/offsite/доставка ошибок не настраивались. Границы принятого и оставшиеся задачи: AUDIT_v517_RU.md.
