# P0 — восстановление локального окружения и проверка PHP — 29.12.2026

Проверенная исходная ревизия: `4a4fa0af1dc9f40a7a53975a73d0101a670795ff`, ветка `AIVisiory.com_work_last`. Полный рабочий checkout (10 095 файлов), две дополнительные исторические ревизии для существующих тестов. Бюджет $0, без внешних API продукта, CI, платежей и production.

## Среда

- TLS: Git и APT используют уже предоставленный средой доверенный CA (`SSL_CERT_FILE`, `git -c http.sslCAInfo=…`, `apt-get -o Acquire::https::CaInfo=…`). Проверка сертификатов не отключалась. Индексы APT проверены пакетным менеджером; PHP распакован в приватный каталог без root и без системной установки.
- PHP 8.4.29: CLI, DOM, mbstring, PDO MySQL, curl, XML, zip, intl, GD, SQLite для существующих тестов. PHP-версия и расширения реально подтверждены. Приложение по-прежнему PHP/MySQL, без новых зависимостей приложения.
- Официальный MySQL Community Server 8.4.13 (пакет 8.4.13.1-1debian13): ключ Oracle с fingerprint `BCA43417C3B485DD128EC6D4B7B3B788A8D3785C`, проверена подпись InRelease и SHA256 Packages.gz, пять DEB совпали с SHA256 подписанного индекса. Бинарник запускает `--version`, InnoDB инициализируется в тестовой папке. **Runtime BLOCKED:** платформа запрещает AF_UNIX (`Operation not permitted`); сервер не смог открыть приватный сокет. Не подключались к другим хостам/БД, не обходили запреты. В runner добавлена ранняя диагностика сокета до создания БД, поддержка каталога сообщений MySQL 8.4 и 8.0; тест сохранения существующего файла PASS, доступность сокета BLOCKED (exit 77).
- Chromium 156.0.8078.159, Playwright 1.56.1 и axe-core 4.10.3 получены локально для тестов. Команда `--version` работала, но полноценный запуск Chromium тоже остановился на запрете UNIX-сокета/ptrace. Браузерная приёмка BLOCKED, не PASS. veraPDF 1.30.4 установлен из подписанного официального ZIP (fingerprint `13DD102B4DD69354D12DE5A83184863278B17FE7`), версия подтверждена. Реальный Safari/VoiceOver не подтверждены.

## Локальные проверки

| Проверка | Результат | Граница |
|---|---|---|
| `php scripts/local_ci.php service-pages` | PASS | 117 комбинаций 35 сервисов + 4 режима, EN/RU/UA, HTML/PDF структура, не браузер или PDF/UA |
| `php scripts/local_ci.php rules` | PASS | 66 PHP-наборов существующего workflow, включая 724 assertions diagnostic report |
| `php scripts/offline_package.php core` | 32/34 PASS, exit 1 | [Исходный JSON](../verification/local-runtime-20261229/core-summary.json); два исторических теста первоначально упали |
| `php tests/check_offline_plan.php` | 5/5 PASS после fetch `7cf15c92ebb536ac104d0c3743289a95bd860115` | original, missing, coverage, unsupported PASS, misbound. Исторический структурный контроль, не новая приёмка |
| `verify_launch_report` | FAILED в core: отсутствовало историческое дерево `16db543a…` | историческая ревизия получена; текущий строгий KPI всё равно exit 1 из-за stale review. Не считать отчёт приёмкой |
| 6 самостоятельных wallet-тестов | PASS | wallet_integrity_v144, wallet_integrity_hardening_v145, wallet_audit_strict_v260, wallet_ledger_order, wallet_reservation_v137, wallet_settlement_v140. Без MySQL runtime; не доказательство транзакций |
| `php scripts/local_ci.php wallet` | BLOCKED | MySQL не может создать локальный UNIX-сокет, новое предупреждение до инициализации БД |
| `node tests/google_generative_ai_contract.cjs` | 27/27 assertions PASS после воспроизведения дефекта | отклонение противоречивых clicks/impressions/CTR, округление допускается, без API и UI |
| `python3 scripts/acceptance_kpi.py` | exit 1 до и после изменений: 384 stale review | 0/35 сервисов, 0/349 факторов, 0/1746 критериев сервисов/факторов подтверждены на текущем коде. Не процент функциональной реализации |
| PDF catalog + extra, `pdf_catalog_order.php` и `pdf_other_modes.php` | PASS | 125 + 36 = 161 PDF; 328 + 74 = 402 страницы; структура, границы, локализованные колонтитулы, порядок чтения |
| `pdf_visible_words.php` после восстановления CMap Ghostscript | PASS | 161 PDF, 804 отрисованные страницы, 184878 областей слов с чернилами при 72/144 DPI; первоначально Ghostscript не находил CMap, Poppler отображал текст. Использованы системные CMap Poppler в приватной копии GS Resource, без изменения PDF-кода |
| `pdf_technical_values.php` + `pdf_review_packet.php`, main and extra | PASS | 161 PDF: нет новых сырых технических токенов; 161 синтетический отчёт индексирован для ручной визуальной проверки и диктора |
| veraPDF 1.30.4, `--flavour ua1` на синтетическом en-a01.pdf | FAILED | 105/106 правил, 847/848 проверок; не выполнено ISO 14289-1:2014 §5 test 1 (отсутствует декларация PDF/UA). Не добавлять декларацию без ручной проверки доступности. Не распространять результат на остальные отчёты |
| `node tests/integration/workbook_layout.cjs` | BLOCKED | Chromium запускается по версии, полноценный процесс запрещён сокетом |

## Следующее действие (P0)

Выполнить на изолированной Linux-среде с разрешённым UNIX socket и поддерживаемым Chromium; проверить `php tests/local_mysql_socket_preflight.php` (ожидается exit 0), затем `php scripts/local_ci.php wallet`, `research-db`, `research-browser` и завершить `php scripts/offline_package.php release-local` по актуальному SHA. `research-browser` — профиль local_ci.php, не offline_package.php. Реальные API не включать; браузерный Google-тест — только fixtures. Строгий зачёт по точной ревизии требует проверенного CI и независимого review, без переноса контрольных сумм. NO-GO для клиентов. Исторические review и матрица нетронуты.
