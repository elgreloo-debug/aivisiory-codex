# Локальный инкремент v522.1

## Исправлено

1. Общая V8.13-оболочка внутренних публичных страниц теперь добавляет локализованную ссылку на FAQ в footer. Неизменяемый HTML prototype не редактировался.
2. Локальный HTTP-аудит подтверждает 84 из 84 статических публичных маршрутов EN/RU/UA: статус 2xx, `title`, `h1`, корректный `lang` и маршрут FAQ.
3. Добавлены EN/RU/UA-тексты причин несопоставимости отчётов и проверка, что неизвестный код причины остаётся видимым, а не подменяется ложным объяснением.
4. В пример операционного расписания добавлена безопасная задача очистки только terminal import metadata. Она не устанавливается автоматически и не удаляет completed reports.
5. Асинхронная выдача записей блога использует общий набор security headers; отдельный HTTP smoke подтверждает CSP, anti-framing и `nosniff` на публичной странице.
6. Серверный интерфейс workbench локализует причины несопоставимости метрик. Исходный reason code не меняется в сохранённых данных, поэтому сравнение и повторная проверка остаются воспроизводимыми.
7. Та же причина выводится понятным текстом в локальном PDF. Проверка проверяет финальный Unicode-поток PDF, а не только PHP mapping.
8. Динамический workbench локализует codes также в ранее сохранённых отчётах, не редактируя report JSON и не скрывая исходные данные.

## Проверено

- `scripts/check_final_v520.py`: 12 gates PASS.
- `tests/integration/import_retention_v521.php`: 9 checks PASS.
- `scripts/public_route_http_audit_v485.py`: 84 PASS, 0 FAIL.
- `tests/report_comparison_reason_text_v522.php`: PASS.
- `scripts/offline_risk_gate_v444.py`: PASS.
- `tests/integration/operations_v517.php`: 12 operational checks PASS.

## Не закрыто этим инкрементом

Это не заменяет предметную приёмку 35 сервисов и 349 факторов, streaming JSON, account/project deletion, PDF/UA, production scheduler, offsite backup, реальные API/OAuth, PayPal и пилот. Клиентский запуск остаётся NO-GO.
