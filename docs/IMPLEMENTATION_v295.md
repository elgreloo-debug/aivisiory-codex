# AIVisiory v295 — HTML-to-recommendation bridge

Added `src/Recommendations/HtmlRecommendationBridge.php`: a deterministic, provenance-preserving adapter from HTML_ONLY signals to `RecommendationEngine::create()` objects. Supports title/description/H1, image alt, accessible link labels and generic anchors. Each item includes an observed metric, source, timestamp, action, verification, severity, effort, and no fabricated forecast.

Validation: `php -l src/Recommendations/HtmlRecommendationBridge.php` PASS; `php tests/test_html_recommendation_bridge_v295.php` PASS. Full integration, UI and MySQL tests intentionally deferred to Work. Adapter is not yet connected to persisted report rendering. Preserve existing service output schemas.
