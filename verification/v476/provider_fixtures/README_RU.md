# Фикстуры API v476 — только для будущих автономных тестов

Все примеры в каталоге синтетические, имеют метку DEMO и не подтверждают доступ к API, актуальную цену, правдивость SEO-метрик или готовность production. Их нельзя сохранять как клиентские VERIFIED-результаты, использовать для списания или показывать без маркировки.

Тестовые контракты сверяются с config/provider_protocols_v476.json и src/Platform/ProviderProtocolContracts.php. Перед интеграцией разработчик должен повторно проверить официальную документацию, модель/версию API, схемы, квоты и фактический тариф.

- groq_chat_completion.json, anthropic_message.json: формат генерации и usage; groq_error.json и anthropic_error.json — только синтетические HTTP 429.
- dataforseo_search_volume.json, dataforseo_keyword_ideas.json, dataforseo_serp.json, dataforseo_backlinks.json, dataforseo_ai_mentions.json:  envelope v3 с кодом ответа, task status, результатами и cost=0 только как synthetic fixture.
- google_gsc_rows.json, google_gsc_empty.json, google_ga4_rows.json: разные даты/ключи; пустой ответ не интерпретируется как нулевой трафик.
- pagespeed_success.json, google_api_error.json: минимальный профиль ответа и отказ.
- paypal_order_mock.json, paypal_capture_mock.json, paypal_webhook_mock.json: контрактные формы без подключения к PayPal и без реальных денег.

Дополнительно: google_token_exchange.json, google_token_refresh.json, google_userinfo.json, google_gsc_sites.json и google_ga4_account_summaries.json содержат фиктивные OAuth-токены/ресурсы. Ни один token из этих примеров не действителен. DataForSEO keyword-ideas, LLM mentions и error fixtures упражняют shape/errors, не коммерческое acceptance.
