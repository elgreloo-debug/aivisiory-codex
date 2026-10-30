# Порядок разработки и проверок

**Этап 0. Контракты и контент (сейчас):** сверить 35 сервисов с 46+ маршрутами и экранами, утвердить схемы входа/выхода/цен, подготовить полный SEO-контент EN/UA/RU и 18 редакционно утверждённых статей с оригинальными изображениями. Gate: нет unmapped сервисов и черновиков, все переводы полны.

**Этап 1. Фундамент PHP:** front controller, роутер, сессии, RBAC/tenant, миграции и seed, CSRF, CSP, логирование, PHP-only PDF, очереди. Gate: unit + MySQL integration + cross-tenant negative tests.

**Этап 2. Публичный сайт:** строго V8.13, адаптивность, контент, SEO, блог из MySQL, server-side pagination, «Показать ещё». Gate: visual regression по V8.13, Lighthouse, SEO/hreflang, keyboard/mobile, DB pagination tests.

**Этап 3. Внутренняя админка:** users/projects, provider quotas, versions of cost/price, margin, billing, audit, queues, support. Gate: admin RBAC and finance invariants.

**Этап 4. Клиентский кабинет:** проект/URL, отчёт, приоритетные рекомендации, GSC/GA4, изменения после правок, баланс, все таблицы server-side. Gate: user journey, real MySQL and tenant isolation.

**Этап 5. SEO-сервисы и интеграции:** deterministic local checks first, safe fetch, PageSpeed, GSC/GA4, DataForSEO, AI, evidence, caching, quotes. Gate: provider fixtures, accuracy and cost ceilings.

**Этап 6. PayPal/production readiness:** immutable quote→reserve→run→settle→charge→release, webhook idempotency, reconciliation, backups, retention, security penetration checks, production config. Gate: zero critical/high issues and tested restore; real end-to-end tests.

**Localhost verification:** Windows XAMPP PHP/MySQL/Apache, migration dry-run and rollback strategy, seeded test tenants, HTTP integration tests, Playwright/manual browser flows where available, responsive visual review, failure injection, no credentials shared in chat. API credentials configured locally at relevant stage.
