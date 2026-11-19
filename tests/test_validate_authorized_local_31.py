"""Offline contract tests for the 31-task registry validator; no external API."""
import json
import tempfile
import unittest
from pathlib import Path
from scripts.validate_authorized_local_31 import validate


def sample():
    tasks = [{'id': n, 'title': f'Task {n}', 'completion_condition': 'Verified local condition', 'note': 'Bounded scope', 'status': 'OPEN'} for n in range(1, 32)]
    tasks[0]['status'] = 'COMPLETE_LOCAL'
    tasks[0]['evidence'] = ['verification/example/receipt.json']
    tasks[1]['status'] = 'PARTIAL'
    return {'tasks': tasks, 'completed': 1, 'total': 31, 'full_services': '0/35', 'full_factors': '0/349'}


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

    def test_no_full_gate_promotion(self):
        data = sample(); data['full_services'] = '1/35'
        self.check(data, 'FULL_ACCEPTANCE_REQUIRES_SEPARATE_REVIEW')


if __name__ == '__main__':
    unittest.main()
