import hashlib
import json
import re
import shutil
import tempfile
import unittest
from pathlib import Path

from scripts.acceptance_kpi import ROOT, REVIEWS, binding_drift, report, source_impact, sources_impact
from scripts.launch_progress_20261116 import counter_summary
from scripts.local_acceptance_status_20261116 import resolve as local_status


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
        counts = counter_summary(self.base, 'factor')
        self.assertEqual((counts['completed'], counts['total']), (0, 349))
        self.assertEqual((counts['verified_gates'], counts['total_gates']), (0, 1396))
        for key in ('factor/A01', 'service/page_seo'):
            kind = key.split('/')[0]
            path, data = self.record(key)
            current = report(self.root)
            self.assertEqual(current[kind]['accepted'], 1)
            counts = counter_summary(current, kind)
            self.assertEqual(counts['completed'], 1)
            self.assertEqual(counts['verified_gates'], len(data['gates']))
            data['gates'].popitem()
            path.write_text(json.dumps(data))
            result = report(self.root)
            self.assertEqual(result[kind]['accepted'], 0)
            self.assertEqual(len(result['missing'][key]), 1)
            counts = counter_summary(result, kind)
            self.assertEqual(counts['completed'], 0)
            self.assertEqual(counts['verified_gates'], len(data['gates']))

    def test_legacy_local_status_does_not_emit_frozen_zero_counters(self):
        _, summary = local_status()
        self.assertNotIn('full_services', summary)
        self.assertNotIn('full_factors', summary)
        self.assertEqual(summary['full_acceptance_source'], 'scripts/acceptance_kpi.py')

    def test_current_report_summary_matches_live_proofs(self):
        current = report(ROOT)
        text = (ROOT / 'docs/LAUNCH_REPORT_RU.md').read_text(encoding='utf-8')
        for row_number, kind in ((1, 'service'), (2, 'factor')):
            rows = [line for line in text.splitlines()
                    if re.match(rf'^\|\s*{row_number}\s*\|\s*№\d+\s+—\s*', line)]
            self.assertEqual(len(rows), 1)
            bucket = current[kind]
            self.assertIn(f"{bucket['accepted']}/{bucket['total']}", rows[0])
            self.assertIn(f"{bucket['verified_gates']}/{bucket['total_gates']}", rows[0])
        self.assertNotIn('0 % текущих записей', text)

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

    def scoped_factor(self, stale_override=False):
        path, data = self.record('factor/A01')
        (self.root / 'source').write_text('new source')
        current = hashlib.sha256(b'new source').hexdigest()
        review = {
            'schema': 'gate-source-scope/v1', 'status': 'PASS',
            'target_sha': 'b' * 40, 'reviewer': 'test reviewer',
            'source_changes': {
                'source': {'current_sha256': current,
                           'affected_gates': ['recommendation_ui_pdf_reanalysis'],
                           'unaffected_gates': ['specification', 'source_contract',
                                                'algorithm_and_counterexamples']},
            },
            'workflow_run': {'id': 2, 'head_sha': 'b' * 40, 'status': 'completed',
                             'conclusion': 'success', 'workflow': '.github/workflows/pdf.yml'},
            'gates': {
                'specification': {'exclude': ['source'], 'override': [], 'evidence_mode': 'preserve'},
                'source_contract': {'exclude': ['source'], 'override': [], 'evidence_mode': 'preserve'},
                'algorithm_and_counterexamples': {'exclude': ['source'], 'override': [],
                                                  'evidence_mode': 'preserve'},
                'recommendation_ui_pdf_reanalysis': {
                    'exclude': [], 'override': ['source'], 'evidence_mode': 'receipt'},
            },
        }
        review_path = self.root / 'review'
        review_path.write_text(json.dumps(review))
        data['evidence']['review'] = hashlib.sha256(review_path.read_bytes()).hexdigest()
        for name, gate in data['gates'].items():
            gate['source_scope'] = {'review_evidence': 'review', 'exclude': [], 'overrides': {}}
            if name != 'recommendation_ui_pdf_reanalysis':
                gate['source_scope']['exclude'] = ['source']
            else:
                gate['evidence'] = 'review'
                gate['source_scope']['overrides'] = {'source': '0' * 64 if stale_override else current}
        path.write_text(json.dumps(data))
        return path

    def test_gate_scoped_review_preserves_unaffected_gates(self):
        self.scoped_factor()
        result = report(self.root)
        self.assertEqual(result['factor']['accepted'], 1)
        self.assertEqual(result['factor']['verified_gates'], 4)

    def test_stale_scoped_gate_does_not_erase_independent_gates(self):
        self.scoped_factor(stale_override=True)
        result = report(self.root)
        self.assertEqual(result['factor']['accepted'], 0)
        self.assertEqual(result['factor']['verified_gates'], 3)
        self.assertEqual(result['missing']['factor/A01'], ['recommendation_ui_pdf_reanalysis'])
