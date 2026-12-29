"""Check the historical baseline and the exact HTML evidence delta."""
import importlib.util
import json
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
spec = importlib.util.spec_from_file_location('coverage_v312', ROOT / 'scripts/audit_factor_service_coverage_v312.py')
audit = importlib.util.module_from_spec(spec)
spec.loader.exec_module(audit)


class Coverage(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.backlog = json.loads(audit.BASE.read_bytes())
        cls.source = audit.SOURCE.read_text(encoding='utf-8')
        cls.report = audit.build(cls.backlog, cls.source)

    def test_canonical_registry_and_no_certification(self):
        for kind, count in [('factors', 349), ('services', 35)]:
            self.assertEqual(self.report['totals']['canonical_' + kind], count)
            self.assertEqual(len(self.report[kind]), count)
            self.assertFalse(any(row['certified'] for row in self.report[kind]))

    def test_exact_html_evidence(self):
        def observed(report):
            return {row['id'] for row in report['factors'] if row['local_html_evidence']}

        baseline = json.loads(audit.BASELINE.read_bytes())
        original = observed(baseline)
        self.assertEqual(len(original), 28)
        self.assertEqual(baseline['totals']['factors_with_local_html_evidence'], 28)
        # The three later branches have runtime scenarios in tests/access33.php.
        additions = {'I02', 'I03', 'I04'}
        self.assertTrue(original.isdisjoint(additions))
        self.assertEqual(observed(self.report), original | additions)
        self.assertEqual(self.report['totals']['factors_with_local_html_evidence'], 31)
        self.assertEqual(self.report['totals']['factors_without_this_evidence'], 318)

    def test_preserve_v312_snapshot(self):
        self.assertNotEqual((audit.OUT / 'factor_service_coverage.json').resolve(),
                            audit.BASELINE.resolve())

    def test_current_links_do_not_rewrite_the_baseline(self):
        rows = audit.review_unmapped(self.report)
        links = {row['service']: row['static_factor_ids'] for row in rows if row['static_factor_ids']}
        self.assertEqual(len(rows), 8)
        self.assertEqual(links, {'ranking_opportunities': ['P02'],
                                 'fix_verification': ['B01', 'B02', 'B03', 'B04']})
        self.assertEqual(sum(not r['mapped_factors'] for r in self.report['services']), 8)
        with self.assertRaisesRegex(ValueError, 'REVIEW_UNMAPPED'):
            audit.review_unmapped({'services': []})

    def test_duplicate_and_unknown(self):
        for key, error in [('A10', 'DUPLICATE'), ('A24', 'DUPLICATE'), ('Z99', 'UNKNOWN_EVIDENCE_ID')]:
            with self.subTest(key=key), self.assertRaisesRegex(ValueError, error):
                audit.build(self.backlog, self.source + f"\n$add('{key}', 'OBSERVED', [], '');")


if __name__ == '__main__':
    unittest.main()
