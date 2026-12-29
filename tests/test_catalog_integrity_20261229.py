"""Offline registry joins. A matching contract is not runtime acceptance."""
import hashlib
import json
import unittest

from scripts.acceptance_kpi import ROOT, unique


def load(path):
    return json.loads((ROOT / path).read_bytes(), object_pairs_hook=unique)


class Catalog(unittest.TestCase):
    def index(self, path, field, count):
        rows = load('config/' + path + '.json')
        self.assertEqual(len(rows), count)
        index = {row[field]: row for row in rows}
        self.assertEqual(len(index), count, path)
        self.assertTrue(all(key.strip() == key and key for key in index))
        return index

    def test_registry(self):
        services = self.index('services', 'id', 35)
        factors = self.index('factors', 'ID', 349)
        legacy = self.index('service_execution_contracts_v42', 'id', 35)
        contracts = self.index('service_io_contracts_v511', 'service_id', 35)
        copy = load('config/service_page_copy.json')
        self.assertEqual(services.keys(), legacy.keys())
        self.assertEqual(services.keys(), contracts.keys())
        for key, service in services.items():
            with self.subTest(service=key):
                # Frozen contracts can have older localized titles.
                for field in ('id', 'inputs', 'output_contract', 'billing', 'sources'):
                    self.assertEqual(service[field], contracts[key]['registry'][field])
                for lang in ('en', 'ru', 'uk'):
                    self.assertTrue(service['title_' + lang].strip())
                    for field in ('about', 'input', 'next'):
                        self.assertTrue(copy[key][lang][field].strip())
        for key, factor in factors.items():
            with self.subTest(factor=key):
                self.assertTrue(factor['Factor'].strip())
                self.assertTrue(factor['Category'].strip())
                self.assertEqual(key[0], factor['Category'][0])

        overlay = load('config/local_acceptance_overlay_20261116.json')
        baseline = overlay['baseline']
        self.assertEqual(hashlib.sha256((ROOT / baseline).read_bytes()).hexdigest(),
                         overlay['baseline_sha256'])
        criteria = load(baseline)['criteria']
        for kind, catalog, required in [('service', services, 10), ('factor', factors, 4)]:
            gates = {}
            for row in criteria:
                if not row['id'].startswith(kind + ':'):
                    continue
                _, key, gate = row['id'].split(':')
                self.assertTrue(gate.strip())
                self.assertNotIn(gate, gates.setdefault(key, set()), row['id'])
                gates[key].add(gate)
            self.assertEqual(gates.keys(), catalog.keys())
            self.assertEqual({len(values) for values in gates.values()}, {required})
            self.assertEqual(len({frozenset(v) for v in gates.values()}), 1)
