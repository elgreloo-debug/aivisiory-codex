# AIVisiory v477 — расширение offline-путей GSC, AI mentions и PayPal

Дата: 28.10.2026

## Что добавлено

1. `OfflineServiceGateway::executeGoogleQueryMock()` теперь собирает page-scoped Search Console request и переводит синтетические query rows в контракт `gsc_query_metrics`. Fixture привязан к точному URL; даты/CTR/позиции/клики и impressions валидируются. Вызова OAuth, сети, БД и списания нет.
2. `OfflineGoogleMetricsAdapter` содержит request builder для GSC Search Analytics с фильтром страницы и датами fixture. Контракт явно указывает `send_allowed=false`.
3. `OfflineServiceGateway::executeAiMentionsTargetMetricsMock()` связывает DataForSEO LLM Mentions target-metrics шаблон, fixture, task echo и нормализатор. Результат ограничен агрегированными показателями поставщика. Поля произвольных prompts проверяются, но сами prompts не отправляются и не оцениваются. `service_contract_completed=false`.
4. `OfflineServiceGateway::executePayPalTopUpMock()` применяет существующую проверку суммы кошелька (минимум $10) и PayPal mock order/capture контракт. Фиктивное завершение не записывает средства в кошелек и не двигает реальные деньги.
5. `readiness()` отделяет synthetic provider fixtures, AI-preparation paths и unsupported prompt-level service behavior. Создан versioned manifest и fixture snapshot v477.

## Статус и ограничения

- Это подготовка адаптеров и контрактов для последующей Codex-фазы. Новый код не выполнялся и не проверялся.
- Тесты, PHP lint, HTTP, browser, MySQL, phpMyAdmin и внешние API не запускались согласно инструкции оставить тестирование на потом.
- OAuth, live GSC/GA4/PageSpeed, DataForSEO, Groq, Anthropic и PayPal sandbox/live не активированы.
- Данные v477 fixtures синтетические; PayPal fixture привязан к одному демонстрационному заказу, AI mentions — к `example.invalid`. Другие входы должны получить mismatch и требуют отдельной fixture/test case.
- AI mentions остается неполным: агрегированные provider metrics не соответствуют произвольному prompt-by-prompt `mention_evidence`.
- Клиентское отображение, tenant persistence, billing/reservation, recommendation и recheck не были подключены этими изменениями.
- Все 35 сервисов по-прежнему PARTIAL_UNVERIFIED. Сквозная сертификация факторов: 0/349.

## Файлы

- `src/Services/OfflineServiceGateway.php`
- `src/Google/OfflineGoogleMetricsAdapter.php`
- `src/Finance/PayPalOfflineContract.php`
- `src/Finance/WalletTopUpRepository.php` (использован только валидатор суммы)
- `src/Platform/OfflineProviderTransport.php`
- `config/provider_protocols_v477.json`
- `verification/v477/`
- `docs/SERVICE_API_PROTOCOL_GUIDE_v477_RU.md`
- `docs/REMAINING_TO_LAUNCH_v477_RU.md`
