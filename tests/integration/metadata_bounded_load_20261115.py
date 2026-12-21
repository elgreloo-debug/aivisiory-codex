"""Four PHP workers, literal metadata oracles, synthetic supplied HTML;not endurance/SLA."""
import concurrent.futures,json,os,pathlib,subprocess,time
if not __debug__:raise RuntimeError('ASSERTIONS_REQUIRED')
ROOT=pathlib.Path(__file__).resolve().parents[2]
OUT=ROOT/os.getenv('AIVISIORY_LOAD_OUT','verification/metadata-bounded-load-2026-11-15/results.json')
if not OUT.resolve().is_relative_to((ROOT/'verification').resolve()) or OUT.is_symlink():raise RuntimeError('PRIVATE_OUTPUT_REQUIRED')
HELPER=['php','tests/support/MetadataLoadFixture20261115.php']
if os.getenv('AIVISIORY_DISPOSABLE_DB')!='YES':raise SystemExit(77)
if OUT.exists():raise RuntimeError('NEW_PROOF_REQUIRED')
def helper(action):return subprocess.check_output(HELPER+[action],cwd=ROOT,text=True,timeout=20).strip()
def worker(i):
 p=subprocess.run(['php','-d','memory_limit=256M','tests/support/MetadataLoadWorker20261115.php'],cwd=ROOT,text=True,capture_output=True,timeout=90)
 if p.returncode:raise RuntimeError('METADATA_WORKER_FAILED '+p.stderr[:600])
 return json.loads(p.stdout)
created=False;result={'status':'FAILED','cleanup':False}
try:
 assert helper('create')=='CREATED';created=True;start=time.monotonic()
 with concurrent.futures.ThreadPoolExecutor(max_workers=4) as pool:r=list(pool.map(worker,range(4)))
 elapsed=time.monotonic()-start;ids=[i for x in r for i in x['saved_ids']]
 assert len(ids)==len(set(ids))==48 and helper('count')=='48'
 assert all(x['checks']==72 and x['php_peak_bytes']<=256*1024*1024 for x in r)
 result={'status':'PASS','workers':r,'wall_seconds':round(elapsed,3),'unique_reports':48,'checks':sum(x['checks'] for x in r),'input_bytes_each':'>400000','limits':['Not endurance or production SLA','PHP peak is not container RSS/CPU','No provider,network fetch,PDF or real funds']}
finally:
 if created:result['cleanup']=helper('cleanup')=='CLEANED'
 OUT.parent.mkdir(parents=True,exist_ok=True);OUT.write_text(json.dumps(result,indent=2)+'\n')
print(json.dumps({k:v for k,v in result.items() if k!='workers'}))
