# Приём уведомлений PayPal Live

Адрес для приложения AIVisiory в режиме Live — https://app.aivisiory.com/api/paypal/live/webhook. Настраивайте его только после размещения обработчика и проверки маршрута. Существующий /api/paypal/webhook относится к Sandbox. Подключение вебхука само по себе не создаёт заказы и не выполняет списаний в PayPal.

## Подключение

1. Перед установкой сделайте резервные копии файлов кабинета и базы. Убедитесь, что существуют wallet_accounts, wallet_ledger, wallet_topups и payment_webhook_events. Новые таблицы для этого изменения не нужны.
2. Проверьте в виртуальном хосте кабинета внутренний маршрут POST от корня домена к public/api/paypal-live-webhook.php. У проекта RewriteBase /aivisiory/. При установке в подпапку нужен отдельный маршрут от корня без внешнего редиректа. GET должен возвращать 405, POST при выключенном флаге — 404.
3. В Apps & Credentials → Live → AIVisiory → Live Webhooks проверьте, нет ли уже указанного адреса. Выберите Add Webhook при отсутствии регистрации. В Payments & Payouts нужны PAYMENT.CAPTURE.COMPLETED, PAYMENT.CAPTURE.PENDING, PAYMENT.CAPTURE.DECLINED, PAYMENT.CAPTURE.REFUNDED и PAYMENT.CAPTURE.REVERSED. Сохраните Webhook ID именно этой подписки.
4. В закрытом окружении PHP задайте PAYPAL_LIVE_CLIENT_ID, PAYPAL_LIVE_CLIENT_SECRET, PAYPAL_LIVE_MERCHANT_ID, PAYPAL_LIVE_WEBHOOK_ID, AIVISIORY_ENV=production и AIVISIORY_PAYPAL_LIVE_DB с точным именем рабочей базы. Используйте действующее подключение AIVISIORY_DSN. Флаги AIVISIORY_DISPOSABLE_DB и AIVISIORY_PAYPAL_SANDBOX_WEB должны быть выключены. Секреты нельзя записывать в репозиторий и логи.
5. Включайте AIVISIORY_PAYPAL_LIVE_WEBHOOK=YES только для подготовленного кабинета. Для отключения снимите этот флаг. Не удаляйте журнал операций. Перед открытием продаж проверьте доставку реального события и повторную доставку того же события по журналу PayPal и проводкам кошелька.

## Контракт и ограничения

- Серверный Live Checkout должен заранее создать намерение через WalletTopUpRepository::create с уникальным ключом live: плюс 32 случайных шестнадцатеричных символа. Заказ PayPal должен использовать PayPalOfflineContract::orderPayload, продавца из конфигурации и точную сумму USD. Сохраните ID через attachOrder до подтверждения покупателем. Создание и capture новых Live-заказов в интерфейсе этим изменением не включаются.
- Обработчик сверяет подпись через API PayPal Live. Для нового зачисления он запрашивает заказ, сверяет продавца, ссылку на пополнение, валюту, сумму и единственный завершённый capture. PENDING и DECLINED только регистрируются. При подтверждённом возврате списывается только разница. REVIEW требует ручной сверки.
- HTTP 204 означает обработку или повтор. Неверная подпись даёт 403, неверный формат — 400 или 415. Неподтверждённая операция, временная ошибка и REVIEW дают 503. При 503 проверьте соответствие заказа и состояние у провайдера до повторной доставки.
- Автотест tests/client_paypal_live_webhook.php использует одноразовую MySQL и имитацию API. Он не проверяет доступность домена, действительность ключей, доставку от PayPal или реальный платёж. Симулятор PayPal не поддерживает проверку подписи через verify-webhook-signature.
