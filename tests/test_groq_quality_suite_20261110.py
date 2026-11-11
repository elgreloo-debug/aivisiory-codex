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
    def test_prior_suite_checkpoint_cannot_skip_new_prompt_cases(self):
        with self.assertRaisesRegex(ValueError,'CHECKPOINT_SUITE_DRIFT'):m.pending_cases()
    def test_all_scoped_cases_include_nonempty_counterexamples(self):
        r=m.run_suite(KEY,'all',lambda *_:{},fake_php,scenario='all')
        self.assertEqual(r['calls_attempted'],81);self.assertEqual(len([c for c in r['checks'] if c['scenario']=='negative']),27)
        self.assertEqual(r['suite_version'],'groq-quality-scoped-20261111')
        detail=m.run_suite(KEY,'review_findings',lambda *_:{},fake_php,language='all',scenario='all')
        self.assertEqual(detail['max_calls'],27)
        self.assertEqual({c['service'] for c in detail['checks']},set(m.DETAIL_SERVICES))
    def test_distinct_contract_failure_can_continue_but_http_cannot(self):
        cases={('content','en','positive'),('content','en','no_evidence')}
        def php(*args):
            if args[0]=='evaluate' and args[3]=='positive':raise m.QualityRejected('QUALITY_ORACLE_MISMATCH')
            return fake_php(*args)
        r=m.run_suite(KEY,'content',lambda *_:{},php,only_cases=cases,continue_quality_failures=True)
        self.assertEqual(r['calls_attempted'],2);self.assertEqual(r['status'],'FAIL');self.assertEqual(r['checks'][1]['status'],'PASS')
        def send(*args):raise m.transport.ProbeError('RATE_LIMITED')
        r=m.run_suite(KEY,'content',send,php,only_cases=cases,continue_quality_failures=True)
        self.assertEqual(r['calls_attempted'],1);self.assertEqual(r['checks'][0]['code'],'RATE_LIMITED')
    def test_checkpoint_drift_and_path_escape_rejected(self):
        import tempfile,hashlib
        with tempfile.TemporaryDirectory() as directory:
            root=Path(directory);(root/'config').mkdir();(root/'verification').mkdir();(root/'tests/fixtures/groq_quality_20261110').mkdir(parents=True)
            fixture=root/'tests/fixtures/groq_quality_20261110/cases.json';fixture.write_text('{}')
            report=root/'verification/report.json';report.write_text(json.dumps({'suite_version':m.SUITE_VERSION,'execution_complete':True,'model':'openai/gpt-oss-120b','checks':[{'service':'content','language':'en','scenario':'positive','status':'PASS'},{'service':'content','language':'en','scenario':'no_evidence','status':'FAIL'}]}))
            rules=root/'tests/fixtures/groq_quality_20261111/rules.json';rules.parent.mkdir(parents=True);rules.write_text('{}')
            row={'path':'verification/report.json','sha256':hashlib.sha256(report.read_bytes()).hexdigest()}
            checkpoint={'suite_version':m.SUITE_VERSION,'execution_complete':True,'model':'openai/gpt-oss-120b','fixture_sha256':hashlib.sha256(fixture.read_bytes()).hexdigest(),'semantic_fixture_sha256':hashlib.sha256(rules.read_bytes()).hexdigest(),'reports':[row],'seen_cases':2,'remaining_cases':79}
            cp=root/'config/groq_benchmark_checkpoint_20261111.json';cp.write_text(json.dumps(checkpoint))
            self.assertEqual(len(m.pending_cases(root)),79)
            from unittest.mock import patch
            with patch.dict(m.os.environ,{'GROQ_VALIDATE_CLIENT_CHAIN':'YES'}):
                with self.assertRaisesRegex(ValueError,'CHECKPOINT_CLIENT_SCOPE_DRIFT'):m.pending_cases(root)
            report.write_text('changed')
            with self.assertRaisesRegex(ValueError,'REPORT_DRIFT'):m.pending_cases(root)
            row['path']='../escape';cp.write_text(json.dumps(checkpoint))
            with self.assertRaisesRegex(ValueError,'UNSAFE_PATH'):m.pending_cases(root)
    def test_empty_pending_is_not_full_acceptance(self):
        with self.assertRaisesRegex(ValueError,'NO_UNATTEMPTED_CASES'):m.run_suite(KEY,'content',lambda *_:self.fail('network'),fake_php,only_cases=set())
    def test_rejection_summary_has_no_free_text_or_secret(self):
        response={'choices':[{'message':{'content':json.dumps({'findings':[{'finding':KEY,'confidence':KEY,'evidence_refs':['fact_0',KEY],'recommendation':KEY}]})}}]}
        summary=m.safe_rejection_summary(response,'content')
        self.assertNotIn(KEY,json.dumps(summary));self.assertEqual(summary['observed_label'],'UNKNOWN_LABEL');self.assertEqual(summary['evidence_refs'],['fact_0'])
        response['choices'][0]['message']['content']=json.dumps({'findings':[{'finding':'MISSING_TITLE','confidence':'HIGH','evidence_refs':[]}]})
        self.assertEqual(m.safe_rejection_summary(response,'content')['confidence'],'HIGH')
    def test_partial_progress_never_claims_pass_or_loses_inflight_count(self):
        snapshots=[]
        def record(report):snapshots.append(json.loads(json.dumps(report)))
        result=m.run_suite(KEY,'content',lambda *_:{},fake_php,language='en',scenario='positive',on_progress=record)
        self.assertEqual(result['status'],'PASS');self.assertTrue(result['execution_complete'])
        self.assertEqual(snapshots[0]['status'],'RUNNING');self.assertFalse(snapshots[0]['execution_complete'])
        self.assertEqual(snapshots[1]['calls_attempted'],1);self.assertEqual(snapshots[1]['case_in_progress']['service'],'content')
        self.assertTrue(snapshots[-1]['execution_complete']);self.assertNotIn(KEY,json.dumps(snapshots))
    def test_main_persists_atomic_sanitized_report(self):
        import tempfile
        from unittest.mock import patch
        with tempfile.TemporaryDirectory() as directory:
            report={'status':'PASS','calls_attempted':1,'execution_complete':True,'checks':[]}
            with patch.object(m,'ROOT',Path(directory)),patch.object(m,'run_suite',return_value=report),patch.dict(m.os.environ,{'GROQ_QUALITY_AUTHORIZED':'YES','GROQ_API_KEY':KEY},clear=True):
                self.assertEqual(m.main(),0)
            path=Path(directory)/'verification/groq-quality-actions/report.json'
            self.assertEqual(json.loads(path.read_text()),report);self.assertNotIn(KEY,path.read_text());self.assertEqual(list(path.parent.glob('.groq-progress-*')),[])
if __name__=='__main__':unittest.main()
