"""Append two supplied-capture bounded proofs; never promote full/local acceptance."""
from pathlib import Path
import csv, hashlib, json

root = Path(__file__).resolve().parents[1]
base = root / 'verification/acceptance-control-2026-11-06-r20/ledger.json'
receipt = root / 'verification/link-factors-2026-11-09/receipt.json'
out = root / 'verification/acceptance-control-2026-11-09-r21'
if out.exists():
    raise SystemExit('REFUSE_EXISTING_SNAPSHOT')
proof = json.loads(receipt.read_text())
assert proof['status'] == 'PASS' and proof['bounded_factor_ids'] == ['A21', 'E08']
assert proof['actual_store_chain'] is True
for path, expected in proof['sha256'].items():
    file = (root / path).resolve()
    assert file.is_relative_to(root) and hashlib.sha256(file.read_bytes()).hexdigest() == expected, path
ledger = json.loads(base.read_text())
assert len(ledger['factors']) == 349 and len(ledger['services']) == 35
for factor_id in proof['bounded_factor_ids']:
    row = next(item for item in ledger['factors'] if item['factor_id'] == factor_id)
    assert row['independent_bounded_calculation'] == 'NOT_PROVEN'
    row.update(independent_bounded_calculation='BOUNDED_PASS',
               algorithm_and_counterexamples='BOUNDED_EVIDENCE_ONLY',
               bounded_scope='SUPPLIED_MATCHED_HTTP_CAPTURE_MISSING_TARGETS_ONLY' if factor_id == 'A21' else 'SUPPLIED_SAME_ORIGIN_HTTP_CAPTURE_MISSING_TARGETS_ONLY',
               independent_test_paths=proof['independent_test_paths'],
               evidence_paths='; '.join(proof['independent_test_paths']),
               increment_receipt=str(receipt.relative_to(root)),
               additional_algorithm_contract='docs/SIGNED_ATTRIBUTION_LINK_FACTORS_2026_11_09_RU.md',
               next_action='Verify capture authenticity/freshness, broader service andmanual/source semantics;2xx andmissing captures do not establish healthy site-wide links.')
assert not any(row['local_accepted'] or row['full_accepted'] for row in ledger['factors'] + ledger['services'])
summary = ledger['summary']
summary.update(date='2026-11-09',
               bounded_factors=sum(row['independent_bounded_calculation'] == 'BOUNDED_PASS' for row in ledger['factors']),
               unproven_factors=sum(row['independent_bounded_calculation'] == 'NOT_PROVEN' for row in ledger['factors']),
               note='Prior bounded baseline plus A21/E08 supplied HTTP captures only;not full factor,service orlive-source acceptance.')
assert summary['bounded_factors'] == 145 and summary['unproven_factors'] == 204
ledger['increment'] = {'base': str(base.relative_to(root)),
                       'base_sha256': hashlib.sha256(base.read_bytes()).hexdigest(),
                       'receipt': str(receipt.relative_to(root)),
                       'receipt_sha256': hashlib.sha256(receipt.read_bytes()).hexdigest(),
                       'new_bounded_factors': proof['bounded_factor_ids'],
                       'prior_proofs': 'Historical snapshots preserved;source freshness andfull acceptance remain separately gated.'}
out.mkdir()
for name, value in [('ledger.json', ledger), ('summary.json', summary)]:
    (out / name).write_text(json.dumps(value, ensure_ascii=False, indent=2) + '\n')
for name, rows in [('factors-349.csv', ledger['factors']), ('services-35.csv', ledger['services'])]:
    with (out / name).open('w', newline='') as stream:
        fields = list(dict.fromkeys(key for row in rows for key in row if key not in ['local_gates', 'criterion_evidence']))
        writer = csv.DictWriter(stream, fieldnames=fields, extrasaction='ignore')
        writer.writeheader(); writer.writerows(rows)
print(json.dumps(summary))
