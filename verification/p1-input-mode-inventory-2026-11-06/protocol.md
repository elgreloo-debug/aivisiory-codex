# P1: реестр поддержанных входных режимов

35 основных сервисов, 39 executor identities с aliases; 48 основных режимов и 11 feature-вариантов. Все 59 имеют независимый положительный пример, контрпример и PASS. Для всех 35 также проверены отсутствие данных и общий негативный протокол.

Это перечень top-level input/transport/context dispatch, не исчерпывающий перебор всех числовых и quality-предикатов. Полные критерии сервисов не закрываются автоматически.

| Сервис | Основные режимы | Features | Нет данных |
|---|---|---|---|
| page_seo | html |  | NEEDS_DATA |
| technical_seo | html; site_graph; url_inventory |  | NEEDS_DATA |
| metadata | html |  | NEEDS_DATA |
| content | html |  | NEEDS_DATA |
| keyword_recommendations | keyword_rows; url_topic | keyword_research/canonical_feature | NEEDS_DATA |
| gsc_queries | observations; native_envelope; csv_envelope |  | NEEDS_CONNECTION |
| rank_tracking | observations |  | NEEDS_CONNECTION |
| competitor_analysis | observations |  | NEEDS_DATA |
| content_gaps | observations |  | NEEDS_DATA |
| search_intent | observations; html |  | NEEDS_CONNECTION |
| ai_page_analysis | observations | seo_copilot/priorities; seo_copilot/critical; seo_copilot/summary; seo_copilot/freeform | NEEDS_CONNECTION |
| geo_readiness | html |  | NEEDS_DATA |
| ai_mentions | observations |  | NEEDS_CONNECTION |
| pagespeed | field_samples; lab |  | NEEDS_CONNECTION |
| mobile | observations; html |  | NEEDS_DATA |
| schema | html |  | NEEDS_DATA |
| images | html |  | NEEDS_DATA |
| internal_links | html | cannibalization/canonical_feature; cannibalization/native_envelope; cannibalization/csv_envelope | NEEDS_DATA |
| broken_links | html |  | NEEDS_DATA |
| indexability | html |  | NEEDS_DATA |
| robots_sitemap | html |  | NEEDS_DATA |
| backlinks | observations |  | NEEDS_CONNECTION |
| gsc | observations; native_envelope; csv_envelope |  | NEEDS_CONNECTION |
| ga4 | observations; native_envelope; csv_envelope |  | NEEDS_CONNECTION |
| ctr_opportunities | observations |  | NEEDS_DATA |
| ranking_opportunities | observations |  | NEEDS_DATA |
| conversion_opportunities | observations |  | NEEDS_DATA |
| decline_detection | observations |  | NEEDS_DATA |
| growth_opportunities | observations |  | NEEDS_DATA |
| action_plan | observations |  | NEEDS_DATA |
| fix_verification | html |  | NEEDS_DATA |
| post_fix_impact | observations | revenue_attribution/canonical_feature; revenue_attribution/first_touch; revenue_attribution/last_touch | NEEDS_DATA |
| history | saved_history |  | CONTEXT_HISTORY |
| monitoring | readings; schedule |  | NEEDS_DATA |
| reports | saved_report |  | NEEDS_DATA |

Источники и независимые expected paths для каждого режима — modes-59.csv. Изменять ожидания только после смыслового разбора; не генерировать их из вывода реализации. Ранее написанные fixtures переиспользованы без подгонки.

Отдельные batch/retained-dataset API не являются дополнительными Executor modes. Их числовые алгоритмы и браузерный миллион не изменялись и не прогонялись заново.
