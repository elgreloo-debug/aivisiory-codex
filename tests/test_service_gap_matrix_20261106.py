"""Targeted planning-artifact integrity checks; never runs the application or promotes gates."""
from pathlib import Path
import hashlib,json,subprocess,sys,unittest,os
ROOT=Path(__file__).resolve().parents[1]
OUT=ROOT/os.getenv('AIVISIORY_GAP_MATRIX_OUT','verification/service-gap-matrix-p1-2026-11-06')

class MatrixChecks(unittest.TestCase):
 @classmethod
 def setUpClass(cls):
  cls.matrix=json.loads((OUT/'matrix.json').read_text());cls.base=json.loads((ROOT/cls.matrix['baseline']).read_text());cls.plan=json.loads((ROOT/'config/service_gap_plan_20261106.json').read_text())
 def test_exact_35_parent_services_without_feature_double_count(self):
  registry=json.loads((ROOT/'config/services.json').read_text());ids=[r['service_id'] for r in self.matrix['services']]
  self.assertEqual(len(ids),35);self.assertEqual(len(set(ids)),35);self.assertEqual(set(ids),{r['id'] for r in registry});self.assertFalse(set(ids)&{f['id'] for r in registry for f in r.get('features',[])})
 def test_all_350_criteria_preserve_original_status_without_promotion(self):
  original={(s['service_id'],g):v for s in self.base['services'] for g,v in s['local_gates'].items()};rows=self.matrix['criteria'];self.assertEqual(len(rows),350);self.assertEqual(len({(r['service_id'],r['gate']) for r in rows}),350)
  for r in rows:self.assertEqual(r['baseline_status'],original[(r['service_id'],r['gate'])]);self.assertFalse(r['full_gate_closed']);self.assertTrue(r['done_when'])
  self.assertEqual(self.matrix['summary']['fully_accepted_services'],0);self.assertEqual(self.matrix['summary']['bounded_factors'],143)
 def test_current_stage_evidence_is_scoped_to_explicit_services(self):
  by_id={r['service_id']:r for r in self.matrix['services']};a14='verification/url-inventory-2026-11-06/receipt.json';declarations='verification/declarations-final-2026-11-06/receipt.json'
  self.assertIn(a14,by_id['technical_seo']['receipt_candidates']);self.assertNotIn(a14,by_id['ga4']['receipt_candidates']);self.assertIn(declarations,by_id['page_seo']['receipt_candidates']);self.assertNotIn(declarations,by_id['gsc']['receipt_candidates'])
 def test_evidence_freshness_is_not_a_test_or_acceptance_claim(self):
  data=self.matrix;self.assertEqual(sum(data['summary']['freshness_counts'].values()),len(data['receipts']));self.assertFalse(data['summary']['application_tests_run'])
  for receipt in data['receipts'].values():
   if receipt['freshness']=='EXACT_SNAPSHOT_MATCH':self.assertFalse(receipt['changed_runtime']+receipt['changed_tests_or_tools']+receipt['changed_other']+receipt['missing']+receipt['invalid_pin_entries'])
   if receipt['freshness']=='RUNTIME_REVIEW_REQUIRED':self.assertTrue(receipt['changed_runtime'])
 def test_complete_package_coverage_and_non_api_environment_constraints(self):
  self.assertEqual(len(self.matrix['packages']),8);covered={s for p in self.matrix['packages'] for s in p['services']};self.assertEqual(covered,set(self.plan['services']))
  p0=self.matrix['packages'][0];self.assertEqual(p0['services'],['fix_verification','technical_seo','keyword_recommendations'])
  for r in self.matrix['criteria']:
   if r['gate'] in ['browser_all_locales','accessibility_and_pdfua','visual_pdf_and_reading_order']:self.assertTrue(r['execution_constraints'])
 def test_local_scope_review_cannot_promote_full_service_or_gate(self):
  import runpy,copy
  from unittest.mock import patch
  build=runpy.run_path(str(ROOT/'scripts/build_service_gap_matrix_20261106.py'))['build'];original=build.__globals__['read'];path='config/metadata_local_review_20261106.json'
  for kind in ['service','gate']:
   invalid=copy.deepcopy(original(path))
   if kind=='service':invalid['full_service_accepted']=True
   else:invalid['gates']['complete_specification']['full_gate_closed']=True
   with patch.dict(build.__globals__,{'read':lambda p:invalid if p==path else original(p)}):
    with self.assertRaisesRegex(ValueError,'LOCAL_REVIEW_CANNOT_PROMOTE_FULL_ACCEPTANCE|INVALID_LOCAL_SCOPE_REVIEW'):build()

 def test_frozen_inputs_and_output_overwrite_guard(self):
  provenance=json.loads((OUT/'provenance.json').read_text())
  for p,digest in provenance['input_sha256'].items():self.assertEqual(hashlib.sha256((ROOT/p).read_bytes()).hexdigest(),digest,p)
  before=hashlib.sha256((OUT/'matrix.json').read_bytes()).hexdigest();r=subprocess.run([sys.executable,'scripts/build_service_gap_matrix_20261106.py','--out',str(OUT.relative_to(ROOT))],cwd=ROOT,capture_output=True,text=True);self.assertNotEqual(r.returncode,0);self.assertIn('NEW_VERIFICATION_DIRECTORY_REQUIRED',r.stderr);self.assertEqual(hashlib.sha256((OUT/'matrix.json').read_bytes()).hexdigest(),before)

if __name__=='__main__':unittest.main()
