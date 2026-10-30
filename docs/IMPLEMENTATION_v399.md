# v399 — Offline cross-page algorithms

- SiteInternalLinkGraph: weakly connected components, optional explicitly declared root, BFS depth and unreachable sampled pages.
- LocalContentGapEvaluator: deterministic first-two-token lexical clusters; NOT semantic/SERP intent clustering.
- LocalCannibalizationEvaluator: optional caller-declared page intent; never a verified search-intent or ranking signal.
- Test: tests/test_graph_gap_intent_v399.php; selected regressions.
- Constraints: all graphs use caller-supplied samples only. No crawl, MySQL, DOM, browser or live API integration was performed.
