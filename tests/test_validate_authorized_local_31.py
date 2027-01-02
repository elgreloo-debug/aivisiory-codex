"""Offline contract tests for the 31-task registry validator; no external API."""
import json
import hashlib
import tempfile
import unittest
from pathlib import Path
from scripts.validate_authorized_local_31 import FACTOR_GATES, SERVICE_GATES, review_evidence_bindings, validate, validate_backlog, validate_matrix


def sample():
    tasks = [{'id': n, 'title': f'Task {n}', 'completion_condition': 'Verified local condition', 'note': 'Bounded scope', 'status': 'OPEN'} for n in range(1, 32)]
    tasks[0]['status'] = 'COMPLETE_LOCAL'
    tasks[0]['evidence'] = ['verification/example/receipt.json']
    tasks[1]['status'] = 'PARTIAL'
    return {'tasks': tasks, 'completed': 1, 'total': 31, 'full_acceptance_source': 'scripts/acceptance_kpi.py'}


class RegistryContractTests(unittest.TestCase):
    def check(self, data, expected=None):
        with tempfile.TemporaryDirectory() as directory:
            path = Path(directory) / 'registry.json'
            path.write_text(json.dumps(data, ensure_ascii=False), encoding='utf-8')
            if expected:
                with self.assertRaisesRegex(ValueError, expected):
                    validate(path)
            else:
                return validate(path)

    def test_valid_registry(self):
        self.assertEqual(self.check(sample())['completed'], 1)

    def test_mismatched_completed(self):
        data = sample(); data['completed'] = 3
        self.check(data, 'COMPLETED_MISMATCH')

    def test_mismatched_total(self):
        data = sample(); data['total'] = 30
        self.check(data, 'TOTAL_MISMATCH')

    def test_missing_task(self):
        data = sample(); data['tasks'].pop()
        self.check(data, 'TASK_COUNT_MUST_BE_31')

    def test_duplicate_task_id(self):
        data = sample(); data['tasks'][2]['id'] = 2
        self.check(data, 'TASK_IDS_MUST_BE_1_TO_31_IN_ORDER')

    def test_invalid_status(self):
        data = sample(); data['tasks'][3]['status'] = 'PASS'
        self.check(data, 'INVALID_STATUS')

    def test_missing_contract(self):
        data = sample(); data['tasks'][3]['note'] = ''
        self.check(data, 'MISSING_TASK_CONTRACT')

    def test_completed_without_evidence(self):
        data = sample(); del data['tasks'][0]['evidence']
        self.check(data, 'COMPLETE_WITHOUT_EVIDENCE')

    def test_evidence_must_be_a_list_of_canonical_relative_paths(self):
        for invalid in ('verification/receipt.json', [''], ['/tmp/fake.json'],
                        ['../escape.json'], ['a/../b'], ['a//b'], ['a/./b'],
                        ['C:\\fake.json'], [1]):
            with self.subTest(invalid=invalid):
                data = sample(); data['tasks'][0]['evidence'] = invalid
                self.check(data, 'INVALID_EVIDENCE_')

    def test_duplicate_evidence_rejected(self):
        data = sample(); data['tasks'][0]['evidence'] *= 2
        self.check(data, 'DUPLICATE_EVIDENCE:1')

    def test_bool_is_not_task_id(self):
        data = sample(); data['tasks'][0]['id'] = True
        self.check(data, 'TASK_IDS_MUST_BE_1_TO_31_IN_ORDER')

    def test_checked_evidence_must_exist_be_nonempty_and_remain_inside_root(self):
        with tempfile.TemporaryDirectory() as directory:
            base = Path(directory); root = base / 'project'; root.mkdir()
            registry = root / 'registry.json'; registry.write_text(json.dumps(sample()))
            proof = root / 'verification/example/receipt.json'; proof.parent.mkdir(parents=True)
            for condition in ('missing', 'empty', 'symlink'):
                with self.subTest(condition=condition):
                    if condition == 'empty': proof.touch()
                    if condition == 'symlink':
                        proof.unlink(); outside = base / 'outside.json'; outside.write_text('{}')
                        proof.symlink_to(outside)
                    with self.assertRaisesRegex(ValueError, 'EVIDENCE_UNAVAILABLE'):
                        validate(registry, root)
            proof.unlink(); proof.write_text('{}')
            result = validate(registry, root)
            self.assertEqual(result['existing_evidence_references'], 1)
            self.assertEqual(result['evidence_scope'], 'EXISTENCE_ONLY_NOT_CURRENT_RUNTIME_ACCEPTANCE')

    def test_historical_source_bindings_classified_without_promotion(self):
        with tempfile.TemporaryDirectory() as directory:
            root = Path(directory); data = sample()
            data['tasks'][0]['evidence'] += ['verification/legacy.md', 'verification/unchanged.json']
            registry = root / 'registry.json'; registry.write_text(json.dumps(data))
            proof = root / 'verification/example/receipt.json'; proof.parent.mkdir(parents=True)
            (root / 'verification/legacy.md').write_text('historical note')
            (root / 'same.php').write_text('same'); (root / 'changed.php').write_text('new')
            digest = hashlib.sha256(b'same').hexdigest()
            proof.write_text(json.dumps({'source_sha256': {'same.php': digest, 'changed.php': digest, 'absent.php': digest}}))
            (root / 'verification/unchanged.json').write_text(json.dumps({'current_source_sha256': {'same.php': digest}}))
            result = review_evidence_bindings(registry, root)
            self.assertEqual(result['receipt_counts'], {'REVIEW_REQUIRED': 1, 'UNBOUND': 1, 'BOUND_HASHES_MATCH': 1})
            self.assertEqual(result['binding_counts'], {'MATCH': 2, 'DRIFT': 1, 'UNAVAILABLE': 1})
            self.assertEqual(validate(registry, root)['completed'], 1)

    def test_no_full_gate_promotion(self):
        for field, value in [('full_services', '0/35'), ('full_factors', '0/349'),
                             ('full_services', '1/35'), ('full_factors', '1/349')]:
            with self.subTest(field=field, value=value):
                data = sample(); data[field] = value
                self.check(data, 'FULL_ACCEPTANCE_MUST_BE_DERIVED_FROM_KPI')

    def test_dynamic_kpi_is_the_only_current_acceptance_source(self):
        data = sample(); data['full_acceptance_source'] = 'local_acceptance_status_20261116.py'
        self.check(data, 'FULL_ACCEPTANCE_MUST_BE_DERIVED_FROM_KPI')


class BacklogContractTests(unittest.TestCase):
    def check(self, rows, expected=None, marker=True):
        with tempfile.TemporaryDirectory() as directory:
            root = Path(directory)
            registry, backlog = root / 'registry.json', root / 'backlog.md'
            registry.write_text(json.dumps(sample()), encoding='utf-8')
            backlog.write_text('\n'.join(rows) + ('\n## Прогресс текущей сверки\n| 1 | history | ignored | ignored |' if marker else ''), encoding='utf-8')
            if expected:
                with self.assertRaisesRegex(ValueError, expected):
                    validate_backlog(registry, backlog)
            else:
                return validate_backlog(registry, backlog)

    def rows(self):
        return [f'| {n} | Task | Contract | {"100%" if n == 1 else "0%, частично" if n == 2 else "0%, открыт"} |' for n in range(1, 32)]

    def test_matches_and_ignores_history(self):
        self.assertEqual(self.check(self.rows())['backlog_statuses_match'], 31)

    def test_stale_status(self):
        rows = self.rows(); rows[0] = rows[0].replace('100%', '0%, частично')
        self.check(rows, 'BACKLOG_STATUS_MISMATCH:1')

    def test_missing_row(self):
        self.check(self.rows()[:-1], 'BACKLOG_TASK_IDS_MUST_BE_1_TO_31')

    def test_duplicate_row(self):
        rows = self.rows(); self.check(rows + rows[:1], 'BACKLOG_DUPLICATE_TASK:1')

    def test_malformed_status(self):
        rows = self.rows(); rows[2] = rows[2].replace('0%, открыт', 'unknown')
        self.check(rows, 'BACKLOG_STATUS_MISMATCH:3')

    def test_missing_section_marker(self):
        self.check(self.rows(), 'BACKLOG_PROGRESS_SECTION_MISSING', marker=False)


class MatrixContractTests(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory(); self.addCleanup(self.temp.cleanup)
        self.root = Path(self.temp.name)
        self.services = [{'id': f'service_{i}'} for i in range(35)]
        self.factors = [{'ID': f'factor_{i}'} for i in range(349)]
        self.rows = ([{'id': f"service:{row['id']}:{gate}", 'status': 'OPEN'} for row in self.services for gate in sorted(SERVICE_GATES)] +
                     [{'id': f"factor:{row['ID']}:{gate}", 'status': 'OPEN'} for row in self.factors for gate in sorted(FACTOR_GATES)] +
                     [{'id': f'cross:{i}', 'status': 'OPEN'} for i in range(33)])
        self.overrides = {'cross:1': {'status': 'PARTIAL'}}

    def save(self, path, data):
        file = self.root / path; file.parent.mkdir(parents=True, exist_ok=True)
        file.write_text(json.dumps(data), encoding='utf-8'); return file

    def prepare(self):
        self.save('config/services.json', self.services)
        self.save('config/factors.json', self.factors)
        baseline = self.save('verification/matrix.json', {'criteria': self.rows})
        self.save('config/local_acceptance_overlay_20261116.json', {
            'baseline': 'verification/matrix.json', 'baseline_sha256': hashlib.sha256(baseline.read_bytes()).hexdigest(),
            'overrides': self.overrides})
        return baseline

    def test_exact_inventory(self):
        self.prepare(); result = validate_matrix(self.root)
        self.assertEqual((result['services'], result['factors'], result['service_gates'], result['factor_gates'], result['cross_cutting_gates']), (35, 349, 350, 1396, 33))
        self.assertEqual(result['matrix_scope'], 'INVENTORY_ONLY_NOT_ACCEPTANCE')

    def test_pinned_baseline_rejects_change(self):
        baseline = self.prepare(); baseline.write_bytes(baseline.read_bytes() + b' ')
        with self.assertRaisesRegex(ValueError, 'MATRIX_BASELINE_SHA256_MISMATCH'):
            validate_matrix(self.root)

    def test_duplicate_matrix_criterion_rejected(self):
        self.rows[1] = self.rows[0].copy(); self.prepare()
        with self.assertRaisesRegex(ValueError, 'MATRIX_CRITERIA_MUST_BE_1779_UNIQUE'):
            validate_matrix(self.root)

    def test_correct_count_with_wrong_factor_gate_rejected(self):
        self.rows[350]['id'] = 'factor:foreign:specification'; self.prepare()
        with self.assertRaisesRegex(ValueError, 'FACTOR_GATE_INVENTORY_MISMATCH'):
            validate_matrix(self.root)

    def test_unknown_overlay_id_rejected(self):
        self.overrides['unknown:1'] = {'status': 'OPEN'}; self.prepare()
        with self.assertRaisesRegex(ValueError, 'MATRIX_UNKNOWN_OVERLAY_ID'):
            validate_matrix(self.root)

    def test_overlay_cannot_silently_promote_full_gate(self):
        self.overrides[self.rows[0]['id']] = {'status': 'COMPLETE_LOCAL'}; self.prepare()
        with self.assertRaisesRegex(ValueError, 'FULL_GATE_REQUIRES_SEPARATE_REVIEW'):
            validate_matrix(self.root)


if __name__ == '__main__':
    unittest.main()
