"""Actual PHP subprocess chain with synthetic transport; no network/database/secret needed."""
import importlib.util,json
from pathlib import Path
ROOT=Path(__file__).resolve().parents[1]
spec=importlib.util.spec_from_file_location('quality_chain',ROOT/'scripts/groq_quality_suite_20261110.py');m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m)
n=0
def check(value):
    global n
    n+=1
    if not value: raise AssertionError('local quality chain')
cases=json.loads((ROOT/'tests/fixtures/groq_quality_20261110/cases.json').read_text())['cases'];calls=[]
def fake_send(body,key):
    calls.append(body);payload=json.loads(body['messages'][1]['content']);service=payload['service_id'];lang=payload['context']['language'];facts=payload['evidence']
    positive={f['field']:f['value'] for f in facts}=={f['field']:f['value'] for f in cases[service]['facts']}
    finding={'finding':cases[service]['expected_finding'],'evidence_refs':[f['ref'] for f in facts],'confidence':'LOW','recommendation':{'en':'Review supplied evidence','ru':'Проверьте предоставленные данные','uk':'Перевірте надані дані'}[lang],'verification_method':'Recheck the same supplied fields'}
    return {'object':'chat.completion','model':'openai/gpt-oss-120b','choices':[{'index':0,'finish_reason':'stop','message':{'role':'assistant','content':json.dumps({'findings':[finding] if positive else []})}}],'usage':{'prompt_tokens':100,'completion_tokens':100,'total_tokens':200}}
report=m.run_suite('gsk_'+'x'*24,'all',send=fake_send,scenario='all')
check(report['status']=='PASS' and report['calls_attempted']==81 and len(report['checks'])==81)
check(all(c['manual_semantic_review_required'] and not c['source_truth_verified'] and not c['product_integration_accepted'] for c in report['checks']))
check(all(c['max_tokens']==512 and c['stream'] is False for c in calls))
for row in report['checks']:check(len(row['findings'])==(1 if row['scenario']=='positive' else 0))
check({row['service'] for row in report['checks']}==set(cases))
def bad_send(body,key):
    response=fake_send(body,key);response['choices'][0]['message']['content']='{"findings":[{"finding":"INVENTED","revenue":999999}]}'
    return response
bad=m.run_suite('gsk_'+'x'*24,'all',send=bad_send)
check(bad['status']=='FAIL' and bad['calls_attempted']==1 and bad['checks'][0]['code']=='QUALITY_CONTRACT_REJECTED')
check(bad['checks'][0]['reason']=='INVALID_FINDING')
print(json.dumps({'status':'PASS','assertions':n,'scope':'Actual Python→PHP prepare→synthetic transport→PHP Groq validator→sanitized report for81 service/locale/scenario cases, fail-fast invalid answer. No network.'}))
