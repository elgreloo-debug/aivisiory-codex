# Краткий журнал Codex — 11 ноября 2026

## Последний этап: постоянная очередь Groq и атомарная финансовая связка

Реализованы GroqJobService/Runtime/Request/QuoteConsent, CLI `scripts/groq_worker.php`, миграции055/056 (применены только к disposable MySQL). API quote/confirm/status/cancel использует существующие session/CSRF/ACL; цена берётся из приватного серверного реестра, согласие HMAC связывает полный снимок цены/входа/запроса и срок15минут. Новая клиентская форма этих операций ещё не подключена.

Единственный claim; отмена до запуска; истечение очереди освобождает резерв; timeout/потеря worker → REVIEW_REQUIRED без автоматического повторного вызова. Новый путь коммитит **отчёт + wallet/ledger + SUCCEEDED вместе**. Fault ledger и дубликат provider ID откатывают отчёт и списание. Прямые wallet-маршруты не обходят очередь. Это заменяет прежний пробел атомарности для нового пути; исторический SandboxExecution остаётся отдельным тестом с разными транзакциями.

Lifecycle учитывает Groq: активная работа блокирует удаление, финансовая связь требует отдельной retention-процедуры; переходы берут общий lifecycle read-lock. Действующая policy version=data-lifecycle-groq-20261111. Автоматическое удаление не включено.

Проверки: новый core155assertions,consent12,route helper14;два worker10checks после lifecycle-lock;8затронутых Groq/Store/P1 suites,7finance suites и5lifecycle/core suites PASS. NativeP1 1176,Workbench201,adapter436unit/432MySQL,Store43 и старыйsandbox41 PASS в этом этапе. Несколько запусков отражают исправления/новую защиту, не сумму уникальных критериев. Исторические начальные FAIL сохранены. HTTP-сессия/CSRF новых операций отдельно не проходились; helper contract не заменяет HTTP/browser acceptance. [Receipt](../verification/groq-job-core-2026-11-11/receipt.json),[scope/остаток](GROQ_CLOSURE_RU.md),[инструкция](GROQ_RUNTIME_AND_RECONCILIATION_RU.md).

Production-вызовы и клиентские списания **выключены**; центральная ExternalIntegrationPolicy по-прежнему запрещает Groq. Все новые вызовы транспорта синтетические, real calls=0. Worker runtime: GROQ_SECRET_NOT_CONFIGURED. Настоящий invoice/usage-export отсутствует. Тариф20центов — fixture, не коммерческое решение. SUCCEEDED не означает полную смысловую приёмку; invoice_verified=false.

## Сохранённые доказательства

- Imported-advice9контрактов/EN/RU/UK/UA:517Chromium/HTTP/PDF checks ([receipt](../verification/groq-client-completion-2026-11-11/receipt.json));native-factor evidence из текста AI не создаётся.
- Реальные EN previews9/9,5480tokens без DB/billing ([receipt](../verification/groq-live-clients-2026-11-11/receipt.json)).
- Исторический адресный quality27/27 по последним применимым r3/r4/r5,3услуги×3языка×positive/negative/empty;39attempts,38reported usage=24327tokens,1HTTP429. Не единый запуск и не полная смысловая приёмка. Старые FAIL сохранены;редакторское замечание UA открыто ([receipt](../verification/groq-detail-r3-2026-11-11/receipt.json)). В этом этапе API не повторялись.
- Полная приёмка проекта **0/35 сервисов,0/349 факторов**,146bounded/203unproven ([r22](../verification/acceptance-control-2026-11-10-r22/summary.json)). Production NO-GO.

## Продолжение

Для нового пути: клиентский quote/consent/status/cancel UI и адресная HTTP/browser приёмка; доказательное ручное разрешение REVIEW_REQUIRED с атомарной финансовой связкой; supervisor/health/alerts. Затем реальный runtime-key, утверждённый тариф, проверка worker с Groq и подлинная invoice reconciliation;расширенная независимая смысловая/языковая и ручная UI/PDF/Safari/screen-reader приёмка. Не выдавать тестовый transport за live. Production не включать автоматически. Не повторять PDF35,миллионный импорт/общую регрессию без основания. Сохранять .local,секреты,backup и исторические receipts.
