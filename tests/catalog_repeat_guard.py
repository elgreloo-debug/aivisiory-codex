"""Негативные проверки протокола, без запуска браузеров и MySQL."""
from copy import deepcopy
import json
import unittest
import catalog_repeat_evidence as evidence


class RepeatEvidenceTest(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.proof = json.loads(evidence.PROOF.read_text(encoding='utf-8'))
        evidence.validate(cls.proof)

    def test_changed_ui_sources(self):
        for name in ('public/assets/js/vision.js', 'public/assets/js/service-pages.js',
                     'public/assets/js/service-workbench.js'):
            with self.subTest(name=name):
                sample = deepcopy(self.proof)
                sample['sha256'].pop(name)
                with self.assertRaises(evidence.ChangedSources) as err:
                    evidence.validate(sample)
                self.assertIn(name, str(err.exception))

    def test_partial_mixed_or_duplicate_results(self):
        for engine in evidence.ENGINES:
            rows = self.proof['runs'][engine]
            for invalid in (rows[:-1], rows[1:] + rows[:1], rows[:1] + rows[:-1],
                            [rows[0].replace('201 201 200', '201 200 200')] + rows[1:]):
                with self.subTest(engine=engine):
                    sample = deepcopy(self.proof)
                    sample['runs'][engine] = invalid
                    with self.assertRaises(ValueError):
                        evidence.validate(sample)

    def test_wrong_environment_or_revision(self):
        for key, value in [('production', True), ('synthetic', False),
                           ('base', '0' * 40), ('base', None), ('runs', list(evidence.ENGINES))]:
            with self.subTest(key=key):
                with self.assertRaises(ValueError):
                    evidence.validate({**self.proof, key: value})


if __name__ == '__main__':
    unittest.main()
