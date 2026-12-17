import hashlib
import json
import shutil
import tempfile
import unittest
from pathlib import Path

from scripts.acceptance_kpi import ROOT, REVIEWS, report


class AcceptanceKPI(unittest.TestCase):
    def setUp(self):
        temp = tempfile.TemporaryDirectory()
        self.addCleanup(temp.cleanup)
        self.root = Path(temp.name)
        overlay = 'config/local_acceptance_overlay_20261116.json'
        for name in (overlay, json.loads((ROOT / overlay).read_bytes())['baseline'],
                     'config/services.json', 'config/factors.json'):
            target = self.root / name
            target.parent.mkdir(parents=True, exist_ok=True)
            shutil.copyfile(ROOT / name, target)
        self.base = report(self.root)

    def record(self, key):
        path = self.root / REVIEWS / (key + '.json')
        path.parent.mkdir(parents=True, exist_ok=True)
        hashes = {}
        for file in ['source', 'run', 'ci']:
            (self.root / file).write_text(file)
            hashes[file] = hashlib.sha256(file.encode()).hexdigest()
        data = dict(object=key, reviewer='test', sha='a'*40,
                    ci=dict(status='PASS', sha='a'*40, evidence='ci'),
                    sources={'source': hashes.pop('source')}, evidence=hashes,
                    gates={g: dict(status='PASS', evidence='run')
                           for g in self.base['missing'][key]})
        path.write_text(json.dumps(data))
        return path, data

    def test_full_and_partial(self):
        self.assertEqual(len(self.base['missing']), 384)
        for key in ('factor/A01', 'service/page_seo'):
            kind = key.split('/')[0]
            path, data = self.record(key)
            self.assertEqual(report(self.root)[kind]['accepted'], 1)
            data['gates'].popitem()
            path.write_text(json.dumps(data))
            result = report(self.root)
            self.assertEqual(result[kind]['accepted'], 0)
            self.assertEqual(len(result['missing'][key]), 1)

    def test_reject_incomplete_proof(self):
        for field, value in [('sha', 'b'*40), ('reviewer', ''), ('object', 'factor/A02'),
                             ('sources', {}), ('gates', {'unknown': {}}),
                             ('ci', dict(status='PENDING', sha='a'*40, evidence='ci'))]:
            path, data = self.record('factor/A01')
            data[field] = value
            path.write_text(json.dumps(data))
            result = report(self.root)
            self.assertIn('factor/A01', result['errors'])
            self.assertEqual(result['factor']['accepted'], 0)

    def test_drift(self):
        for file in ('source', 'run', 'ci'):
            self.record('service/page_seo')
            (self.root / file).write_text('changed')
            self.assertIn('service/page_seo', report(self.root)['errors'])
