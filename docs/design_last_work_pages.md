# design_last_work — реестр страниц (первичная сверка)

Источники: config/routes.json, config/app_clean_routes_v119.json, content/blog/seed_18_drafts.json. Не считать реестр окончательным: проверить public/index.php, router.php, все PHP-шаблоны, параметры вкладок, требования и роли. Технические endpoints не требуют отдельного PNG, но их пользовательские состояния проверяются. Каждый уникальный экран: desktop/mobile PNG, EN/RU/UA проверка, статус и evidence. Все макеты пока не подтверждены.

| URL | Зона | Источник | Тип |
|---|---|---|---|
| /{lang}/ | public | PublicHome | screen candidate |
| /{lang}/features | public | FeatureIndex | screen candidate |
| /{lang}/features/competitor-analysis | public | FeatureLanding | screen candidate |
| /{lang}/blog | public | BlogIndex | screen candidate |
| /{lang}/pricing | public | Pricing | screen candidate |
| /login | auth | Login; public/login.php | screen candidate |
| /dashboard | customer | Dashboard; public/index.php | screen candidate |
| /api/impact | customer | ImpactEndpoint; public/api/impact.php | technical/action — verify UI states |
| /account/admin | operations | AdminDashboard; public/admin.php | screen candidate |
| /{lang}/about | public | PublicPage | screen candidate |
| /{lang}/contact | public | PublicPage | screen candidate |
| /{lang}/privacy | public | PublicPage | screen candidate |
| /{lang}/terms | public | PublicPage | screen candidate |
| /{lang}/faq | public | PublicPage | screen candidate |
| /{lang}/blog/{slug} | public | BlogRepository | screen candidate |
| /{lang}/register | public | register.php | screen candidate |
| /dashboard/projects | customer | public/index.php; public/index.php | screen candidate |
| /dashboard/projects/{id} | customer | public/analysis_workspace.php; public/project_route.php | screen candidate |
| /dashboard/pages | customer | public/analysis_workspace.php; public/analysis_workspace.php | screen candidate |
| /dashboard/pages/{id} | customer | public/page_report.php; public/page_report.php | screen candidate |
| /dashboard/recommendations | customer | public/index.php; public/index.php | screen candidate |
| /dashboard/keywords | customer | public/index.php; public/index.php | screen candidate |
| /dashboard/competitors | customer | public/index.php; public/index.php | screen candidate |
| /dashboard/integrations/google | customer | public/index.php; public/index.php | screen candidate |
| /dashboard/monitoring | customer | public/analysis_workspace.php; public/analysis_workspace.php | screen candidate |
| /dashboard/reports | customer | public/index.php; public/index.php | screen candidate |
| /dashboard/history | customer | public/analysis_workspace.php; public/analysis_workspace.php | screen candidate |
| /dashboard/wallet | customer | public/wallet.php; public/wallet.php | screen candidate |
| /dashboard/transactions | customer | public/wallet.php; public/wallet.php | screen candidate |
| /dashboard/settings | customer | public/settings.php; public/settings.php | screen candidate |
| /dashboard/support | customer | public/support.php; public/support.php | screen candidate |
| /dashboard/notifications | customer | public/notifications.php; public/notifications.php | screen candidate |
| /api/tables/{dataset} | customer | public/api/tables.php; public/api/tables.php | technical/action — verify UI states |
| /admin/users | operations | PlatformOperationsReadOnly; public/platform-admin/operations.php | screen candidate |
| /admin/projects | operations | PlatformOperationsReadOnly; public/platform-admin/operations.php | screen candidate |
| /admin/services | operations | PlatformOperationsReadOnly; public/platform-admin/operations.php | screen candidate |
| /admin/readiness | operations | platform-admin/readiness.php; public/platform-admin/readiness.php | screen candidate |
| /admin/providers | operations | platform-admin/providers.php; public/platform-admin/providers.php | screen candidate |
| /admin/costs | operations | PlatformOperationsReadOnly; public/platform-admin/operations.php | screen candidate |
| /admin/billing | operations | PlatformOperationsReadOnly; public/platform-admin/operations.php | screen candidate |
| /admin/paypal | operations | platform-admin/paypal.php; public/platform-admin/paypal.php | screen candidate |
| /admin/jobs | operations | PlatformOperationsReadOnly; public/platform-admin/operations.php | screen candidate |
| /admin/security | operations | PlatformOperationsReadOnly; public/platform-admin/operations.php | screen candidate |
| /admin/support | operations | public/platform-admin/support.php; public/platform-admin/support.php | screen candidate |
| /admin/audit | operations | PlatformOperationsReadOnly; public/platform-admin/operations.php | screen candidate |
| /admin/reports | operations | PlatformOperationsReadOnly; public/platform-admin/operations.php | screen candidate |
| /{lang}/features/ai-seo-analysis | public | FeatureLanding | screen candidate |
| /{lang}/features/ai-visibility | public | FeatureLanding | screen candidate |
| /{lang}/features/backlink-analysis | public | FeatureLanding | screen candidate |
| /{lang}/features/content-analysis | public | FeatureLanding | screen candidate |
| /{lang}/features/google-analytics | public | FeatureLanding | screen candidate |
| /{lang}/features/google-search-console | public | FeatureLanding | screen candidate |
| /{lang}/features/internal-linking | public | FeatureLanding | screen candidate |
| /{lang}/features/keyword-rank-tracking | public | FeatureLanding | screen candidate |
| /{lang}/features/keyword-research | public | FeatureLanding | screen candidate |
| /{lang}/features/meta-tags | public | FeatureLanding | screen candidate |
| /{lang}/features/pagespeed | public | FeatureLanding | screen candidate |
| /{lang}/features/seo-monitoring | public | FeatureLanding | screen candidate |
| /{lang}/features/seo-page-analysis | public | FeatureLanding | screen candidate |
| /{lang}/features/seo-reports | public | FeatureLanding | screen candidate |
| /{lang}/features/technical-seo | public | FeatureLanding | screen candidate |
| /admin/login | platform | PlatformAdminLogin; public/platform-admin/login.php | screen candidate |
| /admin | platform | PlatformAdminHome; public/platform-admin/index.php | screen candidate |
| /admin/logout | platform | PlatformAdminLogout; public/platform-admin/logout.php | technical/action — verify UI states |
| /{lang}/features/keyword-recommendations | public | FeatureLanding | screen candidate |
| /{lang}/features/post-fix-impact | public | FeatureLanding | screen candidate |
| /admin/refunds | operations | public/platform-admin/refunds.php; public/platform-admin/refunds.php | screen candidate |
| /batch-imports | customer | public/batch_imports.php; public/batch_imports.php | screen candidate |
| /api/batch-imports | customer | public/api/batch_imports.php; public/api/batch_imports.php | technical/action — verify UI states |
| /blog-sitemap.xml | public | BlogSitemap; public/blog_sitemap.php | technical/action — verify UI states |
| /account-security | customer_or_api | public/account_security.php | screen candidate |
| /action-progress | customer_or_api | public/action_progress.php | screen candidate |
| /admin-logins | customer_or_api | public/admin_logins.php | screen candidate |
| /admin/pricing | platform_owner | public/platform-admin/pricing.php | screen candidate |
| /ai-demo | customer_or_api | public/ai_demo.php | screen candidate |
| /analysis-workspace | customer_or_api | public/analysis_workspace.php | screen candidate |
| /api/ai/offline-demo | customer_or_api | public/ai_offline_demo.php | technical/action — verify UI states |
| /api/blog/more | customer_or_api | public/blog_more.php | technical/action — verify UI states |
| /api/google/metrics | customer_or_api | public/google_metrics.php | technical/action — verify UI states |
| /api/growth/actions | customer_or_api | public/growth_actions.php | technical/action — verify UI states |
| /api/growth/impact | customer_or_api | public/growth_impact.php | technical/action — verify UI states |
| /api/growth/opportunities | customer_or_api | public/growth_opportunities.php | technical/action — verify UI states |
| /api/job-billing | customer_or_api | public/api/job-billing.php | technical/action — verify UI states |
| /api/local-analyze | customer_or_api | public/api/local_analyze.php | technical/action — verify UI states |
| /api/local-reports | customer_or_api | public/api/local_reports.php | technical/action — verify UI states |
| /api/offline-jobs | customer_or_api | public/api/offline-jobs.php | technical/action — verify UI states |
| /api/project-urls | customer_or_api | public/api/project_urls.php | technical/action — verify UI states |
| /demo-prices-admin | customer_or_api | public/demo_prices_admin.php | screen candidate |
| /fix-verification | customer_or_api | public/fix_verification.php | screen candidate |
| /forgot-password | customer_or_api | public/forgot_password.php | screen candidate |
| /google-connect | customer_or_api | public/google_connect.php | screen candidate |
| /google-link-start | customer_or_api | public/google_link_start.php | technical/action — verify UI states |
| /google-login-start | customer_or_api | public/google_login_start.php | technical/action — verify UI states |
| /google-resources | customer_or_api | public/google_resources.php | screen candidate |
| /google-unlink | customer_or_api | public/google_unlink.php | technical/action — verify UI states |
| /local-page-workspace | customer_or_api | public/local_page_workspace.php | screen candidate |
| /logout | customer_or_api | public/logout.php | technical/action — verify UI states |
| /oauth/google/callback | customer_or_api | public/google_callback.php | technical/action — verify UI states |
| /oauth/google/login-callback | customer_or_api | public/google_login_callback.php | technical/action — verify UI states |
| /page-check | customer_or_api | public/page_check.php | screen candidate |
| /page-check-diff | customer_or_api | public/page_check_diff.php | screen candidate |
| /page-check-enqueue | customer_or_api | public/page_check_enqueue.php | technical/action — verify UI states |
| /page-check-history | customer_or_api | public/page_check_history.php | screen candidate |
| /page-check-job | customer_or_api | public/page_check_job.php | screen candidate |
| /project-create | customer_or_api | public/project_create.php | screen candidate |
| /project-effectiveness | customer_or_api | public/project_effectiveness.php | screen candidate |
| /project-seo-comparison | customer_or_api | public/project_seo_comparison.php | screen candidate |
| /project-seo-comparison-report | customer_or_api | public/project_seo_comparison_report.php | screen candidate |
| /quote-preview | customer_or_api | public/quote_preview.php | screen candidate |
| /register | customer_or_api | public/register.php | screen candidate |
| /resend-verification | customer_or_api | public/resend_verification.php | screen candidate |
| /reset-password | customer_or_api | public/reset_password.php | screen candidate |
| /seo-action-workspace | customer_or_api | public/seo_action_workspace.php | screen candidate |
| /seo-batch-enqueue | customer_or_api | public/seo_batch_enqueue.php | technical/action — verify UI states |
| /seo-preview | customer_or_api | public/seo_preview.php | screen candidate |
| /seo-queue-summary | customer_or_api | public/seo_queue_summary.php | screen candidate |
| /seo-reports | customer_or_api | public/seo_reports.php | screen candidate |
| /url-intake | customer_or_api | public/url_intake.php | screen candidate |
| /verify-email | customer_or_api | public/verify_email.php | screen candidate |
| /project-archive | customer_or_api | public/project_archive.php | screen candidate |
| /project-archives | customer_or_api | public/project_archives.php | screen candidate |
| /project-restore | customer_or_api | public/project_restore.php | screen candidate |
| /project-history | customer_or_api | public/project_history.php | screen candidate |
| /project-delete | customer_or_api | public/project_delete.php | screen candidate |
| /account-delete | customer_or_api | public/account_delete.php | screen candidate |
| /admin/data-holds | platform_owner | public/platform-admin/data_holds.php | screen candidate |
| /api/large-datasets | customer_or_api | public/api/large_datasets.php | technical/action — verify UI states |
| /large-datasets | customer_or_api | public/large_datasets.php | screen candidate |
| /admin/groq-review | platform_owner | public/platform-admin/groq_review.php | screen candidate |

## Статьи из seed (черновики, не публикация)
| Язык | Slug | Заголовок |
|---|---|---|
| ru | seo-page-audit | SEO-аудит страницы: что проверить перед оптимизацией |
| uk | seo-page-audit | SEO-аудит сторінки: що перевірити перед оптимізацією |
| en | seo-page-audit | SEO Page Audit: What to Check Before Optimizing |
| ru | search-console-ctr | Как повысить CTR страниц по данным Google Search Console |
| uk | search-console-ctr | Як підвищити CTR сторінок за даними Google Search Console |
| en | search-console-ctr | How to Improve Page CTR Using Google Search Console |
| ru | content-search-intent | Контент и поисковое намерение: как сделать страницу полезнее |
| uk | content-search-intent | Контент і пошуковий намір: як зробити сторінку кориснішою |
| en | content-search-intent | Content and Search Intent: Make Every Page More Useful |
| ru | keyword-optimization | Ключевые слова: как подобрать и распределить по странице |
| uk | keyword-optimization | Ключові слова: як підібрати й розподілити на сторінці |
| en | keyword-optimization | Keyword Optimization: Choosing and Placing Search Terms |
| ru | technical-seo-errors | Технические SEO-ошибки: индексирование, canonical и ссылки |
| uk | technical-seo-errors | Технічні SEO-помилки: індексація, canonical і посилання |
| en | technical-seo-errors | Technical SEO Errors: Indexing, Canonicals and Links |
| ru | measure-seo-impact | Как измерять результат SEO-исправлений без ложных выводов |
| uk | measure-seo-impact | Як вимірювати результат SEO-виправлень без хибних висновків |
| en | measure-seo-impact | Measuring SEO Improvements Without Misleading Conclusions |

## Дополнительные обязательные экраны и состояния
- Публичная статья: оглавление, автор/дата при наличии, иллюстрации, связанные статьи, CTA
- Блог: поиск, категории, пустой результат, пагинация/показать еще
- Публичные посадочные всех утвержденных инструментов, включая отсутствующие маршруты
- 35 сервисов: вход, расчет цены, результат, история, PDF, ошибки
- 349 факторов: детальный evidence, рекомендация, применимость, NOT_MEASURED
- Кошелек: пополнение, подтверждение, отмена, резерв, списание, возврат, недостаточный баланс
- Админка: детали пользователя/проекта, роли, цены и версии, AI-модели, логи, очереди, подтверждения опасных операций
- Ошибки 403/404/500/503, loading/empty/error/success
- Все EN/RU/UA, desktop/mobile; планшетная проверка

Обязательная задача: сверить все PHP entrypoints и шаблоны, 35 сервисов и 349 факторов, 12 утвержденных тем блога, не ограничиваться 18 seed-записями. Не заявлять полное покрытие до сверки.
