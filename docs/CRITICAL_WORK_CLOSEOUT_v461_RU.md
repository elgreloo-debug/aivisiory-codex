# Продолжение и форсаж тестов v461

Дата: 28.10.2026. Статус: **NOT READY FOR CLIENTS OR PRODUCTION**. Цель этого этапа — расширить проверку сервисов без подмены MySQL другой СУБД и без выдумывания результатов браузерных проверок.

## Что удалось запустить альтернативно

- Полная PHP suite в чистой изолированной копии проекта: **384 PASS, 0 FAIL, 0 BLOCKED_ENV**. Исходная папка `verification/` при прогоне не перезаписывалась; отчёт этого запуска — `verification/v461/all_root_php_tests_v461.json`.
- Offline regression: **22/22 PASS**, lint **275 файлов, 0 ошибок** — `verification/v461/offline_gate.json`.
- Исполнен новый ServiceWorkbench pipeline по curated-входам для всех **35 сервисов**: positive 35/35, negative 35/35, oversized 35/35, PHP server-side render 35/35. Сохранение через реальную MySQL, browser render, export и повторная проверка для всех сервисов этим прогоном не подтверждались. Полная матрица — `verification/v461/service_pipeline_full_v461.json`.
- Семантический набор: **819 assertions PASS**, включая **117** генераций локализованных PDF (EN/RU/UA) и регрессию старых записей — `verification/v461/service_semantics_v461.json`.
- PHP built-in HTTP server: публичные проверки 9/9 и unauthenticated API/security 3/3 PASS — `http_smoke_php_builtin.json`, `http_security_php_builtin.json`.
- Дополнительно проверены реальные PHP-рендеры публичных страниц: **75/75** (25 страниц × EN/RU/UA) — `public_pages_render.json`.
- Mock AI review: **9/9** fixture сценариев PASS и отклонение недоказательных ссылок на evidence; внешних вызовов 0 — `groq_test_matrix.json`.
- `apache2 -t` проверил синтаксис подготовленного Apache/PHP vhost — `Syntax OK`. Реальный Apache процесс под `www-data` не запустился: sandbox запретил смену групп (`runuser: cannot set groups: Operation not permitted`).
- MySQL 8.0.46 `--validate-config` прошёл при заданном доступном `secure-file-priv` каталоге. Это проверка конфигурации, не запуск сервера. Реальный MySQL по-прежнему блокируется ошибкой UNIX socket `Operation not permitted`; Docker Compose отсутствует, запуск test stack завершился кодом 77 до генерации секретов и без изменений БД.
- Static migration gate: 35 файлов миграций, 63 SQL statements, 59 деклараций создания таблиц, 56 FK ссылок, статических проблем нет. Выполнение миграций на MySQL — `NOT_TESTED`. Пропуски 033–038 не заполнены.

## Ограничение оценки сервисов

В проекте есть два тестовых слоя. Современный `ServiceWorkbench\Executor` реально выполнил curated pipeline всех 35 сервисов. Отдельный более старый `OfflineEvidenceExecutors` имеет реальные mock fixture исполнители только для 4 сервисов (`rank_tracking`, `competitor_analysis`, `pagespeed`, `backlinks`); ещё 31 проверяется контрактно. Его отчёт `service_executor_matrix_v461.json` явно сохраняет это ограничение и `functional_e2e_verified: 0`.

Ни один из этих локальных тестов не доказывает настоящие ответы GSC/GA4/DataForSEO/Groq или внешних AI-провайдеров, запись/повторное чтение каждого результата из MySQL, платный запуск, клиентский browser journey либо закрытие всех 349 факторов. Реальные интеграции оставлены выключенными по текущим правилам проекта.

## Следующий порядок работ

1. Запустить `scripts/run_mysql_test_stack.ps1` на Windows с Docker Desktop/Engine либо Bash-эквивалент. Сначала чистая тестовая MySQL, затем apply/repeat/constraints/restore и DB-backed integration runner.
2. Разобрать MySQL/HTTP/финансовые отчёты; чинить каждый подтверждённый дефект и повторять регрессию.
3. Довести сквозные пользовательские сценарии 35 сервисов: БД save/read, ACL, представление, экспорт и recheck в браузере. Параллельно расширять mock adapters для оставшихся 31 legacy executor, не подменяя настоящие provider acceptance фикстурами.
4. Заполнить индивидуальную доказательную матрицу 349 факторов; сейчас **0/349** прошли полный lifecycle acceptance.
5. После отдельного разрешения/тестовых доступов провести sandbox-интеграции провайдеров и платежей, затем измерить себестоимость и целевую маржу 70%.
6. Проверить оригинальный V8.13 в браузере, мобильность/accessibility, backup/restore, нагрузку, release/rollback, затем провести ограниченный клиентский пилот.

**Вывод:** обходные проверки существенно расширили локальное покрытие и подтвердили больше сервисных алгоритмов без Docker. Они не заменяют недоступные здесь MySQL/DB-backed/браузерные интеграционные проверки. Производственный запуск не подтверждён; оценка остаётся **2/5**.
