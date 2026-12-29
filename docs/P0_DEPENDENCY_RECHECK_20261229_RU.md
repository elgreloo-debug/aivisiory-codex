# P0 — повторная диагностика зависимостей и подготовка GSC GEO — 29.12.2026

База: `40902d73c8709421f518ff39eb6c41d604870096`, ветка `AIVisiory.com_work_last`. Только частичный локальный снимок; 11 файлов, скрипт, матрица и review сверены с GitHub. Без затрат, production, платных CI, OAuth и реальных API-запросов.

## Результат P0

`python3 scripts/acceptance_kpi.py --sources-impact config/services.json public/analysis_workspace.php public/assets/js/service-workbench.js src/Research/Help.php src/ServiceWorkbench/Analyses.php src/ServiceWorkbench/FormSchemas.php src/ServiceWorkbench/Pdf.php src/ServiceWorkbench/ServiceJourney.php src/ServiceWorkbench/Text.php src/ServiceWorkbench/View.php tests/integration/local_browser_fixture.py`

| Файл | Stale service bindings | Stale factor bindings |
| --- | ---: | ---: |
| config/services.json | 34 | 55 |
| public/analysis_workspace.php | 2 | 310 |
| public/assets/js/service-workbench.js | 35 | 313 |
| src/Research/Help.php | 35 | 349 |
| src/ServiceWorkbench/Analyses.php | 35 | 65 |
| src/ServiceWorkbench/FormSchemas.php | 2 | 91 |
| src/ServiceWorkbench/Pdf.php | 35 | 349 |
| src/ServiceWorkbench/ServiceJourney.php | 35 | 313 |
| src/ServiceWorkbench/Text.php | 1 | 50 |
| src/ServiceWorkbench/View.php | 35 | 349 |
| tests/integration/local_browser_fixture.py | 0 | 12 |
| **Итого** | **249** | **2256** |

35 сервисов, 349 факторов, 384 уникальных записи stale; 280 + 1393 = 1673 исторических gate claims без двойного счёта. Exit 1 ожидаем: требуется review. 100% проверка выбранных 11 файлов не является 100% приёмкой. Отдельный диагностический проход по новой версии `public/assets/js/google-reports.js` обнаружил ещё одну stale-привязку (A01 уже stale, новых affected objects нет). Review и матрица не менялись. На точной ревизии 0/35 и 0/349 полностью подтверждены; это не процент реализованных функций.

## GSC: независимый контракт, не новый сервис

Google Search Central: https://developers.google.com/search/blog/2026/12/search-console-api-ai-platforms (09.12.2026). Добавлен отдельный ручной запрос `scope: generativeAi`, `type: web`, в уже существующем GSC-отчёте с действующим ограничением проекта/property/page и имеющимися проверками до и после запроса. Даты ограничены 18.05.2026. Только клики, показы, CTR; отсутствующие строки не заменяются нулём; нет позиции и запроса query, нет смешивания с обычным Search или заявлений о ChatGPT. Не суммировать с обычным отчётом; данные AI уже входят в него. Результат не сохраняется и не передаётся в общий скоринг. EN/RU/UA. Данные Google не запрашивались при разработке. Полное UI/OAuth и реальный ответ ещё не подтверждены.

## Проверки

- `python3 -m unittest discover -s tests -p test_acceptance_kpi.py -v` — 7/7 PASS.
- `node tests/google_generative_ai_contract.cjs` — 22 offline assertions PASS, фактические методы браузерного скрипта; не end-to-end.
- `node --check public/assets/js/google-reports.js`, `node --check public/assets/js/service-workbench.js`, `python3 -m py_compile scripts/acceptance_kpi.py tests/test_acceptance_kpi.py tests/integration/local_browser_fixture.py` — PASS.
- PHP CLI/MySQL/Docker отсутствуют. Локальное получение индексов APT не прошло TLS-валидацию; отключать проверку сертификатов нельзя. Полный checkout по прямому HTTPS также заблокирован TLS. Не запущены PHP, браузерный профиль, MySQL-транзакции, PDF, CI и провайдеры.

## Следующая приёмка

1. Изолированная среда PHP 8.x с PDO MySQL/DOM/mbstring, MySQL (не MariaDB), Chromium, требуемыми PDF-утилитами. Полный checkout exact SHA.
2. `php scripts/offline_package.php research-browser` и затем `php scripts/offline_package.php release-local` согласно актуальному списку профилей. Не запускать внешние API/платежи, CI только с отдельным разрешением.
3. По каждому пакету проверить позитивные, негативные, граничные, повторные, ACL и трёхъязычные сценарии, артефакты PDF; проверить GSC AI mock: ручной запуск, пустые и ошибочные ответы, смена ресурса/страницы, 401, отсутствие смешивания данных.
4. Восстановление review только по реальному доказательству и точной ревизии, не заменой хешей. Оставшиеся P0–P4 — по `LAUNCH_PRIORITY_PLAN_RU.md` и `COMPETITIVE_TECHNICAL_AUDIT_20261229_RU.md`. Статус коммерческого запуска NO-GO.
