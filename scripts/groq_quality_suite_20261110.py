"""Manual synthetic task benchmark using PHP product validators; no customer data or DB."""
import importlib.util
import hashlib
import json
import os
from pathlib import Path
import subprocess
import time

ROOT = Path(__file__).resolve().parents[1]
spec = importlib.util.spec_from_file_location('groq_transport', ROOT/'scripts/groq_actions_smoke_20261110.py')
transport = importlib.util.module_from_spec(spec)
spec.loader.exec_module(transport)
CASES = json.loads((ROOT/'tests/fixtures/groq_quality_20261110/cases.json').read_text())['cases']
SERVICES = tuple(CASES)
SUITE_VERSION = 'groq-quality-scoped-20261111'
RULE_LABELS = {row['expected_finding'] for row in CASES.values()}

DETAIL_SERVICES = ('content_gaps','search_intent','ctr_opportunities')
QUALITY_REASONS = {'QUALITY_DETAIL_REQUIRED','QUALITY_CONTENT_TARGET_REQUIRED','QUALITY_INTENT_VERIFICATION_REQUIRED','QUALITY_UNSUPPORTED_CAMPAIGN_CONTEXT','QUALITY_CTR_VERIFICATION_REQUIRED','QUALITY_CTR_SOURCE_CONFIRMATION_REQUIRED','QUALITY_VERIFICATION_LOCALE_REQUIRED','CLIENT_CHAIN_REJECTED','CLIENT_CHAIN_REQUEST_ID_REQUIRED','CLIENT_CHAIN_EMPTY_EVIDENCE','QUALITY_TOKEN_CAP_EXCEEDED','QUALITY_FINDING_COUNT','QUALITY_ORACLE_MISMATCH',
    'QUALITY_EVIDENCE_COVERAGE','QUALITY_LOCALE_INSTRUCTION','INCOMPLETE_RESPONSE','MODEL_MISMATCH',
    'INVALID_USAGE','INCONSISTENT_USAGE','MISSING_USAGE','GROQ_ERROR_RESPONSE','INVALID_CHOICES',
    'INVALID_GROQ_JSON','INVALID_GROQ_ENVELOPE','NOT_CHAT_COMPLETION','INVALID_FINDING',
    'INVALID_CONFIDENCE','INVALID_RECOMMENDATION','INVALID_VERIFICATION_METHOD',
    'UNKNOWN_EVIDENCE_REFERENCE','MISSING_EVIDENCE_REFERENCES','INVALID_MODEL_JSON',
    'UNCLASSIFIED_CONTRACT_FAILURE'}

class QualityRejected(transport.ProbeError):
    def __init__(self, reason):
        super().__init__('QUALITY_CONTRACT_REJECTED')
        self.reason = reason if isinstance(reason,str) and reason in QUALITY_REASONS else 'UNCLASSIFIED_CONTRACT_FAILURE'

def bridge(action, service, language, scenario, response=None):
    if action=='evaluate' and scenario!='no_evidence' and os.getenv('GROQ_VALIDATE_CLIENT_CHAIN')=='YES': action='evaluate_client'
    data = {'action':action,'service':service,'language':language,'scenario':scenario}
    if response is not None: data['response'] = response
    run = subprocess.run(['php',str(ROOT/'scripts/groq_quality_bridge_20261110.php')],
        input=json.dumps(data),text=True,capture_output=True,timeout=10,
        env={'PATH':os.environ.get('PATH','/usr/bin:/bin'),'LANG':'C.UTF-8'})
    # Never print PHP output/errors: evaluate input can contain untrusted provider text.
    if run.returncode:
        try: reason = json.loads(run.stdout).get('reason')
        except (ValueError, AttributeError): reason = None
        raise QualityRejected(reason)
    return json.loads(run.stdout)

def safe_rejection_summary(response, service):
    try:
        content=response['choices'][0]['message']['content']
        if not isinstance(content,str) or len(content)>131072:return {}
        findings=json.loads(content)['findings']
        if not isinstance(findings,list) or len(findings)!=1 or not isinstance(findings[0],dict):return {}
        row=findings[0];label=row.get('finding');confidence=row.get('confidence');refs=row.get('evidence_refs')
        return {'expected_label':CASES[service]['expected_finding'],
                'observed_label':label if isinstance(label,str) and label in RULE_LABELS else 'UNKNOWN_LABEL',
                'confidence':confidence if isinstance(confidence,str) and confidence in ('LOW','MEDIUM','HIGH') else 'UNKNOWN',
                'evidence_refs':[r for r in refs[:20] if isinstance(r,str) and transport.re.fullmatch(r'fact_[0-9]{1,3}',r)] if isinstance(refs,list) else []}
    except (ValueError,KeyError,TypeError,IndexError):return {}

def pending_cases(root=ROOT):
    checkpoint = json.loads((root/'config/groq_benchmark_checkpoint_20261111.json').read_text())
    if checkpoint.get('suite_version')!=SUITE_VERSION:raise ValueError('CHECKPOINT_SUITE_DRIFT')
    fixture = root/'tests/fixtures/groq_quality_20261110/cases.json'
    if checkpoint.get('model')!='openai/gpt-oss-120b' or hashlib.sha256(fixture.read_bytes()).hexdigest()!=checkpoint.get('fixture_sha256'):
        raise ValueError('CHECKPOINT_FIXTURE_DRIFT')
    semantic_fixture=root/'tests/fixtures/groq_quality_20261111/rules.json'
    if hashlib.sha256(semantic_fixture.read_bytes()).hexdigest()!=checkpoint.get('semantic_fixture_sha256'):raise ValueError('CHECKPOINT_FIXTURE_DRIFT')
    all_cases={(service,lang,scenario) for service in SERVICES for lang in ('en','ru','uk') for scenario in ('positive','negative','no_evidence')}
    seen=set()
    for row in checkpoint['reports']:
        rel=Path(row['path'])
        path=root/rel
        if rel.is_absolute() or '..' in rel.parts or not rel.parts or rel.parts[0]!='verification' or any(p.is_symlink() for p in [path,*path.parents]):
            raise ValueError('CHECKPOINT_UNSAFE_PATH')
        raw=path.read_bytes()
        if hashlib.sha256(raw).hexdigest()!=row['sha256']:raise ValueError('CHECKPOINT_REPORT_DRIFT')
        report=json.loads(raw)
        if report.get('model')!='openai/gpt-oss-120b':raise ValueError('CHECKPOINT_MODEL_MISMATCH')
        if report.get('suite_version')!=SUITE_VERSION:raise ValueError('CHECKPOINT_SUITE_DRIFT')
        if os.getenv('GROQ_VALIDATE_CLIENT_CHAIN')=='YES' and report.get('client_chain_validation') is not True:raise ValueError('CHECKPOINT_CLIENT_SCOPE_DRIFT')
        if report.get('execution_complete') is not True:raise ValueError('CHECKPOINT_INCOMPLETE_REPORT')
        for case in report['checks']:
            key=(case['service'],case['language'],case['scenario'])
            if key not in all_cases or case.get('status') not in ('PASS','FAIL'):raise ValueError('CHECKPOINT_INVALID_CASE')
            seen.add(key)
    if len(seen)!=checkpoint['seen_cases'] or len(all_cases-seen)!=checkpoint['remaining_cases']:raise ValueError('CHECKPOINT_COUNT_MISMATCH')
    return all_cases-seen

def run_suite(key, selected, send=transport.send, php=bridge, language='all', scenario='both', only_cases=None, continue_quality_failures=False, on_progress=None):
    if selected not in SERVICES + ('all','review_findings'): raise ValueError('INVALID_SUITE_SCOPE')
    if not isinstance(key,str) or not transport.re.fullmatch(r'gsk_[A-Za-z0-9_-]{20,160}',key): raise ValueError('SECRET_CONFIGURATION')
    if language not in ('all','en','ru','uk') or scenario not in ('all','both','positive','negative','no_evidence'): raise ValueError('INVALID_CASE_FILTER')
    services = SERVICES if selected=='all' else (DETAIL_SERVICES if selected=='review_findings' else (selected,))
    languages = ('en','ru','uk') if language=='all' else (language,)
    scenarios = ('positive','negative','no_evidence') if scenario=='all' else (('positive','no_evidence') if scenario=='both' else (scenario,))
    plan=[(s,l,c) for s in services for l in languages for c in scenarios if only_cases is None or (s,l,c) in only_cases]
    if not plan:raise ValueError('NO_UNATTEMPTED_CASES')
    report = {'suite_version':SUITE_VERSION,'status':'RUNNING','execution_complete':False,'model':'openai/gpt-oss-120b','scope':'Synthetic task oracles and product PHP validators; manual semantic review still required',
        'client_chain_validation':os.getenv('GROQ_VALIDATE_CLIENT_CHAIN')=='YES','max_calls':len(plan),'previous_cases_skipped':len(services)*len(languages)*len(scenarios)-len(plan),'continue_quality_failures':continue_quality_failures,'max_output_tokens_per_call':512,'calls_attempted':0,'checks':[],
        'customer_data_sent':False,'customer_billing_touched':False,'production_enabled':False,'full_service_acceptance':False}
    if on_progress:on_progress(report)
    for service in services:
        for language in languages:
            for scenario in scenarios:
                if (service,language,scenario) not in plan:continue
                response = None
                try:
                    body = php('prepare',service,language,scenario)
                    if body.get('model')!='openai/gpt-oss-120b' or body.get('max_tokens')!=512 or body.get('stream') is not False: raise ValueError('UNSAFE_BENCHMARK_BODY')
                    started = time.monotonic();report['calls_attempted'] += 1
                    report['case_in_progress']={'service':service,'language':language,'scenario':scenario}
                    if on_progress:on_progress(report)
                    response = send(body,key)
                    check = php('evaluate',service,language,scenario,response)
                    if check.get('status')!='PASS': raise ValueError('QUALITY_CONTRACT_REJECTED')
                    # Fixed whitelist; no arbitrary provider envelopes/errors/headers persisted.
                    safe = {field:check[field] for field in ('status','service','language','scenario','usage','findings','redactions','manual_semantic_review_required','source_truth_verified','product_integration_accepted')}
                    safe['elapsed_ms'] = int((time.monotonic()-started)*1000)
                    # Defense against accidentally echoing the actual credential in synthetic output.
                    if key in json.dumps(safe,ensure_ascii=False): raise ValueError('SECRET_OUTPUT_REJECTED')
                    report['checks'].append(safe)
                    report.pop('case_in_progress',None)
                    if on_progress:on_progress(report)
                except Exception as error:
                    code = str(error) if isinstance(error,transport.ProbeError) and str(error) in {'AUTH_ERROR','FORBIDDEN','RATE_LIMITED','NETWORK_OR_TIMEOUT','MODEL_OR_ROUTE_UNAVAILABLE','QUALITY_CONTRACT_REJECTED','REQUEST_TOO_LARGE','RESPONSE_TOO_LARGE'} else 'QUALITY_PROBE_FAILED'
                    failure = {'status':'FAIL','service':service,'language':language,'scenario':scenario,'code':code}
                    reason = getattr(error,'reason',None)
                    if isinstance(reason,str) and reason in QUALITY_REASONS: failure['reason'] = reason
                    if isinstance(error,QualityRejected):
                        summary = safe_rejection_summary(response,service)
                        if summary:failure['contract_summary'] = summary
                    usage = response.get('usage') if isinstance(response,dict) else None
                    if isinstance(usage,dict) and all(type(usage.get(k)) is int and 0<=usage[k]<=1000000 for k in ('prompt_tokens','completion_tokens','total_tokens')) and usage['total_tokens']==usage['prompt_tokens']+usage['completion_tokens']:
                        failure['usage'] = {k:usage[k] for k in ('prompt_tokens','completion_tokens','total_tokens')}
                    diagnostic = getattr(error,'diagnostic',None)
                    if diagnostic in transport.DIAGNOSTICS: failure['diagnostic'] = diagnostic
                    report['checks'].append(failure);report['status']='FAIL'
                    report.pop('case_in_progress',None)
                    if on_progress:on_progress(report)
                    report['requests_not_attempted'] = report['max_calls']-report['calls_attempted']
                    if continue_quality_failures and isinstance(error,QualityRejected):continue
                    report['execution_complete']=True
                    if on_progress:on_progress(report)
                    return report
    if report['status']=='RUNNING':report['status']='PASS'
    report['execution_complete']=True
    report['requests_not_attempted'] = report['max_calls']-report['calls_attempted']
    if on_progress:on_progress(report)
    return report

def main():
    out = ROOT/'verification/groq-quality-actions/report.json'
    if out.exists() or any(p.is_symlink() for p in [out,*out.parents]):
        print('BLOCKED: NEW_SAFE_OUTPUT_REQUIRED');return 2
    if os.getenv('GROQ_QUALITY_AUTHORIZED')!='YES':
        print('BLOCKED: QUALITY_MANUAL_AUTHORIZATION_REQUIRED');return 2
    def persist_progress(report):
        import tempfile
        out.parent.mkdir(parents=True,exist_ok=True)
        fd,name=tempfile.mkstemp(prefix='.groq-progress-',dir=out.parent)
        try:
            with os.fdopen(fd,'w') as stream:json.dump(report,stream,ensure_ascii=False,indent=2);stream.write('\n')
            os.replace(name,out)
        finally:
            Path(name).unlink(missing_ok=True)
    try: report = run_suite(os.getenv('GROQ_API_KEY'),os.getenv('GROQ_QUALITY_SERVICE','content'),language=os.getenv('GROQ_QUALITY_LANGUAGE','all'),scenario=os.getenv('GROQ_QUALITY_SCENARIO','all'),only_cases=pending_cases() if os.getenv('GROQ_QUALITY_PENDING_ONLY')=='YES' else None,continue_quality_failures=os.getenv('GROQ_CONTINUE_QUALITY_FAILURES')=='YES',on_progress=persist_progress)
    except Exception:
        print('BLOCKED: QUALITY_CONFIGURATION');return 2
    persist_progress(report)
    print(json.dumps({'status':report['status'],'calls_attempted':report['calls_attempted'],'report':str(out.relative_to(ROOT))}))
    return 0 if report['status']=='PASS' else 1

if __name__=='__main__': raise SystemExit(main())
