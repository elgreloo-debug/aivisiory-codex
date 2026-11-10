import importlib.util,json,unittest
from pathlib import Path
ROOT=Path(__file__).resolve().parents[1]
spec=importlib.util.spec_from_file_location('quality',ROOT/'scripts/groq_quality_suite_20261110.py');m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m)
KEY='gsk_'+'x'*24

def fake_php(action,service,language,scenario,response=None):
    if action=='prepare': return {'model':'openai/gpt-oss-120b','max_tokens':512,'stream':False}
    return {'status':'PASS','service':service,'language':language,'scenario':scenario,'usage':{'prompt_tokens':100,'completion_tokens':100,'total_tokens':200},'findings':[], 'redactions':[],'manual_semantic_review_required':True,'source_truth_verified':False,'product_integration_accepted':False}

class QualitySuite(unittest.TestCase):
    def test_all_nine_routes_have54_bounded_calls(self):
        calls=[]
        def send(body,key):calls.append(body);return {}
        r=m.run_suite(KEY,'all',send,fake_php)
        self.assertEqual(r['status'],'PASS');self.assertEqual(len(calls),54);self.assertEqual(r['max_calls'],54);self.assertEqual(len(r['checks']),54);self.assertNotIn(KEY,json.dumps(r))
    def test_single_service_six_calls(self):
        r=m.run_suite(KEY,'content',lambda *_:{},fake_php);self.assertEqual(r['calls_attempted'],6);self.assertFalse(r['production_enabled'])
    def test_failure_no_retries_and_no_error_text(self):
        def send(*args):raise m.transport.ProbeError('FORBIDDEN','EDGE_1010')
        r=m.run_suite(KEY,'all',send,fake_php);self.assertEqual(r['calls_attempted'],1);self.assertEqual(len(r['checks']),1);self.assertEqual(r['checks'][0]['diagnostic'],'EDGE_1010')
        def send(*args):raise RuntimeError(KEY)
        self.assertNotIn(KEY,json.dumps(m.run_suite(KEY,'content',send,fake_php)))
    def test_bad_scope_or_key_before_requests(self):
        for key,scope in [(None,'all'),(KEY,'unknown')]:
            with self.assertRaises(ValueError):m.run_suite(key,scope,lambda *_:self.fail('network'),fake_php)
    def test_guard_before_network(self):
        def php(*args):return {'model':'other','max_tokens':10000,'stream':False}
        r=m.run_suite(KEY,'content',lambda *_:self.fail('network'),php);self.assertEqual(r['calls_attempted'],0);self.assertEqual(r['status'],'FAIL')
    def test_secret_in_evaluated_output_never_saved(self):
        def php(*args):
            result=fake_php(*args)
            if args[0]=='evaluate':result['findings']=[{'recommendation':KEY}]
            return result
        r=m.run_suite(KEY,'content',lambda *_:{},php);self.assertEqual(r['status'],'FAIL');self.assertNotIn(KEY,json.dumps(r));self.assertEqual(r['calls_attempted'],1)
    def test_single_failure_case_only(self):
        r=m.run_suite(KEY,'keyword_recommendations',lambda *_:{},fake_php,language='uk',scenario='positive')
        self.assertEqual(r['calls_attempted'],1);self.assertEqual(r['max_calls'],1);self.assertEqual(r['checks'][0]['language'],'uk');self.assertEqual(r['checks'][0]['scenario'],'positive')
    def test_reason_and_usage_safe_on_contract_failure(self):
        def php(*args):
            if args[0]=='evaluate':raise m.QualityRejected('QUALITY_EVIDENCE_COVERAGE')
            return fake_php(*args)
        response={'usage':{'prompt_tokens':100,'completion_tokens':100,'total_tokens':200}}
        r=m.run_suite(KEY,'all',lambda *_:response,php)
        self.assertEqual(r['checks'][0]['reason'],'QUALITY_EVIDENCE_COVERAGE');self.assertEqual(r['checks'][0]['usage']['total_tokens'],200);self.assertEqual(r['requests_not_attempted'],53)
        for value in (KEY,{},[],None):
            self.assertEqual(m.QualityRejected(value).reason,'UNCLASSIFIED_CONTRACT_FAILURE')
    def test_bad_filter_before_network(self):
        for language,scenario in [('invalid','positive'),('en','invalid')]:
            with self.assertRaises(ValueError):m.run_suite(KEY,'content',lambda *_:self.fail('network'),fake_php,language=language,scenario=scenario)
if __name__=='__main__':unittest.main()
