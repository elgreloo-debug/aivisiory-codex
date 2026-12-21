# Кабинет AIVisiory · проверка перед запуском

Решение — NO-GO. Область проверки — демоданные, изолированная MySQL, PHP 8.4 и локальный Chromium. Изменения не затрагивают production. Положительный результат для отдельного сценария не подтверждает приёмку всего сервиса.

| № | Что проверено или изменено | Что ещё требуется |
|---|---|---|
| 1 | Девять заданий Groq, подтверждение цены, очередь, отмена, отзыв доступа и сверка. В [гонке](../verification/client-launch-20261221/queue-race.json) получен один отчёт с одним списанием. После [прерывания](../verification/client-launch-20261221/worker-interruption.json) повторная отправка заблокирована до проверки. | Приватный ключ у обработчика, актуальные тарифы, лимит и отдельный допуск реальных операций. |
| 2 | 625 проверок формата и содержания синтетических сценариев на трёх языках. Два [предыдущих живых примера](../verification/groq-seo-geo-demo-20261221/results.json) проверяли только заголовок и название бренда. | Проверка остальных типов ответов и экспертная оценка на согласованной выборке. |
| 3 | Проверены кнопки входа и регистрации, перенаправление, PKCE, отказ. После имитации подтверждённого профиля в MySQL создаются пользователь, рабочая область и один пустой кошелёк. Повторный вход сохраняет баланс. | Внешний вход и возврат Google на выбранный HTTPS-домен. |
| 4 | Доступы GSC/GA4 разделены по клиенту, проекту, пользователю и URL. Проверены отказ при отзыве и блокировка архива, tests/integration/google_project_reports.php. | Реальный OAuth и сверка метрик двух независимых аккаунтов. |
| 5 | tests/research_sandbox.php и tests/dataforseo_connection.php проверяют 10 маршрутов, 11 обменов на образцах, форматы и стоимость. | Тарифы, квоты и реальная выдача по разрешённым маршрутам. |
| 6 | В tests/service_workbench_v276.php проверены 35 сервисов и четыре режима. Для 117 комбинаций с языками сформированы HTML и PDF в tests/service_render_matrix.php. | Каждый сервис требует 10/10 критериев одной ревизии. |
| 7 | Каталог содержит 349 факторов. 324 синтетических сценария в scripts/run_factor_pairs.php --strict прошли. Сценарий и фактор — разные единицы учёта. | Для каждого фактора нужны 4/4 критерия. |
| 8 | Проверены показатели GSC/GA4, дробные события, точность распределения выручки, частичные отчёты, даты и границы HTTP. | Сверить с первоисточниками на тех же периодах и фильтрах. |
| 9 | 59 проверок сигналов очереди и 18 проверок отказа, восстановления и неопределённого состояния. При восстановлении БД сохраняется предупреждение LOW, если диску не хватает места. | Настроить планировщик, контроль повторов и оповещения на хостинге. |
| 10 | Проверены резерв, отмена, повтор, конфликт, защита от превышения и ручная сверка MySQL. | Утвердить реальные цены и провести сверку с платёжной системой. |
| 11 | tests/integration/account_http_v269.py читает ссылки из писем подтверждения и сброса после локального SMTP-приёмника. Отправитель в этом тесте — тестовый адаптер. | Рабочий SMTP-обработчик, отправитель, SPF/DKIM/DMARC, возвраты и доставка уведомлений клиенту. |
| 12 | Проверены 29 маршрутов в двух режимах импорта на трёх языках, 98 ссылок при смене проекта и история. | Проверка остальных экранов, длинных данных, пустых и ошибочных состояний. |
| 13 | Проверена генерация PDF и доступность маршрутов автоматическими тестами. | MANUAL_DEVICE_REQUIRED по [сценарию Safari](IPHONE_SAFARI_RU.md). Проверить вход, отказ, переход на панель, озвучивание и порядок чтения PDF/UA. |
| 14 | [Локальная нагрузка](../verification/client-launch-20261221/load.json) — четыре процесса, 48 уникальных отчётов, 288 проверок за 1,003 с. Пиковая память PHP 14 МиБ на процесс. | Замерить длительную нагрузку, очереди, p95 и расход памяти на целевой машине. |
| 15 | Проверены ограничения авторизации, сессий, разграничения проектов и хранения. Тестовый бюджет Groq запрещён в конфигурации веб-сервера. | Финальная проверка прав, TLS, секретов, журналов и резервных копий на хостинге. |
| 16 | BLOCKED_EXTERNAL. Есть предварительная проверка HTTPS и совпадения адреса возврата. | Подключить Hetzner и DNS, установить сертификат. |
| 17 | Применены миграции в пустую тестовую БД. Есть [порядок выкладки и отката](LOCAL_DEPLOY_ROLLBACK_20261116_RU.md). | BLOCKED_EXTERNAL для автоматического развёртывания. Выделить пользователя доставки, каталог релизов и отдельные права для миграций. |
| 18 | Локальное восстановление во временную БД проверяется в customer-recovery. | BLOCKED_EXTERNAL для зашифрованной внешней копии, её восстановления и замера RPO/RTO. |
| 19 | Сценарий регистрации, активации и восстановления запускается на временной БД. Путь до отчёта проверяет customer-path. | Повторить с внешними провайдерами и реальными разрешениями на закрытом стенде. |
| 20 | Приглашения не отправлены. | После снятия блокеров утвердить участников, тестовые лимиты и условия остановки. |

## Настройка после допуска владельца

* Серверу входа нужны AIVISIORY_GOOGLE_SIGNIN_APPROVED=YES, AIVISIORY_GOOGLE_CLIENT_ID, AIVISIORY_GOOGLE_CLIENT_SECRET и AIVISIORY_GOOGLE_LOGIN_REDIRECT_URI. Для рабочего домена укажите AIVISIORY_PUBLIC_URL в виде https://app.example.test/aivisiory и добавьте к нему /oauth/google/login-callback. Замените пример своим доменом. Доступ к статистике запрашивается отдельно.
* Для платной очереди в production требуются одновременно AIVISIORY_GROQ_JOBS_APPROVED=YES, AIVISIORY_GROQ_PRODUCTION_DISPATCH=ENABLED и AIVISIORY_GROQ_CUSTOMER_BILLING=ENABLED. Не включать до согласования цены и проверки стенда. Указать AIVISIORY_GROQ_CLIENT_PRICES_FILE и AIVISIORY_GROQ_PROVIDER_PRICES_FILE. В обработчике использовать новый GROQ_API_KEY_FILE с правами 0600 вне webroot. Запрещены тестовая БД и режим имитации. Серверы должны получать согласованный AIVISIORY_RATE_SECRET. Общие проверки других провайдеров остаются закрытыми.
* Перед выпуском выполнить php scripts/deployment_preflight_v278.php --pilot --database. Конфигурационная проверка не устанавливает TLS и не выдаёт разрешений.

## Повторная приёмка

[Проверяемая версия](https://github.com/elgreloo-debug/aivisiory-codex/commit/16db543a98d218f8ea5e2f414ca1ef28c0a3bc9e) · [Протокол 78 групп](../verification/rechecks/16db543a98d218f8ea5e2f414ca1ef28c0a3bc9e.json) · [Открытые критерии](OPEN_CRITERIA_RU.md)

В исходной версии строгая проверка отклонила 384 записи из-за изменённых зависимостей. Сверены предыдущие доказательства, изменения шести файлов, положительные и отрицательные сценарии и связанные запуски GitHub Actions. Это повторная техническая проверка Codex на демоданных в пределах прежних критериев.

| Область | До сверки | После сверки | Остаток |
|---|---:|---:|---|
| Сервисы | 0/350 | 280/350 | Во всех 35 сервисах нужны ручные проверки браузеров и доступности |
| Факторы | 0/1 396 | 1 393/1 396 | M11, M18, M22 требуют реальных обезличенных данных |
| Итого | 0/1 746 | 1 673/1 746 | 73 критерия |

Отдельно подтверждены 18 из 33 общих условий. Всего остаются 88 критериев. [Полный отчёт](LAUNCH_REPORT_RU.md) и [очередь работ](CLIENT_QUEUE_RU.md).

### Что изменилось

* Поиск в общем меню затронул 384 записи. [Тест](../tests/integration/service_menu_recheck.cjs) проверяет 35 сервисов и восстановление всех 88 ссылок при сбросе поиска. Пройдены 18 комбинаций Chromium, Firefox, WebKit, RU, UK, EN и ширин 390 и 1280 пикселей.
* Изменения рабочей области затронули 312 записей. [Проверка форм и отчётов](https://github.com/elgreloo-debug/aivisiory-codex/actions/runs/50811032190) дала 51 сценарий в каждом из девяти сочетаний языка и движка. Отдельно проверены разделение проектов, недоступные ссылки и возврат к истории.
* Перепроверены шаблоны входа, панели, SEO-действий и добавление истории исследований в политику хранения. [Регрессия CSP](https://github.com/elgreloo-debug/aivisiory-codex/actions/runs/50811135506) возникла в тесте, который считал внешний локальный файл встроенным кодом. В тест добавлены точная проверка обоих локальных файлов, проверка выражения nonce и четыре отрицательных примера. Снимки A27, A28, B18, D05, E01 проверяются также в six33 тем же тестом snapshot_batch.php с MySQL.
* Для общей матрицы обновлены протоколы удаления, резервирования, восстановления, импорта и локальной безопасности. [Восстановление](../verification/recovery-16db543a/review.json) заняло 6,806 с в изолированной базе. [Полная копия](../verification/backup-local-202612211330/review.json) проверена на миллионе тестовых строк.

### Границы проверки

Нет нового допуска к рабочим API, реальным клиентам и платным операциям. Автоматизация Linux не удостоверяет физический iPhone, VoiceOver или соответствие PDF/UA. Оба ручных критерия каждого сервиса остаются открытыми. Для M11 нужен экспорт Merchant Center, для M18 датированный остаток товаров, для M22 обезличенные события воронки покупки.

### Журналы групп

- [account-lifecycle](https://github.com/elgreloo-debug/aivisiory-codex/actions/runs/50811181581)
- [backlinks](https://github.com/elgreloo-debug/aivisiory-codex/actions/runs/50811085753)
- [backup-local](https://github.com/elgreloo-debug/aivisiory-codex/actions/runs/50806490608)
- [comparison-reports](https://github.com/elgreloo-debug/aivisiory-codex/actions/runs/50811054091)
- [customer-path](https://github.com/elgreloo-debug/aivisiory-codex/actions/runs/50806454844)
- [customer-recovery](https://github.com/elgreloo-debug/aivisiory-codex/actions/runs/50806461765)
- [dashboard-metrics](https://github.com/elgreloo-debug/aivisiory-codex/actions/runs/50806466899)
- [decline-acceptance](https://github.com/elgreloo-debug/aivisiory-codex/actions/runs/50811091490)
- [decline-pdf](https://github.com/elgreloo-debug/aivisiory-codex/actions/runs/50811105083)
- [decline-recovery](https://github.com/elgreloo-debug/aivisiory-codex/actions/runs/50811088313)
- [decline-source-ui](https://github.com/elgreloo-debug/aivisiory-codex/actions/runs/50811112373)
- [decline-workspace](https://github.com/elgreloo-debug/aivisiory-codex/actions/runs/50811096781)
- [factor-specifications](https://github.com/elgreloo-debug/aivisiory-codex/actions/runs/50806502270)
- [four33](https://github.com/elgreloo-debug/aivisiory-codex/actions/runs/50811080713)
- [history-presentation](https://github.com/elgreloo-debug/aivisiory-codex/actions/runs/50811160674)
- [import-factors](https://github.com/elgreloo-debug/aivisiory-codex/actions/runs/50811153847)
- [journey32](https://github.com/elgreloo-debug/aivisiory-codex/actions/runs/50811032190)
- [keyboard](https://github.com/elgreloo-debug/aivisiory-codex/actions/runs/50811120882)
- [mobile-webkit](https://github.com/elgreloo-debug/aivisiory-codex/actions/runs/50806473124)
- [page-factors](https://github.com/elgreloo-debug/aivisiory-codex/actions/runs/50811047321)
- [pdf-visual](https://github.com/elgreloo-debug/aivisiory-codex/actions/runs/50811173930)
- [queue-alerts](https://github.com/elgreloo-debug/aivisiory-codex/actions/runs/50806479094)
- [reauth](https://github.com/elgreloo-debug/aivisiory-codex/actions/runs/50811188267)
- [retention-access](https://github.com/elgreloo-debug/aivisiory-codex/actions/runs/50811129141)
- [service-rules](https://github.com/elgreloo-debug/aivisiory-codex/actions/runs/50806496540)
- [services32](https://github.com/elgreloo-debug/aivisiory-codex/actions/runs/50811040012)
- [seven33](https://github.com/elgreloo-debug/aivisiory-codex/actions/runs/50811060837)
- [shop33](https://github.com/elgreloo-debug/aivisiory-codex/actions/runs/50811073751)
- [six33](https://github.com/elgreloo-debug/aivisiory-codex/actions/runs/50811066566)
