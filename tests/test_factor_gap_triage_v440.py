#!/usr/bin/env python3
"""Negative tests for unsupported certification and malformed matrices."""
import sys,unittest
from pathlib import Path
sys.path.insert(0,str(Path(__file__).resolve().parents[1]/'scripts'))
from factor_gap_triage_v440 import build
BASE={'factor_id':'A01','category':'A','factor':'HTTP','explicit_php_identifier_references':'',
      'end_to_end_certified':'NO','input_verified':'NO','evidence_verified':'NO','algorithm_verified':'NO',
      'tenant_acl_verified':'NO','billing_verified':'NO','output_verified':'NO'}
def rows():return [dict(BASE,factor_id=f'A{i:03d}') for i in range(349)]
class TestTriage(unittest.TestCase):
 def test_valid_uncertified(self):
  x=build(rows());self.assertEqual(x['factors'],349);self.assertEqual(x['fully_certified_with_recheck'],0)
 def test_duplicate_rejected(self):
  r=rows();r[1]['factor_id']=r[0]['factor_id'];self.assertRaises(ValueError,build,r)
 def test_missing_row_rejected(self):self.assertRaises(ValueError,build,rows()[:-1])
 def test_false_certification_rejected(self):
  r=rows();r[0]['end_to_end_certified']='YES';self.assertRaises(ValueError,build,r)
 def test_unrecognized_status_rejected(self):
  r=rows();r[0]['input_verified']='MAGIC';self.assertRaises(ValueError,build,r)
 def test_all_gates_does_not_certify_recheck(self):
  r=rows();r[0].update({k:'YES' for k in ('input_verified','evidence_verified','algorithm_verified','tenant_acl_verified','billing_verified','output_verified','end_to_end_certified')});x=build(r);self.assertFalse(x['items'][0]['recheck_verified'])
if __name__=='__main__':unittest.main()
