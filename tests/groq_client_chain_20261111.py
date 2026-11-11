"""Actual Python/PHP client-action bridge with injected synthetic transport; zero network."""
import importlib.util,json,os,shutil
from pathlib import Path
ROOT=Path(__file__).resolve().parents[1]
spec=importlib.util.spec_from_file_location('quality',ROOT/'scripts/groq_quality_suite_20261110.py');m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m)
OUT=ROOT/os.getenv('AIVISIORY_GROQ_CHAIN_OUT','verification/groq-client-fixture-check');generated=ROOT/'verification/groq-client-actions'
if OUT.exists() or generated.exists() or not OUT.resolve().is_relative_to((ROOT/'verification').resolve()):raise SystemExit('NEW_PROOF_REQUIRED')
for parent in OUT.parents:
 if parent==ROOT:break
 if (parent/'receipt.json').exists():raise SystemExit('SEALED_PROOF_REFUSED')
OUT.mkdir(parents=True);before=os.environ.get('GROQ_VALIDATE_CLIENT_CHAIN');os.environ['GROQ_VALIDATE_CLIENT_CHAIN']='YES';calls=0

def fake(body,key):
 global calls
 calls+=1;payload=json.loads(body['messages'][1]['content']);service=payload['service_id'];refs=[row['ref'] for row in payload['evidence']]
 finding={'finding':m.CASES[service]['expected_finding'],'evidence_refs':refs,'confidence':'LOW','recommendation':'Review supplied fields','verification_method':'Compare the supplied fields'}
 if service=='content_gaps':finding.update(recommendation='Review your content for the missing topic',verification_method='Compare own_topics with supplied_competitor_topics')
 if service=='search_intent':finding['verification_method']='Check query for purchase word buy'
 if service=='ctr_opportunities':finding.update(recommendation='Review the data source before choosing changes',verification_method='Recompute clicks / impressions and check position in range 1-10')
 return {'id':'chatcmpl-synthetic-'+service,'object':'chat.completion','model':'openai/gpt-oss-120b','choices':[{'index':0,'finish_reason':'stop','message':{'role':'assistant','content':json.dumps({'findings':[finding]})}}],'usage':{'prompt_tokens':100,'completion_tokens':50,'total_tokens':150}}
try:
 report=m.run_suite('gsk_'+'x'*32,'all',send=fake,language='en',scenario='positive')
 assert report['status']=='PASS' and report['calls_attempted']==calls==9
 files=list(generated.glob('*.json'));assert len(files)==9
 for path in files:
  d=json.loads(path.read_text());assert d['status']=='PASS' and not d['database_saved'] and not d['customer_charge_allowed']
 (OUT/'summary.json').write_text(json.dumps({'status':'PASS','fake_calls':calls,'real_calls':0,'client_records':len(files),'scope':'Actual Python/PHP client action,synthetic envelopes,HTML/PDF hashes;no real provider request'},indent=2)+'\n')
finally:
 if before is None:os.environ.pop('GROQ_VALIDATE_CLIENT_CHAIN',None)
 else:os.environ['GROQ_VALIDATE_CLIENT_CHAIN']=before
 if generated.exists():shutil.move(str(generated),str(OUT/'synthetic-client-records'))
print('PASS nine synthetic client-action chains;real calls0')
