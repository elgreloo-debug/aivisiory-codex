import sys
import unittest
from pathlib import Path
from tempfile import TemporaryDirectory

sys.path.insert(0, str(Path(__file__).resolve().parents[1]/'scripts'))
from local_evidence_snapshot import matrix_review


class EvidenceSnapshot(unittest.TestCase):
    def test_coverage_and_drift(self):
        with TemporaryDirectory() as folder:
            root = Path(folder)
            file = root/'proof'
            file.write_text('first')
            rows = [dict(evidence=x, status='OPEN') for x in ('proof', 'proof; missing', 'missing', '')]
            summary = dict(criteria=4, criteria_without_evidence=1, status_counts={'OPEN':4})
            first = matrix_review(root, rows, summary)
            self.assertEqual(first['reference_coverage'], dict(all_present=1, some_present=1,
                                                               none_present=1, no_reference=1))
            self.assertIsNone(first['sha256']['missing'])
            file.write_text('changed')
            self.assertNotEqual(first, matrix_review(root, rows, summary))
            for key in ('criteria', 'criteria_without_evidence', 'status_counts'):
                with self.assertRaises(ValueError):
                    matrix_review(root, rows, summary | {key:0})
