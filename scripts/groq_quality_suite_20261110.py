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

def bridge(action, service, language, scenario, response=None):
    data = {'action':action,'service':service,'language':language,'scenario':scenario}
    if response is not None: data['response'] = response
    run = subprocess.run(['php',str(ROOT/'scripts/groq_quality_bridge_20261110.php')],
        input=json.dumps(data),text=True,capture_output=True,timeout=10,
        env={'PATH':os.environ.get('PATH','/usr/bin:/bin'),'LANG':'C.UTF-8'})
    # Never print PHP output/errors: evaluate input can contain untrusted provider text.
    if run.returncode: raise transport.ProbeError('QUALITY_CONTRACT_REJECTED')
    return json.loads(run.stdout)

def run_suite(key, selected, send=transport.send, php=bridge):
    if selected not in SERVICES + ('all',): raise ValueError('INVALID_SUITE_SCOPE')
    if not isinstance(key,str) or not transport.re.fullmatch(r'gsk_[A-Za-z0-9_-]{20,160}',key): raise ValueError('SECRET_CONFIGURATION')
    services = SERVICES if selected=='all' else (selected,)
    report = {'status':'PASS','model':'openai/gpt-oss-120b','scope':'Synthetic task oracles and product PHP validators; manual semantic review still required',
        'max_calls':len(services)*6,'max_output_tokens_per_call':512,'calls_attempted':0,'checks':[],
        'customer_data_sent':False,'customer_billing_touched':False,'production_enabled':False,'full_service_acceptance':False}
    for service in services:
        for language in ('en','ru','uk'):
            for scenario in ('positive','no_evidence'):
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
                    diagnostic = getattr(error,'diagnostic',None)
                    if diagnostic in transport.DIAGNOSTICS: failure['diagnostic'] = diagnostic
                    report['checks'].append(failure);report['status']='FAIL'
                    return report
    return report

def main():
    out = ROOT/'verification/groq-quality-actions/report.json'
    if out.exists() or any(p.is_symlink() for p in [out,*out.parents]):
        print('BLOCKED: NEW_SAFE_OUTPUT_REQUIRED');return 2
    if os.getenv('GROQ_QUALITY_AUTHORIZED')!='YES':
        print('BLOCKED: QUALITY_MANUAL_AUTHORIZATION_REQUIRED');return 2
    try: report = run_suite(os.getenv('GROQ_API_KEY'),os.getenv('GROQ_QUALITY_SERVICE','content'))
    except Exception:
        print('BLOCKED: QUALITY_CONFIGURATION');return 2
    out.parent.mkdir(parents=True,exist_ok=True);out.write_text(json.dumps(report,ensure_ascii=False,indent=2)+'\n')
    print(json.dumps({'status':report['status'],'calls_attempted':report['calls_attempted'],'report':str(out.relative_to(ROOT))}))
    return 0 if report['status']=='PASS' else 1

if __name__=='__main__': raise SystemExit(main())
