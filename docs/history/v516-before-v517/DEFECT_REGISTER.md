# Исправленные дефекты v513

| ID | Сценарий и влияние | Исправленные файлы | Проверка |
|---|---|---|---|
| D01 | Импорт keyword rows отвергался INVALID_URL; Workbench и HTTP workflow не работали | src/ServiceWorkbench/Analyses.php | tests/keyword_recommendations_v513.php; service pipeline, semantics и MySQL workflow |
| D02 | Single-page/PageSet использовали разные правила текста, скрытого содержимого, scope и fingerprint | src/Seo/HtmlTextEvidence.php; HtmlSignals.php; TrustedVisibleText.php; HtmlEvidenceInput.php; src/PageSet/PageFeatures.php; src/Services/LocalPageAnalyzer.php | tests/shared_html_text_v513.php; HTML regressions, PageSet HTTP |
| D03 | ?lang в breadcrumbs ломал readiness/admin/support страницы | src/Navigation/Breadcrumbs.php | tests/breadcrumb_locale_v513.php; actual admin TOTP/support HTTP |
| D04 | Полный 349-factor report ~533 KB не помещался в 128 KB cap; история не сохраняла настоящий результат | src/Seo/PageCheckHistory.php | tests/integration/factor_persistence_v513.php; 349-row MySQL roundtrip; 2 MiB cap остаётся |
| D05 | Запись истории не связывала report.url с выбранным project URL в SQL | src/Seo/PageCheckHistory.php | exact URL mismatch и revoked membership rejection в том же MySQL тесте |
| D06 | Главная существенно отличалась от утверждённого V8.13 | src/ApprovedHome.php; src/PublicPage.php; content/public/approved_home_v813.json; public/assets/css/approved-home-*.css; public/assets/js/approved-home.js | actual original/app screenshots EN/RU/UA; сохранены прежние sections и tool links |
| D07 | V8.13 sample dashboard/table и русская tablet navigation переполняли экран | public/assets/css/approved-home-runtime.css | public browser widths 390/768/1280, без скрытия overflow |
| D08 | Favicon отсутствовал; внешний icon CDN создавал browser errors/offline-зависимость | src/PublicPage.php; src/Account/AccountPage.php; public/assets/favicon.svg; public/assets/vendor/simple-icons/* | 28/28 browser smoke; источники, лицензия и SHA в vendor/provenance.json |
| D09 | Billing description указывал запрещённый .php URL | src/ServiceWorkbench/BillingPolicy.php | endpoint приведён к /aivisiory/api/job-billing; реальные цены и dispatch не включены |
| D10 | Старые тесты ожидали unescaped routes, сплошную нумерацию SQL, старый redirect/версию, live probe и RU-текст в PHP-шаблоне | tests/clean_app_routes_v119.php; public_documentroot_routes_v120.php; offline_audit_v126.php; admin_locale_v490.php; provider_diagnostic_invalidation_v131.php; tests/integration/platform_admin_http_v486.py; project_comparison_store_v481.py; scripts/audit_offline_v127.php | Сохранены проверки registry parity, deny PHP, точной SQL inventory, локализации и fail-closed. Assertions не отключались |
| D11 | OAuth PKCE tests нельзя было выполнить независимо от production policy | src/Google/GoogleOAuth.php; GoogleSignIn.php; tests/google_oauth_v62.php; google_signin_v64.php | Pure prepareAuthorization без redirect/network; production begin по-прежнему EXTERNAL_INTEGRATION_NOT_APPROVED; scopes/replay/isolation сохранены |
| D12 | Policy masking мешал проверить URL/key/financial validation до транспорта | src/AI/GroqTransport.php; src/Google/GoogleOAuth.php; tests/groq_transport_boundary_v139.php | Локальная валидация до policy; policy до cURL; утверждённых провайдеров не добавлено |
| D13 | Cross-page тест ссылался на незагруженный TrustedVisibleText | tests/test_cross_page_factor_integration_v395.php | Полный PHP-прогон; добавлен require, проверки сохранены |
| D14 | Изменённый HTML method мог выглядеть совместимым со старым анализом | src/ServiceWorkbench/Executor.php; src/Seo/PageReportPipeline.php; LocalPageAnalyzer.php; PageFeatures.php; tests/page_report_pipeline_v153.php | Новые версии v513, общий fingerprint; старые отчёты не переписываются |
| D15 | Docker PHP показывал внутренние fatal traces в ответе | infra/dev-runtime.ini; infra/cloud-dev.Dockerfile | display_errors/expose_php выключены, logging включён; Apache smoke |

Полный список различий исходного архива и v513 дополнительно поставляется как patch/manifest. Исторические файлы verification/audit восстановлены после тестов; свежие результаты помещены в v513. Тесты не превращают локальную ограниченную реализацию в полную SEO/provider сертификацию.

# Инкремент v515

Полный список новых исправлений, включая report/job bridge, повтор подтверждения, refunds/ledger audit, точный expiry, sentence boundaries, missing N11/N15 evidence, sample scope comparison, CSV precision, два потерянных public routes и права Apache: `AUDIT_v515_RU.md`, пункт 1. Проверки: `verification/v515/`. Старые записи выше сохранены как история v513/v514; текущий список незавершённых задач — `LAUNCH_BLOCKERS.md`.

# v516

Новые доработки и исправления: AUDIT_v516_RU.md, раздел2. Основные: hard deadline вместо моделируемого timeout; large input schema+code; recheck key reset; native import/context/shape validation; WebP/AVIF counts и честный supplied HTML provenance; live result/refund UX; читаемые PDF; restore-prefix test privileges. Каждое подтверждение ограничено evidence из verification/v516. Полный service/factor certificate отсутствует.
