import copy, hashlib, importlib.util, json, tempfile, unittest
from pathlib import Path
ROOT=Path(__file__).resolve().parents[1]
spec=importlib.util.spec_from_file_location('local_completion',ROOT/'scripts/build_local_completion_20261110.py');m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m)
class LocalCompletion(unittest.TestCase):
 def setUp(self):
  self.tmp=tempfile.TemporaryDirectory();self.root=Path(self.tmp.name)
 def tearDown(self):self.tmp.cleanup()
 def proof(self):
  (self.root/'src').mkdir();(self.root/'src/a.php').write_text('valid')
  (self.root/'docs').mkdir();(self.root/'docs/a.md').write_text('original')
  hashes={f:hashlib.sha256((self.root/f).read_bytes()).hexdigest() for f in ['src/a.php','docs/a.md']}
  (self.root/'receipt.json').write_text(json.dumps({'status':'PASS','sha256':hashes}))
 def test_bare_pass_cannot_close_scope(self):
  (self.root/'receipt.json').write_text('{"status":"PASS"}');self.assertEqual(m.evidence_state(self.root,'receipt.json')['state'],'REVIEW_REQUIRED')
 def test_runtime_drift_requires_review(self):
  self.proof();(self.root/'src/a.php').write_text('changed');self.assertEqual(m.evidence_state(self.root,'receipt.json')['state'],'REVIEW_REQUIRED')
 def test_document_drift_is_explicit_and_not_full_acceptance(self):
  self.proof();(self.root/'docs/a.md').write_text('updated');r=m.evidence_state(self.root,'receipt.json');self.assertEqual(r['state'],'VERIFIED_SCOPED');self.assertEqual(r['documentation_drift'],['docs/a.md']);self.assertFalse(r['full_acceptance'])
 def test_hash_bound_browser_report_supported(self):
  self.proof();report={'completed':True,'checks':[{'status':'PASS'}],'cleanup_errors':[]};(self.root/'browser.json').write_text(json.dumps(report));p=json.loads((self.root/'receipt.json').read_text());p.pop('status');p['sha256']['browser.json']=hashlib.sha256((self.root/'browser.json').read_bytes()).hexdigest();(self.root/'receipt.json').write_text(json.dumps(p));self.assertEqual(m.evidence_state(self.root,'receipt.json','browser.json')['state'],'VERIFIED_SCOPED');report['checks'][0]['status']='FAIL';(self.root/'browser.json').write_text(json.dumps(report));self.assertEqual(m.evidence_state(self.root,'receipt.json','browser.json')['state'],'REVIEW_REQUIRED')
 def test_path_escape_rejected(self):
  with self.assertRaises(ValueError):m.local_path(self.root,'../outside')
 def inputs(self):
  return json.loads((ROOT/'verification/acceptance-control-2026-11-10-r22/ledger.json').read_text()),{'remaining':[],'bounded_milestones':[]}
 def test_bounded_evidence_never_closes_full_gate(self):
  ledger,plan=self.inputs();r=m.build(self.root,ledger,plan);self.assertEqual(len(r['criteria']),1746);self.assertEqual(set(x['status'] for x in r['criteria']),{'OPEN'});self.assertIsNone(r['summary']['overall_percentage'])
 def test_future_full_claim_needs_review(self):
  ledger,plan=self.inputs();ledger['services'][0]['local_gates']['complete_specification']='PASS'
  with self.assertRaisesRegex(ValueError,'BASELINE_REVIEW'):m.build(self.root,ledger,plan)
 def test_duplicate_criterion_rejected(self):
  ledger,plan=self.inputs();plan['remaining']=[{'id':'duplicate','status':'OPEN'},{'id':'duplicate','status':'OPEN'}]
  with self.assertRaisesRegex(ValueError,'DUPLICATE_CRITERION'):m.build(self.root,ledger,plan)
 def test_cross_cutting_completion_requires_fresh_bound_report(self):
  ledger,plan=self.inputs();self.proof();report={'status':'PASS','assertions':3};(self.root/'report.json').write_text(json.dumps(report));p=json.loads((self.root/'receipt.json').read_text());p.update(completed_local_criteria=['imports:native-cli'],verification_report='report.json');p['sha256']['report.json']=hashlib.sha256((self.root/'report.json').read_bytes()).hexdigest();(self.root/'receipt.json').write_text(json.dumps(p));plan['remaining']=[{'id':'imports:native-cli','status':'COMPLETE_LOCAL','execution':'LOCAL','receipt':'receipt.json'}];self.assertEqual(m.build(self.root,ledger,plan)['criteria'][-1]['status'],'COMPLETE_LOCAL');(self.root/'src/a.php').write_text('changed');self.assertEqual(m.build(self.root,ledger,plan)['criteria'][-1]['status'],'REVIEW_REQUIRED')
 def test_cross_cutting_label_without_claim_cannot_close(self):
  ledger,plan=self.inputs();self.proof();plan['remaining']=[{'id':'imports:native-cli','status':'COMPLETE_LOCAL','execution':'LOCAL','receipt':'receipt.json'}];self.assertEqual(m.build(self.root,ledger,plan)['criteria'][-1]['status'],'REVIEW_REQUIRED')
 def test_registry_shape_checked(self):
  ledger,plan=self.inputs();ledger['services'].pop()
  with self.assertRaisesRegex(ValueError,'CARDINALITY'):m.build(self.root,ledger,plan)
 def test_delegated_baseline_does_not_activate_runtime(self):
  p=json.loads((ROOT/'config/local_launch_decisions_20261110.json').read_text());self.assertFalse(p['automatic_deletion_apply_enabled']);self.assertFalse(p['runtime_consumes_this_file']);self.assertIsNone(p['approved_at']);self.assertEqual(p['selected_recovery_profile'],'daily-backup');self.assertIsNone(p['commercial']['approved_prices']);self.assertEqual(p['status'],'DELEGATED_BASELINE_SELECTED_NOT_APPLIED')
  self.assertEqual([p['retention'][k]['selected'] for k in ['preview_days','imports_days','reports_days']],[7,30,90]);self.assertIsNone(p['retention']['financial_audit_legal_days']['selected'])
  pilot=p['commercial']['pilot'];self.assertEqual(pilot['price_cents'],0);self.assertFalse(pilot['paid_dispatch_enabled']);self.assertFalse(pilot['live_payments_enabled']);self.assertFalse(pilot['launch_authorized_by_this_file']);self.assertFalse(p['operator_policy']['production_accounts_created'])
if __name__=='__main__':unittest.main()
