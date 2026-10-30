# v283 — deterministic keyword clustering

Changed `src/ServiceWorkbench/Analytics.php`: keyword clustering now uses order-independent, sorted-key connected components of lexical Jaccard similarity (threshold 0.5). This removes the previous first-match/input-order bias. Transitive groups are labelled lexical candidates, not verified semantic equivalence. Existing response keys are retained.

Validation: `php -l src/ServiceWorkbench/Analytics.php` PASS; `php tests/keyword_cluster_v283.php` PASS with an explicitly ASCII-only mb_strtolower test shim because the local PHP CLI lacks mbstring. Real Unicode clustering and full regression are NOT verified. No API, MySQL, PayPal or external service used. No claim of 35-service/349-factor completion.
