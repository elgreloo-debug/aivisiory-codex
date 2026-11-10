"""Manual synthetic task benchmark using PHP product validators; no customer data or DB."""
import importlib.util
import json
import os
from pathlib import Path
import subprocess
import time

ROOT = Path(__file__).resolve().parents[1]
spec = importlib.util.spec_from_file_location('groq_transport', ROOT/'scripts/groq_actions_smoke_20261110.py')
transport = importlib.util.module_from_spec(spec)
spec.loader.exec_module(transport)
SERVICES = tuple(json.loads((ROOT/'tests/fixtures/groq_quality_20261110/cases.json').read_text())['cases'])

QUALITY_REASONS = {'QUALITY_TOKEN_CAP_EXCEEDED','QUALITY_FINDING_COUNT','QUALITY_ORACLE_MISMATCH',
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

def run_suite(key, selected, send=transport.send, php=bridge, language='all', scenario='both'):
    if selected not in SERVICES + ('all',): raise ValueError('INVALID_SUITE_SCOPE')
    if not isinstance(key,str) or not transport.re.fullmatch(r'gsk_[A-Za-z0-9_-]{20,160}',key): raise ValueError('SECRET_CONFIGURATION')
    if language not in ('all','en','ru','uk') or scenario not in ('both','positive','no_evidence'): raise ValueError('INVALID_CASE_FILTER')
    services = SERVICES if selected=='all' else (selected,)
    languages = ('en','ru','uk') if language=='all' else (language,)
    scenarios = ('positive','no_evidence') if scenario=='both' else (scenario,)
    report = {'status':'PASS','model':'openai/gpt-oss-120b','scope':'Synthetic task oracles and product PHP validators; manual semantic review still required',
        'max_calls':len(services)*len(languages)*len(scenarios),'max_output_tokens_per_call':512,'calls_attempted':0,'checks':[],
        'customer_data_sent':False,'customer_billing_touched':False,'production_enabled':False,'full_service_acceptance':False}
    for service in services:
        for language in languages:
            for scenario in scenarios:
                response = None
                try:
                    body = php('prepare',service,language,scenario)
                    if body.get('model')!='openai/gpt-oss-120b' or body.get('max_tokens')!=512 or body.get('stream') is not False: raise ValueError('UNSAFE_BENCHMARK_BODY')
                    started = time.monotonic();report['calls_attempted'] += 1
                    response = send(body,key)
                    check = php('evaluate',service,language,scenario,response)
                    if check.get('status')!='PASS': raise ValueError('QUALITY_CONTRACT_REJECTED')
                    # Fixed whitelist; no arbitrary provider envelopes/errors/headers persisted.
                    safe = {field:check[field] for field in ('status','service','language','scenario','usage','findings','redactions','manual_semantic_review_required','source_truth_verified','product_integration_accepted')}
                    safe['elapsed_ms'] = int((time.monotonic()-started)*1000)
                    # Defense against accidentally echoing the actual credential in synthetic output.
                    if key in json.dumps(safe,ensure_ascii=False): raise ValueError('SECRET_OUTPUT_REJECTED')
                    report['checks'].append(safe)
                except Exception as error:
                    code = str(error) if isinstance(error,transport.ProbeError) and str(error) in {'AUTH_ERROR','FORBIDDEN','RATE_LIMITED','NETWORK_OR_TIMEOUT','MODEL_OR_ROUTE_UNAVAILABLE','QUALITY_CONTRACT_REJECTED','REQUEST_TOO_LARGE','RESPONSE_TOO_LARGE'} else 'QUALITY_PROBE_FAILED'
                    failure = {'status':'FAIL','service':service,'language':language,'scenario':scenario,'code':code}
                    reason = getattr(error,'reason',None)
                    if isinstance(reason,str) and reason in QUALITY_REASONS: failure['reason'] = reason
                    usage = response.get('usage') if isinstance(response,dict) else None
                    if isinstance(usage,dict) and all(type(usage.get(k)) is int and 0<=usage[k]<=1000000 for k in ('prompt_tokens','completion_tokens','total_tokens')) and usage['total_tokens']==usage['prompt_tokens']+usage['completion_tokens']:
                        failure['usage'] = {k:usage[k] for k in ('prompt_tokens','completion_tokens','total_tokens')}
                    diagnostic = getattr(error,'diagnostic',None)
                    if diagnostic in transport.DIAGNOSTICS: failure['diagnostic'] = diagnostic
                    report['checks'].append(failure);report['status']='FAIL'
                    report['requests_not_attempted'] = report['max_calls']-report['calls_attempted']
                    return report
    report['requests_not_attempted'] = report['max_calls']-report['calls_attempted']
    return report

def main():
    out = ROOT/'verification/groq-quality-actions/report.json'
    if out.exists() or any(p.is_symlink() for p in [out,*out.parents]):
        print('BLOCKED: NEW_SAFE_OUTPUT_REQUIRED');return 2
    if os.getenv('GROQ_QUALITY_AUTHORIZED')!='YES':
        print('BLOCKED: QUALITY_MANUAL_AUTHORIZATION_REQUIRED');return 2
    try: report = run_suite(os.getenv('GROQ_API_KEY'),os.getenv('GROQ_QUALITY_SERVICE','content'),language=os.getenv('GROQ_QUALITY_LANGUAGE','all'),scenario=os.getenv('GROQ_QUALITY_SCENARIO','both'))
    except Exception:
        print('BLOCKED: QUALITY_CONFIGURATION');return 2
    out.parent.mkdir(parents=True,exist_ok=True);out.write_text(json.dumps(report,ensure_ascii=False,indent=2)+'\n')
    print(json.dumps({'status':report['status'],'calls_attempted':report['calls_attempted'],'report':str(out.relative_to(ROOT))}))
    return 0 if report['status']=='PASS' else 1

if __name__=='__main__': raise SystemExit(main())
