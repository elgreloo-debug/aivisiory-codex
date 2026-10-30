# v483: виртуальный клиентский цикл сравнения A19 через HTTP

Дата: 28 октября 2026 г.

## Исправленные дефекты и развитие

Авторизованная HTTP-симуляция обнаружила две настоящие ошибки: comparison routes отсутствовали в общем `config/app_clean_routes_v119.json`, хотя были в Apache правилах, а GET-контроллер обращался к `ProjectComparisonReportStore` без импорта. Маршруты внесены в реестр, `public/.htaccess` пересобран, импорт добавлен. Проверка общего реестра, Apache правил и PHP dev router теперь согласована на 78 маршрутах.

На клиентском экране отображается изменение A19 между предыдущим и текущим сохранёнными сравнениями одной страницы: статус и число входящих ссылок. Переводы EN/RU/UA, безопасное экранирование, локальные POST с CSRF и переход к сохранённому результату включены в HTTP-симуляцию.

## Виртуальная симуляция и проверки

На временной изолированной MySQL 8.0.46:

- Полный integration gate: **15/15** сценариев PASS, включая миграции apply/repeat, wallet/parallel reserve/restore, auth/session, account, service workflow и comparison.
- Database comparison lifecycle: **9/9** — исходный/обновлённый snapshot, новая A19 версия, idempotency, project/user history scope.
- Авторизованный PHP HTTP клиентский сценарий: **10/10** — вход, форма проекта, CSRF POST, redirect на сохранённый отчёт, повторный POST с тем же report ID, открытие отчёта, A19 delta, EN/RU/UA, fail-closed неизвестного ID.
- PHP suite **390/390**; offline gate **22/22**; PHP lint **720/720**.
- View rendering/security/localization **13/13**; route registry/Apache parity **78**; JavaScript syntax PASS.

Симуляция использует реальные локальные HTTP-запросы и MySQL, но не браузер и не внешние сервисы.

## Что не подтверждено

Браузера нет, поэтому визуальное/mobile acceptance, клавиатурная проверка и сравнение с V8.13 ещё не пройдены. A19 анализирует выборку выбранных страниц, а не полный сайт. Полная сертификация остаётся 0/349 факторов и 0/35 сервисов. Production readiness `NOT READY`.
