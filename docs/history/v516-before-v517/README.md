# AIVisiory — executable local handoff v516

**NO-GO для клиентского production.** Продолжение v512, не новый проект. Сохранены PHP 8.x, MySQL/PDO, Apache, Bootstrap 5.3 / vanilla JavaScript, EN/RU/UA, единый клиентский интерфейс, 35 сервисов, 349 факторов, USD pay-as-you-go, минимум пополнения $10 и целевая маржа 70%.

Текущий полный отчёт: `docs/AUDIT_v516_RU.md`; эксплуатация: `docs/OPERATIONS_v516_RU.md`; предыдущая очистка: `docs/CLEANUP_v514_RU.md`.

Читайте `AGENTS.md`, `docs/FULL_PROJECT_AUDIT.md`, `docs/DEFECT_REGISTER.md`, `docs/TEST_RESULTS.md`, `docs/LAUNCH_BLOCKERS.md`. Исходные обязательные промпты и V8.13 в `docs/` неизменны. Документы v512 и раньше — исторические; предыдущие текущие документы сохранены в `docs/history/v512-before-v513/`.

Локальный изолированный Docker-стенд:

```bash
bash scripts/cloud_dev_v513.sh install
bash scripts/cloud_dev_v513.sh up
bash scripts/cloud_dev_v513.sh test
bash scripts/cloud_dev_v513.sh browser-install
bash scripts/cloud_dev_v513.sh browser
```

Секреты тестового стенда генерируются в исключённом `.local/cloud-test.env`; не включайте его в Git/ZIP. Стенд использует внутреннюю Docker-сеть, не публикует web/phpMyAdmin наружу. HTTP проверяется внутри контейнеров. Для локальной интерактивной работы используйте свой доверенный port forwarding. Остановка без удаления данных: `bash scripts/cloud_dev_v513.sh down`. Не используйте production-БД.

Фактические проверки: 400 root PHP suites PASS; штатные offline/MySQL/HTTP gates PASS; 39 clean migrations/repeat; 28 public browser checks, 22 JS/navigation checks и 214 authenticated customer browser checks PASS. Все 349 factor rows сохранились при реальном MySQL roundtrip. Это **не** полная приёмка 35 сервисов/349 факторов и не проверка настоящих провайдеров. Актуальные матрицы и evidence — `verification/v514/`.

Платные API, Google OAuth и PayPal не разрешены; реальные вызовы и списания не включены. Cost basis/цены не подтверждены; связь Workbench → billable job не принята. Не объявляйте GO без закрытия `docs/LAUNCH_BLOCKERS.md`.

Обычный up поднимает только MySQL/web. phpMyAdmin: `bash scripts/cloud_dev_v513.sh phpmyadmin`. Browser-команда удаляет созданные ею временные контейнеры. Свежий аудит: `bash scripts/run_audit_v514.sh`; browser/CSP: `bash scripts/run_browser_audit_v514.sh`.

Текущие проверки: `bash scripts/run_browser_audit_v516.sh`; `docker compose -p aivisiory-dev --env-file .local/cloud-test.env -f infra/compose.cloud.yml run --rm runner python3 scripts/run_increment_v516.py`. Сначала выполнить setup/up. Моки не активируют реальные цены и API.
