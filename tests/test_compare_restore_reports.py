import copy
import unittest

from scripts.compare_restore_reports import compare


class RestoreReports(unittest.TestCase):
    def test_round_trip(self):
        source = dict(authenticated=True, format='aivisiory-stream-v1', tables=1,
                      rows=2, table_digests={'a': dict(rows=2, digest='a' * 64)})
        target = copy.deepcopy(source)
        compare(source, target)
        target['table_digests']['a']['digest'] = 'b' * 64
        with self.assertRaisesRegex(ValueError, 'differs'):
            compare(source, target)
        for change in [dict(authenticated=False), dict(rows=3), dict(tables=True),
                       dict(format='other'), dict(table_digests={'a': {}})]:
            with self.subTest(change=change), self.assertRaises(ValueError):
                compare(source | change, source | change)
