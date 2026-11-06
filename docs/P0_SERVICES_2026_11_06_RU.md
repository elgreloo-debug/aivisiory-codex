# Пакет P0: три сервиса

6 ноября 2026. Область: воспроизведение и исправление method-version mismatch в fix_verification; согласование технических ветвей и двух keyword workflows. Доказательства: `verification/p0-services-2026-11-06/receipt.json`. Это закрытие ограниченного пакета P0, не полная приёмка трёх сервисов.

## fix_verification

До исправления одинаковый HTML с новым page_seo baseline получал INCOMPARABLE/IDENTITY_MISMATCH по version (before-fix.json). Сравнивались метрики другого производителя с self::VERSION.

Теперь текущий HTML заново анализируется реальным сервисом baseline и сравниваются его фактические метрики/provenance/version. Версия baseline не копируется и не исправляется задним числом. Старые методы, несовпадающие project/URL/source/scope остаются INCOMPARABLE. Поддержаны baseline-производители page_seo, technical_seo, metadata, content, geo_readiness, schema, images, internal_links, indexability, robots_sitemap, mobile и broken_links; неподдержанный сервис не исполняется рекурсивно и остаётся несопоставимым.

В повторный анализ передаются только новые HTML/captures; прежние HTTP/crawl наблюдения не переиспользуются как свежие. Для page_seo разрешено сохранить ранее явно заданный brand reference, если новый reference не указан. Это reference, не повторное использование наблюдений. Сравнение HTML-диагностики и сравнение метрик остаются отдельными компонентами. Проект, saved URL и baseline ACL проверяет Store; raw report_id не подменяет разрешённый baseline.

Транспортная форма требует report_id; доверенный Executor может получить уже разрешённый baseline через context. Метод fix_verification: `fix-verification-20261106`.

## technical_seo и keyword_recommendations

Текущий ограниченный контракт: `config/service_p0_contracts_20261106.json`. FormSchemas получает из него ровно три technical_seo ветви (HTML, url_inventory, site_graph) и две keyword_recommendations ветви (URL/topic, start/end/rows). Дублирующие runtime-добавления форм удалены. Общий v511 остаётся историческим DRAFT; для этих трёх сервисов действует текущий override, без заявления полной приёмки.

Смешивание graph/inventory/HTML и неизвестные поля graph/inventory wrapper отклоняются. В HTML сохранена прежняя совместимость вспомогательных полей, которая явно описана как additionalProperties=true; это не строгая allowlist всех HTML-полей.

Keyword rows: до 300 записей, keyword, nullable volume/difficulty, intent и optional target_url. Строгие PHP integer/range/UTF-8/period проверки выполняют существующие validators. Неизвестные row поля и смешивание rows с URL/topic/HTML отклоняются. Кластеры — лексические connected components по Jaccard≥0,5; это не подтверждение intent, спроса, полезности или AI-генерации. Отсутствующие volume/difficulty остаются null; пустые rows дают NEEDS_DATA, не нулевой спрос.

URL/topic сохраняет TOPIC_WORKFLOW_ONLY. Если в форме выбрана сохранённая страница и url не передан, берётся её разрешённый URL из context. Явно некорректный url не заменяется. Новые версии: technical_seo `technical-seo-20261106-p0`, keyword_recommendations `kw-recommendations-20261106-p0`. Остальные сервисы сохраняют версии. Длина проверена относительно analyzer_version VARCHAR(40); миграций нет. Reserved _input_origin относится к transport metadata, не к отдельному бизнес-полю формы.

## Проверки и ограничения

- 87 unit-проверок: неизменный/изменённый HTML, старые методы, identity mismatch, branch mixing, отрицательные границы и независимые lexical oracles.
- 86 MySQL-проверок: шесть ветвей × три локали, сохранение/replay, owner/project/revocation, URL-bound baseline, immutable history и атомарный отказ.
- 75 Chromium-проверок: реальные формы → HTTP → MySQL, шесть ветвей × EN/RU/UK, labels, результаты и отсутствие старых URL/topic полей в rows-запросе. UA — существующий alias uk; полная кроссбраузерная доступность этим не заявляется.
- 54 проверки UI/PDF/reanalysis, девять Unicode PDF для fix и обеих keyword ветвей; это не полная визуальная/PDF-UA приёмка.
- Целевые прежние graph/inventory/workbench/comparison/fix integrity сценарии прошли. Полная регрессия и миллионный импорт не повторялись.

Диагностика сохранена: ошибка CDP-теста при повторном объявлении const исправлена изоляцией тестовых блоков; слишком длинная новая keyword version воспроизведена как PDO 1406/HTTP503 и исправлена коротким идентификатором без изменения БД. Повторены только затронутые проверки; неуспешные отчёты не переписаны. Временный loopback HTTP обслуживался существующим контейнером; новые образы и контейнеры не создавались. Собственные fixtures/session/temp очищены.

P0 помечен COMPLETE_BOUNDED_STAGE. Следующий пакет — P1, полный протокол независимых ожиданий по сервисам. Полные локальные критерии остаются открытыми до соответствующей приёмки. Полная готовность 0/35 и 0/349; bounded факторов 143, unproven 206. Внешние API, live-платежи и production не включались.
