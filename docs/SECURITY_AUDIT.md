# Безопасность v513 — границы проверки

Проверки выполнены только на disposable MySQL, тестовых accounts/projects и loopback/internal Docker HTTP. Evidence: final/http_auth.json, account_http.json, service_workflow.log, platform_admin_http.json, customer_settings_report_http.json, project_comparison_*.json; additional/results.json; factor-runtime-roundtrip.json.

Подтверждены конкретные проверки session rotation, TOTP, CSRF, проектного и пользовательского доступа, revoked membership, exports, prepared SQL paths, ограничений входа, XSS-sensitive rendered content и controlled HTTP/SSRF boundaries из существующих тестов. Добавлены exact report URL binding и строгий language-only breadcrumb query allowlist. display_errors/expose_php отключены для Apache. Секреты не включены в ZIP и Docker build context; локальные credentials находятся в исключённом .local.

Не проводился полный независимый pentest, полный production TLS/cookie/proxy/header audit, все file upload/native provider error paths или нагрузочная атака. Браузерный smoke не заменяет screen-reader/a11y/security приёмку всех экранов. Не объявлять систему полностью защищённой по этим результатам.
