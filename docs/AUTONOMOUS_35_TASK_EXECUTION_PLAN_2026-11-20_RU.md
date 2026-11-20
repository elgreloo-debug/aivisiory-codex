# Автономная приёмка AIVisiory — исполняемый план (20.11.2026)

Ветка: `AIVisiory.com_work_last`. Запрещено удалять сервисы/факторы, менять v8.13, EN/RU/UA, wallet pay-as-you-go, выдавать mocks за live. Цель — **100% закрытие доказуемых автономных контрактов**, а не production-ready без API.

## Правило зачёта
Задача закрыта только при наличии: (1) точного контракта и границ, (2) реального кода, (3) независимого expected-result oracle, (4) положительного и отрицательного тестов, (5) evidence на HEAD, (6) CI PASS. Наличие файла/ID или успешный smoke-test — недостаточно. Для внешнего источника `NOT_MEASURED` допустим как **корректный отказ**, но не как сертифицированное измерение.

## Порядок и 35 задач
| № | P | Задача | Автономный результат | Статус на старте |
|---|---|---|---|---|
| 01 | P0 | Матрица 35 сервисов | 35 отдельных контрактов + provenance | PARTIAL |
| 02 | P0 | Алгоритмы сервисов | Независимые входы/ожидания для каждого локального пути | PARTIAL |
| 03 | P0 | Матрица 349 факторов | 349 трассируемых контрактов, не фиктивные PASS | PARTIAL |
| 04 | P0 | Независимые эталоны | Границы, единицы, oracle, anti-regression | PARTIAL |
| 05 | P0 | Рекомендации | Проверка finding→recommendation и приоритета | PARTIAL |
| 06 | P0 | Полный E2E анализ | input→evidence→report→history→recheck | PARTIAL |
| 07 | P0 | Ошибки | empty/invalid/timeout/oversize/failure | PARTIAL |
| 08 | P0 | ACL | tenant/project/user/role/revocation все маршруты | PARTIAL |
| 09 | P0 | Wallet | quote→confirm→reserve→run→charge/release | PARTIAL |
| 10 | P0 | Идемпотентность | double-charge, concurrency, retry, rollback | PARTIAL |
| 11 | P0 | Worker/queue | claim, lease, crash, replay, recovery | PARTIAL |
| 12 | P0 | MySQL/migrations | fresh/repeat/rollback/restore | PARTIAL |
| 13 | P0 | Security | XSS/CSRF/SQLi/SSRF/secret/access | PARTIAL |
| 14 | P0 | Импорт | CSV/TXT/XLSX/JSON и лимиты | PARTIAL |
| 15 | P1 | Offline GSC/GA4 | fixtures, provenance, sampling, money | PARTIAL |
| 16 | P1 | Сравнение | comparable/incomparable, replay, precision | PARTIAL |
| 17 | P1 | Межстраничные сервисы | links/gap/cannibalization graph + oracle | PARTIAL |
| 18 | P1 | PDF | content/evidence/locales/accessibility | PARTIAL |
| 19 | P1 | Кабинет | browser end-to-end все supported states | PARTIAL |
| 20 | P1 | Админка | role/finance/audit/pricing/operator paths | PARTIAL |
| 21 | P1 | EN/RU/UA | routes/errors/reports/RTL not required | PARTIAL |
| 22 | P1 | V8.13 | immutable hash + visual desktop/mobile acceptance | PARTIAL |
| 23 | P1 | Блог | DB sorting/show-more without reload, SEO | PARTIAL |
| 24 | P1 | Accessibility | keyboard/focus/contrast/labels/PDF | NOT_CERTIFIED |
| 25 | P1 | Cost contracts | DEMO vs verified; fail closed on UNKNOWN | PARTIAL |
| 26 | P1 | Audit logs | traceability, redaction, failure diagnosis | PARTIAL |
| 27 | P1 | Backup/restore | integrity, restore drills, permissions | PARTIAL |
| 28 | P1 | Fault injection | PHP/DB/worker/disk/network simulations | PARTIAL |
| 29 | P1 | Load boundaries | time/memory/size/queue/HTTP limits | PARTIAL |
| 30 | P1 | CI regression | every corrected defect guarded; green HEAD | PARTIAL |
| 31 | P2 | Requirements traceability | source→code→oracle→evidence for each row | PARTIAL |
| 32 | P2 | Fresh install | disposable PHP/MySQL/Apache environment | PARTIAL |
| 33 | P2 | Deploy configuration | permissions, secrets, safe defaults, rollback | PARTIAL |
| 34 | P2 | Runbooks | install/restore/upgrade/incident reproducible | PARTIAL |
| 35 | P2 | Final autonomous acceptance | 34 previous gates + signed HEAD receipt | NOT_CERTIFIED |

## Полностью автономно / частично
**Возможна полная автономная приёмка**: локальная PHP/MySQL бизнес-логика, импорты поддержанных форматов, UI/PDF, безопасность локальных маршрутов, очереди, миграции, backup/restore в disposable environment, требования и CI — только по объявленным контрактам и лимитам.

**Частичная без API**: факторы, требующие live GSC/GA4/SERP/AI; OAuth; Groq; DataForSEO; PayPal webhook/refund; реальная себестоимость; production monitoring, RPO/RTO, нагрузка и безопасность целевого хостинга. Для них нужны mock/contract gates и явный BLOCKED_LIVE, без выдуманных PASS.

## Этапы выполнения
A. P0: №01–14; вначале сертифицировать **один** пилотный сервис со всеми автономными критериями; затем остальные. B. P1: №15–30. C. P2: №31–35. После каждого исправления — targeted test, CI, матрица статусов. Любой провал оставляет пункт OPEN, а не удаляет тест.

## Начальная точка
HEAD до плана: `140188f505da6993c0e61aa235a81b58e1860cee`. Предыдущие CI на `53e4173cc717ea2bec5ad3f5cdb532bdfdc26065`: 7/7 jobs SUCCESS. Отчёт `verification/ci/SERVICE_READINESS_ASSESSMENT_2026-11-20_RU.md`; исходные матрицы `verification/v513/`, обновлённые `verification/v520/`. Полностью сертифицировано 0/35 и 0/349. Статусы PARTIAL — не зачёт.

**Прогресс этого этапа: 0/35 полностью закрытых пунктов; +0 полностью сертифицированных сервисов.**
