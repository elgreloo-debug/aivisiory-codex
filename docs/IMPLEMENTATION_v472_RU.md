# Разработка AIVisiory v472

Дата: 28.10.2026. Рабочая копия продолжает v471 без перестройки проекта.

## Изменения

- В `src/Seo/HtmlSignals.php` удалено дублирующее построение markup observations, которое повторно обнуляло счётчики.
- Обнаружение контактных ссылок включает `/contact(s)` и контактный текст.
- Пустой `id` не считается действующей связью с `<label for>`.
- `aria-labelledby` учитывается для доступных имён форм и интерактивных элементов.
- Версии `MarkupFactorEvidence` и `FactorEvidence` повышены до v472.
- Добавлен `tests/test_markup_factor_evidence_v472.php`.
- Добавлены результаты и актуальные версии матриц в `verification/v472/`.

## Проверки

- Полный PHP test runner: 388 PASS / 0 FAIL / 0 BLOCKED_ENV.
- Offline gate: 22/22 PASS; PHP lint `src/` и `public/`: 276 файлов, 0 ошибок.
- Новый markup regression: 10 assertions PASS.
- Service pipeline fixtures: 35/35 позитивных, 35/35 отрицательных, 35/35 oversized проходят.
- Публичные локальные HTTP-маршруты: 75 PASS, 3 ENV_BLOCKED (блог требует MySQL), 0 FAIL.
- Статический SQL gate: 35 миграций, 63 оператора, 59 таблиц, 56 FK, 0 проблем; выполнение на MySQL не проводилось.

## Границы результата

Сертификация факторов — 0/349; MySQL daemon не запущен из-за запрета Unix socket, Docker API недоступен, Apache runtime и браузер заблокированы отсутствием рабочей конфигурации/бинарников. Поэтому сквозные DB, client browser, finance SQL и visual V8.13 проверки не пройдены. Production readiness не меняется: **NOT READY**.
