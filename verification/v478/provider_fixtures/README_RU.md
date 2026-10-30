# Provider fixtures v478

Все ответы — синтетические DEMO fixtures, перенесённые из v477 в versioned snapshot для offline adapters. Реальные credentials, API, OAuth, деньги, клиентские данные и network calls отсутствуют. Использовать только в будущих тестовых сценариях; не отображать как проверенные клиентские результаты и не тарифицировать.

Особые ограничения: Google Search Analytics query fixture привязан к URL `https://example.invalid/` и условному периоду; DataForSEO LLM Mentions fixture привязан к `example.invalid`; PayPal order/capture fixture — фиксированный mock order. Другие параметры не должны получать эти ответы как будто они соответствуют субъекту.
