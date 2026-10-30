# AIVisiory v50 — blog integration

## Fixed
- Root .htaccess maps /aivisiory/{locale}/... to the public PHP router, and maps assets and async blog endpoint.
- Blog cards now include /aivisiory deployment prefix both for initial SSR and subsequent AJAX results.
- Blog "Show more" uses /aivisiory/blog_more.php rather than nonexistent /aivisiory/public/blog_more.php.
- Article hero images are rendered only for safe local asset paths, with escaped alt text.
- Avoid generating nonexistent translated article URLs as hreflang alternatives; true localized article slugs require a translation-group lookup before adding hreflang.
- Localized AJAX error copy.

## Known constraints
- Apache rewrite configuration has NOT been exercised against the user's XAMPP. `AllowOverride All` and `mod_rewrite` are required.
- Blog articles are still drafts. Repository intentionally serves only approved, published entries.
- User-supplied HTML must never enter body_html without a robust sanitizer; current workflow assumes version-controlled, editorially curated content only.
- Authentication, real dashboard/admin, payment operations, external APIs, and visual acceptance remain unfinished.
- The approved design reference is NOT replaced; new frontend needs separate visual comparison.
