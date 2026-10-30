# AIVisiory v514 — аудит, исправления и очистка

**Заключение: NO-GO для клиентского production.** Выполнена новая проверка текущих исходников после v513, исправлены подтверждённые дефекты и устранено заполнение диска. Это не доказательство отсутствия всех возможных ошибок и не полная E2E-приёмка всех источников/факторов.

## 1. Что сделано в этом продолжении

1. Повторно изучены текущие AGENTS, незавершённые требования и исходники сравнения отчётов, метрик, финансовой конфигурации, Google transport, локальных processors, безопасности и UI.
2. Создан baseline исходников до изменений — verification/v514/baseline.json. Предыдущий ZIP v513 сохранён без изменений; исторические результаты v513 не выдаются за свежие.
3. Запущен полный PHP/offline/MySQL/HTTP набор; после нехватки диска и очистки повторён заново. В окончательном прогоне 400 PHP suites PASS, 0 FAIL/BLOCKED_ENV; 7 gates exit 0.
4. Проверены actual Chromium страницы и ошибки консоли, а не только наличие файлов/портов.
5. Подготовлены новые регрессионные тесты, автоматическое удаление временного браузера и новый отчёт/матрицы с прежними честными статусами полной приёмки.

## 2. Исправленные ошибки и недостатки

| ID | Найденная проблема | Исправление | Доказательство |
|---|---|---|---|
| 514-01 | Собственная CSP блокировала inline styles breadcrumbs административных страниц | Стили вынесены в same-origin breadcrumbs.css. Политика style-src self не ослаблена | Chromium EN/RU/UK, no SEVERE и computed display:flex, browser-security.json |
| 514-02 | Админка/клиентские общие шаблоны вызывали /favicon.ico 404 | Добавлен существующий локальный SVG favicon в PHP page heads и общие renderers | 214 customer browser checks, включая отсутствие CSP/resource ошибок |
| 514-03 | Выручка USD и EUR могла показываться как сопоставимое изменение | ReportComparison проверяет currency, в том числе unknown currency для денежных метрик, и раскрывает валюту в delta | tests/report_comparison_v514.php |
| 514-04 | Сравнение не учитывало проект и длительность supplied date range | Добавлена project identity и проверка period kind/валидности/одинаковой длительности date ranges | тот же тест: разные проекты/периоды не дают change |
| 514-05 | Повреждённый metric provenance мог вызвать неправильное сравнение/ошибку обращения к полям | Проверка array shape, неизвестных периодов, отсутствующих измерений; non-finite values отвергаются | regression boundaries |
| 514-06 | 100 и 100.0 после JSON roundtrip считались изменением только по PHP-типу | Семантическое числовое сравнение; boolean остаётся строго типизированным | отдельный assert в report_comparison_v514.php |
| 514-07 | Растущий ряд growth_opportunities всегда помечался REVIEW_DECLINE_OR_STAGNATION | Для наблюдаемого роста возвращается REVIEW_OBSERVED_GROWTH; прогноз/причинный эффект не заявляется | tests/data_and_pricing_v514.php |
| 514-08 | Повтор одинаковых GSC metric rows мог дублировать возможности/приоритеты | Повторы одного query/metrics/context отвергаются, разные контексты не смешиваются | duplicate evidence regression |
| 514-09 | Локальные эвристики не раскрывали собственную версию метода | LocalDataProcessors.VERSION и method_version в result; wrapper version v514 | regression и полная suite; нового global score нет |
| 514-10 | Повреждённый server pricing JSON выходил как JsonException вместо закрытого configuration state | FixedJobQuoteRegistry валидирует shape/JSON и выдаёт DomainException INVALID_PRICING_CONFIG; BillingPolicy показывает CONFIGURATION_BLOCKED | invalid JSON/null/list/services:null и пустой прайс в data_and_pricing_v514.php |
| 514-11 | Google adapter проверял размер после получения всего ответа в память | BoundedResponse ограничивает поток во время cURL transfer; approval/TLS/host gates сохранены | настоящий loopback HTTP: 100-byte response принят, 3 MiB без Content-Length остановлен при лимите 1024 bytes |
| 514-12 | Повторные прогоны оставляли тяжёлые Docker ресурсы и заполняли диск | Очистка и EXIT traps; up запускает только web/mysql, phpMyAdmin запускается явно; browser удаляет только созданные им временные сервисы | CLEANUP_v514_RU.md, final-state.json |

Точный список всех изменённых/добавленных файлов — verification/v514/CHANGED_FILES_v514.json. В предыдущем v513 уже исправлены keyword imports, общий HTML text pipeline, сохранение полного 349-factor report, exact report URL binding и восстановление approved homepage; они сохранены и повторно проверены, не выдаются за новые исправления v514.

## 3. Что проверено и с каким результатом

- **PHP:** 400 root test files PASS, 0 FAIL, 0 BLOCKED_ENV. Число файлов не равно числу assertions. Новые currency/project/period/growth/pricing tests проходят. Последнее уточнение числового сравнения дополнительно проверено отдельным запуском.
- **7 autonomous gates:** root PHP, offline gate, actual MySQL vendor, existing full MySQL/HTTP integration, 349-factor persistence, clean schema apply/repeat, partial-DDL recovery — все exit 0. Логи final/gate-*.log и gates.json.
- **MySQL:** сохранена disposable aivisiory_integration_test на MySQL 8.4.13; не MariaDB. Clean/repeat/schema/backup-restore/wallet concurrency/CSRF/auth/account/admin/project comparison/customer reports прошли. Никакой production-БД нет.
- **Браузер:** 3 admin locales без CSP/resource ошибок и с применённым CSS; 22 JavaScript/navigation checks; 214 authenticated customer checks (35 report types × три языка, project-scoped PDF links, wallet/mobile и no SEVERE console errors). No provider E2E claim.
- **HTTP transport:** actual local response-limit test без вызова Google/платных API. TLS и approvals не отключались.
- **Статическая проверка:** все 753 PHP-файла прошли lint, 121 Python-файл — AST parse, 771 JSON — parse в момент проверки; immutable prompt/design SHA-256 совпали. Финальные manifests дополнительно проверяются внутри ZIP.
- **Требования/реестры:** 35 сервисов, 349 факторов, 39 SQL, исходные prompts и V8.13 сохранены. Полная сертификация остаётся 0/35 и 0/349. Матрицы v514 содержат актуальную ссылку на проверки, но не повышают row acceptance только из-за общих тестов.
- **Очистка:** до восстановления/очистки доступного места не было. После удаления старых образов/cache/временных контейнеров — около 11 GB свободно вместо 0; конечная статистика в cleanup/final-state.json. Во время очередного прогона временное потребление больше, затем контейнеры удалены.

Первый v514 integration attempt оборвался на signup во время заполнения диска. После освобождения места тот же signup/account сценарий прошёл 61 assertion и полный integration gate завершился с exit 0. Первый расширенный browser check обнаружил недостающий favicon общего wallet renderer; он исправлен, окончательный browser check проходит. Неуспешные диагностические результаты не считаются PASS.

## 4. Очистка: что удалено и что сохранено

Удалены только подтверждённые ресурсы наших прогонов: три старых образа, build cache, временные browser/phpMyAdmin containers, Python bytecode, временный prototype DOM export, дублирующий local test binding и рабочие debug helpers. Helpers/логи без .env сохранены в проверенном infrastructure history ZIP. Подробный список — docs/CLEANUP_v514_RU.md и cleanup/*.json.

Сохранены исходники, все архивы/резервные копии, MySQL volume, active credentials, web/mysql, используемые проектом образы, SQL, спецификации, дизайн, нужные версии config/test fixtures и исторические evidence. Файлы не удалялись просто за старый номер версии: многие из них читаются текущим кодом и тестами. Служебные каталоги платформы не затрагивались.

## 5. Что остаётся сделать

### Требует реализации и предметной локальной приёмки

1. Завершить **Workbench report → linked billable job → quote/confirm/reserve/run/settle/release**, включая cancel/refund/replay/timeout. Сейчас локальные отчёты остаются NOT_BILLABLE; наличие wallet/job тестов не доказывает эту клиентскую связку.
2. Принять каждый из **35 сервисов** по отдельным success/empty/invalid/source unavailable/internal error/timeout/resource ветвям, источникам, provenance, рекомендациям, сохранению, UI/PDF и повторному анализу. Общие bounded paths/reads проверены; complete E2E не объявляется.
3. Предметно принять **349 факторов** на factor-specific datasets с независимыми expected outputs. Сохранность всех строк проверена; в прежнем контрольном HTML 38 локальных observations и 311 NOT_MEASURED. Это не количество всех полноценно реализованных факторов.
4. Закончить полную сверку provider-native CSV/JSON imports: units/dates/currency/duplicates/corruption/provenance, missing sources, историческая method/source/scope comparability.
5. Завершить единый metadata/JSON-LD/HTTP/PageSet evidence путь и проверку каждого factor/client/PDF/recheck контракта. Общий текстовый extractor уже выровнен; весь parser pipeline не объявляется единым по одному этому факту.
6. Провести полный visual/a11y/localization audit остальных публичных и приватных страниц, PDF, всех viewport/keyboard/screen-reader состояний. Главная V8.13 и перечисленные browser checks не заменяют эту приёмку.
7. Проверить production-like load/capacity, очереди/cron/SMTP, monitoring/alerts, реальные backup/recovery/rollback и эксплуатационные runbooks.

### Требует решения владельца, данных или отдельного разрешения

8. Подтвердить provider/model selection, costs, TTL, quotas, verified prices/markup/refund policy и фактическую 70% margin. Не считать пустой/DEMO прайс проверенным. Минимум пополнения $10 сохранён.
9. После отдельного разрешения провести реальные Groq/Claude/DataForSEO/Google OAuth/GSC/GA4 и PayPal sandbox tests. Credentials не равны разрешению. В этом продолжении реальные API/платежи не включались.
10. После технической/коммерческой приёмки провести пилот и отдельное решение GO. Production deployment и production данные требуют отдельного разрешения.

**Итог:** подтверждённые дефекты текущего прохода исправлены, перечисленные локальные тесты проходят, диск очищен. Утверждать «все ошибки проекта устранены» или «готов к клиентскому запуску» по этим данным нельзя.
