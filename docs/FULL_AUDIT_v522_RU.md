# Глубокий аудит AIVisiory v522

30 октября 2026, Europe/Kyiv. Аудит выполнен по исходникам, конфигурациям, миграциям, локальным тестам и сохранённым evidence. Итог: **production для клиентов — NO-GO**. Это не означает синтаксическую или локальную неработоспособность: локальные проверки проходят, но они не доказывают достоверность результатов для реальных клиентов.

## Проверенная техническая база

| Область | Подтверждено | Практический предел |
|---|---|---|
| Код и схема | 42 миграции, PHP lint, неизменность утверждённых исходных требований | Пропуск 033–038 намеренный; production schema migration/rehearsal не проведены |
| Сервисы | 35 bounded local/adverse сценариев и 35 semantic local oracles PASS | Полная предметная приёмка 0/35 |
| Факторы | 18 threshold и 7 zero/unknown/duplicate boundary checks PASS | Полная предметная приёмка 0/349; 58 имеют ограниченные наблюдения, 291 не имеют независимого oracle |
| Импорт | CSV/canonical/native GSC/GA4 chunks, dedup, resume, ACL, TTL, context guards | Только supplied data; JSON UI до 16 MiB, aggregate-only отчёт |
| Сравнение | project/service/url/source/version/currency/period/scope guards | Нет полной приёмки методологических версий и разрезов крупных данных |
| Очередь/кошелёк | mock quote/reserve/run/review/refund и операторский аудит | Нет реального PSP, live price или provider refund |
| Backup | локальный AES-GCM snapshot/verify/isolated restore | Нет offsite, расписания, PITR, RPO/RTO и production restore drill |

## Выполненные в этом аудите проверки

1. `scripts/check_final_v520.py`: 12 gates PASS.
2. `tests/integration/import_retention_v521.php`: 9 checks PASS.
3. `offline_risk_gate_v444.py`: PASS; прямой SQL interpolation — 0, raw request output — 0.
4. `service_adverse_v517.php`: 35 adverse branches и 35 oversized inputs PASS.
5. `factor_boundaries_v517.php`: 18 threshold и 7 zero/unknown/duplicate checks PASS.
6. `operator_query_v518.php`: 18 checks PASS.
7. Ручная проверка risk signals: единственный `unserialize` находится в тесте и использует `allowed_classes=false`; единственный продуктовый `proc_open` использует `bypass_shell=true` в deadline supervisor.

Историческая база v520: 415 root PHP suites, 70 HTTP, 51 MySQL import и 246 Chromium checks PASS. Это ограниченная regression evidence, не полная клиентская сертификация.

## Подтверждённые дефекты и риски

### P0 — блокируют корректные клиентские результаты

1. **Нет принятой реальной интеграции GSC/GA4.** Код и протоколы содержат OAuth пути, но нет текущих credentials, разрешённых ресурсов, независимой проверки freshness, quota/retry/revocation и real-data acceptance. Импорт Google JSON — supplied data, а не подтверждённый ответ провайдера.
2. **Не доказана семантика сервисов и факторов.** Реестр `service_traceability_v36.json` помечает verification как `NOT_IMPLEMENTED`; локальное наличие кода/ID нельзя считать измерением. Результаты для клиентов нельзя позиционировать как полный SEO/marketing audit.
3. **Реальные платежи отсутствуют.** Production price registry не активирован; нет PayPal Sandbox/webhook signature/reconciliation/provider refund. Внутренний wallet refund не является возвратом через платёжного провайдера.

### P1 — существенно влияют на данные и эксплуатацию

4. **Импорт ограничен.** JSON читается целиком в браузере до 16 MiB; не поддержаны миллионные наборы, full breakdown, отрицательные net revenue, дробная атрибуция, все Google schemas/metrics/dimensions. Aggregate report хранит только totals и до 20 preview rows.
5. **Retention неполный.** Есть удаление completed import report и purge terminal import metadata, но нет утверждённого удаления project/account, legal hold, общей retention policy и проверенного lifecycle audit.
6. **Backup/DR неполны.** Нет cron, offsite, alerting, ключевой процедуры, PITR/failover, RPO/RTO и регулярного restore drill.
7. **Очередь доказана только локально.** Нет production process manager/global scheduler/multi-host recovery, длительной нагрузки на production-like ресурсах или подтверждённой DB/network fault recovery.
8. **Операторские большие архивы не приняты.** Нужны реальные объёмы, query plan/index tests, policy/category disputes и финансовая сверка.

### P2 — качество интерфейса и прозрачность

9. **V8.13 не принят целиком.** Нужны ручная visual acceptance клиентских/admin/blog страниц, mobile и Safari/Firefox checks, loading/offline/error states, keyboard/screen-reader/contrast audit.
10. **PDF не сертифицирован как accessible.** Unicode/export smoke checks есть; нет визуального approval всех 35 сервисов, reading order, tagged structure/PDF-UA и screen-reader acceptance.
11. **Причины сравнения технические.** Rules защищают от ложной сравнимости, но UI/PDF локализация всех reason codes ещё не завершена.
12. **Public endpoints нуждаются в едином header audit.** Частичные и public-render маршруты не все используют `Security::headers()`. Это не найденная XSS/CSRF уязвимость, но до production нужен единый CSP/HSTS/clickjacking/header policy review на маршрутах и reverse proxy.

## Что не является найденным дефектом

- Ошибка `getaddrinfo for mysql failed` была ошибкой локальной Docker-сети после восстановления runtime. Запуск MySQL/web восстановил тестовую сеть; повторные интеграционные проверки прошли.
- `unserialize` не используется продуктовым HTTP кодом; он присутствует в integration test с безопасным `allowed_classes=false`.
- 11 shell-execution совпадений из общего static gate не означают 11 небезопасных product paths: product supervisor использует `proc_open` с `bypass_shell=true`; остальные совпадения относятся к скриптам/тестам. Перед release требуется отдельный ручной review всех script boundaries.

## Условия, при которых результаты можно считать корректными

Сейчас результаты корректны только в заявленном scope: supplied/local data, явные limits/provenance, без причинных или live-provider claims. Чтобы результаты стали корректными для клиентов, для каждого сервиса и фактора нужны:

1. утверждённый источник и точное определение метрики;
2. независимые fixtures с ожидаемыми результатами и контрпримерами;
3. negative/empty/limit/timeout/source-unavailable scenarios;
4. provider freshness/scope/authenticity verification, где источник внешний;
5. traceability evidence → calculation → recommendation → UI/PDF → recheck;
6. ручная предметная приёмка владельцем продукта/экспертом.

## Полный путь до запуска

1. Реальные API/OAuth и acceptance на обезличенных production-like данных.
2. Последовательно сертифицировать 35 сервисов и 349 факторов, не повышая статус по наличию теста или ID.
3. Утвердить себестоимость/цены; пройти PayPal Sandbox, webhooks, reconciliation и provider refunds.
4. Доработать imports/history, включая streaming JSON, diagnostics, real corpus и large-data semantics.
5. Завершить V8.13, mobile, EN/RU/UA, accessibility и PDF/UA acceptance.
6. Утвердить lifecycle/retention/project/account deletion/legal policy.
7. Провести production-like chaos/load/DR/backup tests и подготовить monitoring/alerting/runbooks.
8. Настроить production domain/HTTPS/secrets/roles/mail/deploy/rollback и независимый security review.
9. Выполнить ограниченный пилот с согласованными клиентами и Go/No-Go review.

До выполнения этих пунктов не следует принимать деньги, обещать полноту SEO-результатов или выводить продукт в публичный клиентский доступ.
