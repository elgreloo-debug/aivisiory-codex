# Route alignment v43

- Added 15 explicit public FeatureLanding routes previously missing in v42.
- Removed generic `/{lang}/features/{slug}` catch-all to reject unknown feature URLs (previously accepted as PLANNED).
- No changes to approved V8.13 design.
- Public languages en/ua/ru, with no /uk/ public prefix.
- Routes map to controller contracts; this is **not** proof that every landing is fully rendered or editorially approved.
- Security, MySQL integration and end-to-end browser tests remain open.

Added paths:
- `/{lang}/features/ai-seo-analysis`
- `/{lang}/features/ai-visibility`
- `/{lang}/features/backlink-analysis`
- `/{lang}/features/content-analysis`
- `/{lang}/features/google-analytics`
- `/{lang}/features/google-search-console`
- `/{lang}/features/internal-linking`
- `/{lang}/features/keyword-rank-tracking`
- `/{lang}/features/keyword-research`
- `/{lang}/features/meta-tags`
- `/{lang}/features/pagespeed`
- `/{lang}/features/seo-monitoring`
- `/{lang}/features/seo-page-analysis`
- `/{lang}/features/seo-reports`
- `/{lang}/features/technical-seo`
