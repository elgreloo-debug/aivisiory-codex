# AIVisiory v286 — текущий аудит и исправление

Источник: полный архив v285. ZIP распакован; исходники сохранены.

## Реально исправлено

- `tests/local_additional_v240.php`: устаревший тест ошибочно запрещал больше событий конверсии, чем сессий. GA4 может регистрировать несколько событий за сессию. Тест обновлён: такие события разрешены, но число `converted_sessions` по-прежнему не может превышать `sessions`.
- Проверка: 8/8 утверждений PASS, PHP lint PASS.

## Аудит доступных проверок

- PHP unit test files: 229; успешно: 214; неуспешно/заблокировано: 15. Это результаты данного окружения, а не универсальный показатель готовности.
- Неуспешные тесты требуют отдельного разбора; несколько из них блокируются отсутствием PHP DOM. `php -m` показывает отсутствие DOM и mbstring.
- Подтверждены тесты: conversion metrics v284, backlink evidence v280, keyword cluster v283, pagespeed lab v282, CTR interval v285.
- Реальные API, PayPal, SMTP не вызывались. Целевая MySQL, полноценные браузерные E2E и коммерческий workflow не сертифицированы.

## Вывод

**NOT READY FOR PRODUCTION.** Этот этап исправляет один реальный конфликт регрессионного теста и текущей корректной бизнес-логики. Не следует объявлять 35 сервисов или 349 факторов полностью готовыми. Приоритет: восстановить PHP DOM/mbstring в тестовом окружении, проверить все тесты, закрывать матрицу факторов с доказательствами и результатами в UI, затем кабинет и админку.

## Неуспешные тестовые файлы

- tests/http_evidence_v272.php
- tests/captured_page_report_v274.php
- tests/html_audit_v157.php
- tests/html_signals_scope_v161.php
- tests/service_semantics_v278.php
- tests/html_word_boundaries_v268.php
- tests/diagnostic_report_v272.php
- tests/prompt_boundaries_v271.php
- tests/crawl_policies_v273.php
- tests/local_report_view_v270.php
- tests/html_signals_v152.php
- tests/page_set_v275.php
- tests/page_report_pipeline_v153.php
- tests/html_css_visibility_v256.php
- tests/service_workbench_v276.php
