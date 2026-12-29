import hashlib
import json
import shutil
import tempfile
import unittest
from pathlib import Path

from scripts.acceptance_kpi import ROOT, REVIEWS, binding_drift, report, source_impact, sources_impact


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

    def test_drift_reports_all_bindings_without_double_counting(self):
        keys = ['factor/A01', 'service/page_seo']
        for key in keys:
            self.record(key)
        (self.root / 'source').write_text('changed')
        (self.root / 'run').unlink()
        result = binding_drift(self.root)
        self.assertTrue(result['requires_review'])
        self.assertEqual(result['affected_records'], keys)
        self.assertEqual(result['unique_paths'], 3)
        self.assertEqual(len(result['invalid_records']), 382)
        for kind, name, reason in [('sources', 'source', 'digest'), ('evidence', 'run', 'unavailable')]:
            stats = result['groups'][kind]
            self.assertEqual(stats['mismatches'], 2)
            self.assertEqual(stats['files'][name], dict(reason=reason, objects=keys))

    def test_drift_invalid_path_duplicate_and_unexpected(self):
        path, data = self.record('factor/A01')
        data['sources']['../outside'] = None
        path.write_text(json.dumps(data))
        duplicate, _ = self.record('factor/A02')
        duplicate.write_text('{"object":"factor/A02","object":"factor/A02"}')
        path.with_name('Z99.json').write_text('{}')
        result = binding_drift(self.root)
        self.assertEqual(result['unexpected_records'], ['factor/Z99'])
        self.assertIn('duplicate', result['invalid_records']['factor/A02'])
        self.assertEqual(result['groups']['sources']['files']['../outside']['reason'], 'unavailable')

    def test_drift_does_not_override_acceptance(self):
        path, data = self.record('factor/A01')
        data['gates'] = {}
        path.write_text(json.dumps(data))
        self.assertFalse(binding_drift(self.root)['affected_records'])
        self.assertEqual(report(self.root)['factor']['accepted'], 0)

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

    def test_source_impact_distinguishes_matching_and_stale(self):
        self.record('service/page_seo')
        path, data = self.record('factor/A01')
        data['sources']['source'] = 'b'*64
        path.write_text(json.dumps(data))
        result = source_impact(self.root, 'source')
        self.assertEqual(result['scope'], 'ONE_SOURCE_HASH_ONLY_NOT_ACCEPTANCE')
        self.assertEqual(result['expected_records'], 384)
        self.assertEqual(result['counts']['service']['matching'], 1)
        self.assertEqual(result['counts']['factor']['stale'], 1)
        self.assertEqual(result['counts']['factor']['stale_gate_claims'], 4)
        self.assertEqual(result['counts']['service']['missing'], 34)
        self.assertTrue(result['requires_review'])
        # A match for one source cannot validate an independently changed evidence file.
        (self.root / 'run').write_text('changed')
        self.assertEqual(source_impact(self.root, 'source')['counts']['service']['matching'], 1)
        self.assertEqual(report(self.root)['service']['accepted'], 0)

    def test_source_impact_invalid_and_unreferenced(self):
        path, data = self.record('service/page_seo')
        data['sources'] = {'another': 'a'*64}
        path.write_text(json.dumps(data))
        self.assertEqual(source_impact(self.root, 'source')['records']['service/page_seo']['status'], 'not_referenced')
        data['sources']['source'] = 'invalid-digest'
        path.write_text(json.dumps(data))
        self.assertEqual(source_impact(self.root, 'source')['records']['service/page_seo']['status'], 'invalid')
        path.write_text('{"object":"service/page_seo","object":"service/page_seo"}')
        self.assertEqual(source_impact(self.root, 'source')['records']['service/page_seo']['status'], 'invalid')
        extra = path.with_name('not_in_catalog.json')
        extra.write_text('{}')
        self.assertEqual(source_impact(self.root, 'source')['unexpected_records'], ['service/not_in_catalog'])
        with self.assertRaises(ValueError):
            source_impact(self.root, '../source')

    def test_sources_impact_deduplicates_objects_and_claims(self):
        path, data = self.record('factor/A01')
        (self.root / 'another').write_text('new')
        data['sources'] = {'source': 'b'*64, 'another': 'c'*64}
        path.write_text(json.dumps(data))
        self.record('service/page_seo')
        result = sources_impact(self.root, ['source', 'another'])
        self.assertEqual(result['counts']['factor']['stale_bindings'], 2)
        self.assertEqual(result['counts']['factor']['stale_objects'], 1)
        self.assertEqual(result['counts']['factor']['historical_gate_claims'], 4)
        self.assertEqual(result['affected_records']['factor/A01']['sources'], ['another', 'source'])
        self.assertEqual(result['counts']['service']['stale_objects'], 0)
        self.assertEqual(len(result['blocked_records']), 382)
        self.assertTrue(result['requires_review'])

    def test_sources_impact_rejects_bad_inputs_and_keeps_blockers(self):
        path, data = self.record('factor/A01')
        (self.root / 'another').write_text('new')
        data['sources']['another'] = 'bad'
        path.write_text(json.dumps(data))
        result = sources_impact(self.root, ['source', 'another'])
        self.assertIn('factor/A01', result['blocked_records'])
        self.assertEqual(result['counts']['factor']['stale_objects'], 0)
        for paths in ([], ['source', 'source'], ['source', '../another'], ['missing']):
            with self.assertRaises(ValueError):
                sources_impact(self.root, paths)
