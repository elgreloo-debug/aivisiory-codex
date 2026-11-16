# Проверенная локальная область HTTP framing

16 ноября 2026. Проверено на существующем PHP8.3/Apache image, временном web-контейнере с внутренней сетью и собственной fixture в disposable MySQL. Production, реальные API и списания не включались. Runtime-код endpoints не менялся: обнаруженные сценарии уже обрабатываются корректно.

| Endpoint | Проверенный положительный контроль | Отрицательный контроль |
|---|---|---|
| `/api/local-reports` | Полный JSON в нескольких HTTP chunks сохраняется один раз; тот же ключ через Content-Length и с JSON-пробелами возвращает replay200/тот же report_id | Недостающий хвост declared length до20.726s→422; ранний EOF length/chunked и обрезанный JSON→422 без нового отчёта |
| `/api/offline-jobs` | Полный chunked create metadata→201/CREATED, обычный cancel→200/REJECTED | EOF до declared length и отсутствие завершающего chunk→422, заданий0 |
| `/api/job-billing` | Полный quote в length/chunked доходит до действующего fail-closed409 без утверждённых цен | Неполные quote/confirm length/chunked→422 до финансовых изменений |

В local-reports matrix остаются ровно два валидных отчёта; после отрицательных входов дополнительного отчёта нет. Неполные frames проверяются с валидным JSON-префиксом, действующей тестовой сессией/CSRF и свежими ключами: отказ не маскируется неавторизованностью или replay. Ранние EOF укладывались в проверяемый локальный предел5s; это не SLA. JSON-пробелы учитываются в реальном Content-Length, но не создают новое бизнес-содержимое при повторе.

Offline/billing profile наблюдает количество своих jobs, wallet_accounts, billable_operations иwallet_ledger. При отрицательных create jobs0; при отрицательных quote/confirm остаётся только заранее созданный job. Кошельков/операций/ledger0 во всём профиле. Verified prices не подменялись: quote409 не является положительной приёмкой цен, согласия или резервирования. Test helper отказывается без disposable-флага и не удаляет fixture при неожиданном финансовом эффекте.

Профили:20 stalled-body,29 local matrix,29 jobs/billing checks PASS. Последняя local matrix повторена после выделения общего raw HTTP helper;20s timeout не повторялся, runtime endpoints не менялись. [Receipt](../verification/http-framing-2026-11-16/receipt.json). Собственные строки/session/env-files/контейнеры удалены; существующие сервисы не перезапускались. Новые images/volumes/DB не создавались. Длительная нагрузка, PDF и миллионные импорты не повторялись.

Scope не охватывает другие endpoints, сочетания конфликтующих headers, compressed input, proxy/HTTP2, физическую потерю сети/узла, CPU deadline/DB-loss во время вычисления и максимальные отчёты. Исторические caps исходников1,100,000/2,200,000/4096bytes не проходили новой граничной приёмки в этом профиле. Полная приёмка остаётся0/35 и0/349; NO_GO.
