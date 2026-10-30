# Locale contract v30
- Public URLs: `/en/`, `/ua/`, `/ru/` (user-approved).
- Internal locale codes, translation files and database: `en`, `uk`, `ru` (BCP 47 Ukrainian is `uk`).
- Edge mapping: `ua` → `uk` and `uk` → `ua`; `uk` public path must redirect 301 to `/ua/` once deployed, preserving path and query safely.
- `<html lang="uk">`, hreflang="uk", not "ua"; canonical URL uses `/ua/`.
- Switch language on corresponding page, not homepage, when translation exists.
- Blog uses 6 translation groups × 3 localized posts, with distinct slugs and hreflang alternates.
- Existing `user_preferences.locale` ENUM('en','uk','ru') remains valid.
- Translation coverage checks are required before release; no mixed-language fallback in production.
