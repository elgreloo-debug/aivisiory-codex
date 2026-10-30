#!/usr/bin/env python3
"""Inventory every project file and check freshness markers and file-level integrity."""
from __future__ import annotations
import csv, hashlib, json, re, zipfile, pathlib, urllib.parse, mimetypes, collections, datetime, subprocess
from html.parser import HTMLParser
ROOT=pathlib.Path(__file__).resolve().parents[1]
OUT=ROOT/'verification/v492'
OUT.mkdir(parents=True,exist_ok=True)
INVENTORY=OUT/'file_currentness_inventory_v492.csv'
REPORT=OUT/'file_currentness_report_v492.json'
EXCLUDE_PREFIXES=('verification/v492/',)
EXCLUDE_FILES={
 'deliverables/AIVisiory_v492_File_Currentness_Audit_2026-10-28.zip',
 'deliverables/AIVisiory_v492_File_Currentness_Audit_2026-10-28.zip.sha256',
}
CURRENT_POINTERS={
 'README.md','AGENTS.md','docs/MANDATORY_PROMPT_COMPLIANCE.md','docs/REMAINING_TO_LAUNCH.md',
 'docs/LAUNCH_READINESS.md','docs/LAUNCH_BLOCKERS.md','docs/FULL_PROJECT_AUDIT.md',
 'docs/SECURITY_AUDIT.md','docs/TEST_RESULTS.md','docs/FINAL_RELEASE_MANIFEST.md',
 'docs/DEFECT_REGISTER.md','docs/PHP_LINT_RESULTS.json','docs/SERVICE_CROSSWALK.csv',
 'docs/SERVICE_REGISTRY_35.md','docs/PRODUCT_PILOT_PLAN.md',
 'scripts/file_currentness_audit_v492.py','docs/IMPLEMENTATION_v492_RU.md',
 'docs/REMAINING_TO_LAUNCH_v492_RU.md'
}
VERSION_MARKER=re.compile(r'(?:^|[/_.-])v?\d{3,4}(?:[/_.-]|$)',re.I)
LINK_RE=re.compile(r'(?<!!)\[[^\]]*\]\(([^)]+)\)')
def rel(p:pathlib.Path)->str:return p.relative_to(ROOT).as_posix()
def sha(p:pathlib.Path)->str:
 h=hashlib.sha256()
 with p.open('rb') as f:
  for chunk in iter(lambda:f.read(1024*1024),b''):h.update(chunk)
 return h.hexdigest()
def category(r:str)->str:
 if r.startswith(('src/','public/')):return 'runtime_code_or_asset'
 if r.startswith('tests/'):return 'test'
 if r.startswith('scripts/'):return 'developer_tool'
 if r.startswith('sql/'):return 'migration'
 if r.startswith(('config/','content/','resources/','infra/','tools/')):return 'runtime_config_or_data'
 if r.startswith('verification/'):return 'generated_verification'
 if r.startswith('audit/'):return 'historical_audit'
 if r.startswith('docs/'):return 'documentation'
 if r.startswith('deliverables/'):return 'release_archive_or_sidecar'
 return 'root_project_file'
def freshness(r:str)->str:
 if r in CURRENT_POINTERS:return 'current_handoff_or_reference'
 if '/__pycache__/' in '/'+r or r.endswith('.pyc'):return 'generated_cache'
 if r.startswith(('verification/v','audit/v')):return 'historical_versioned_evidence'
 if r.startswith('deliverables/') and r.endswith('.zip'):return 'versioned_archive_snapshot'
 if r.startswith(('src/','public/','tests/','scripts/','sql/','config/','content/','resources/','infra/','tools/')):return 'active_project_file_reviewed'
 if r.startswith('docs/') and VERSION_MARKER.search(r) and 'v492' in r.lower():return 'current_versioned_report'
 if r.startswith('docs/') and VERSION_MARKER.search(r):return 'historical_versioned_document'
 if VERSION_MARKER.search(r):return 'versioned_or_historical_snapshot'
 if r.startswith('docs/'):return 'unversioned_document_reviewed'
 return 'unversioned_project_file_reviewed'
def link_check(p:pathlib.Path,text:str)->tuple[int,list[str]]:
 misses=[]
 for raw in LINK_RE.findall(text):
  target=urllib.parse.unquote(raw.strip().split()[0].strip('<>'))
  u=urllib.parse.urlsplit(target)
  if u.scheme or target.startswith(('#','//')):continue
  pathpart=u.path
  if not pathpart:continue
  q=(ROOT/pathpart.lstrip('/')) if pathpart.startswith('/') else (p.parent/pathpart)
  if not q.exists():misses.append(target)
 return len(misses),misses
rows=[];errors=[];counts=collections.Counter();categories=collections.Counter();freshness_counts=collections.Counter();link_errors=[]
all_files=sorted(p for p in ROOT.rglob('*') if p.is_file() and '.git' not in p.parts)
for p in all_files:
 r=rel(p)
 if any(r.startswith(x) for x in EXCLUDE_PREFIXES) or r in EXCLUDE_FILES:continue
 ext=p.suffix.lower(); status='PRESENT_HASHED'; details=''; broken=0; data=None
 try:
  if ext in {'.md','.txt','.csv','.json','.php','.py','.sql','.js','.cjs','.css','.sh','.log','.err','.htaccess','.dockerfile','.html','.conf','.yml','.yaml','.ps1','.cmd','.env'} or not ext:
   data=p.read_bytes()
   try:text=data.decode('utf-8-sig')
   except UnicodeDecodeError:text=None;status='BINARY_OR_NON_UTF8_PRESENT'
   if text is not None:
    status='UTF8_READ_PASS'
    if ext=='.json':
     try:json.loads(text);status='JSON_PARSE_PASS'
     except Exception as e:status='JSON_PARSE_FAIL';details=str(e)
    elif ext=='.csv':
     try:
      with p.open(encoding='utf-8-sig',newline='') as f:
       reader=csv.reader(f);sum(1 for _ in reader)
      status='CSV_PARSE_PASS'
     except Exception as e:status='CSV_PARSE_FAIL';details=str(e)
    elif ext=='.md':
     broken,misses=link_check(p,text)
     status='MARKDOWN_READ_PASS' if broken==0 else 'MARKDOWN_MISSING_LOCAL_LINKS'
     if broken:details='; '.join(misses[:8]);link_errors.append({'file':r,'count':broken,'targets':misses[:12]})
    elif ext=='.html':
     try:
      parser=HTMLParser(convert_charrefs=True);parser.feed(text);parser.close();status='HTML_PARSE_PASS'
     except Exception as e:status='HTML_PARSE_FAIL';details=str(e)
  elif ext=='.zip':
   try:
    with zipfile.ZipFile(p) as z:
     bad=z.testzip()
    status='ZIP_INTEGRITY_PASS' if bad is None else 'ZIP_INTEGRITY_FAIL';details='' if bad is None else bad
   except Exception as e:status='ZIP_INTEGRITY_FAIL';details=str(e)
  elif ext=='.sha256':
   try:
    line=p.read_text(encoding='utf-8').strip().split()
    name=line[1].lstrip('*') if len(line)>1 else ''
    candidates=[p.parent/name,ROOT/name]
    target=next((x for x in candidates if x.is_file()),candidates[0])
    if len(line)<2 or not target.is_file():status='SHA256_TARGET_MISSING'
    elif sha(target)!=line[0].lower():status='SHA256_MISMATCH'
    else:status='SHA256_MATCH'
   except Exception as e:status='SHA256_CHECK_FAIL';details=str(e)
  elif ext=='.svg':
   import xml.etree.ElementTree as ET
   try:ET.parse(p);status='XML_PARSE_PASS'
   except Exception as e:status='XML_PARSE_FAIL';details=str(e)
  elif ext=='.pdf':
   q=subprocess.run(['pdfinfo',str(p)],capture_output=True,text=True,timeout=10)
   status='PDFINFO_PASS' if q.returncode==0 else 'PDFINFO_FAIL';details='' if q.returncode==0 else (q.stderr or q.stdout)[-600:]
  elif ext=='.ttf':
   q=subprocess.run(['fc-scan','--format','%{family} %{style}',str(p)],capture_output=True,text=True,timeout=10)
   status='FONT_METADATA_PASS' if q.returncode==0 else 'FONT_METADATA_FAIL';details=q.stdout.strip() if q.returncode==0 else q.stderr[-600:]
  elif ext=='.pyc':
   status='GENERATED_CACHE_PRESENT';details='Bytecode cache is not source of truth; corresponding Python source is audited separately.'
  else:
   try:p.read_bytes();status='PRESENT_OPAQUE_RUNTIME_NOT_CHECKED'
   except Exception as e:status='FILE_READ_FAIL';details=str(e)
 except Exception as e:
  status='AUDIT_EXCEPTION';details=type(e).__name__+': '+str(e)
 row={'path':r,'bytes':p.stat().st_size,'sha256':sha(p),'category':category(r),'currentness':freshness(r),'validation':status,'broken_local_links':broken,'details':details}
 rows.append(row);counts[status]+=1;categories[row['category']]+=1;freshness_counts[row['currentness']]+=1
 if status.endswith('_FAIL') or status in {'SHA256_TARGET_MISSING','SHA256_MISMATCH','FILE_READ_FAIL','AUDIT_EXCEPTION'}:errors.append({'file':r,'status':status,'details':details})
with INVENTORY.open('w',encoding='utf-8',newline='') as f:
 w=csv.DictWriter(f,fieldnames=['path','bytes','sha256','category','currentness','validation','broken_local_links','details']);w.writeheader();w.writerows(rows)
services=json.loads((ROOT/'config/services.json').read_text(encoding='utf-8'))
factors=json.loads((ROOT/'config/factors.json').read_text(encoding='utf-8'))
with (ROOT/'docs/SERVICE_CROSSWALK.csv').open(encoding='utf-8-sig',newline='') as f:crosswalk=list(csv.DictReader(f))
with (ROOT/'verification/v492/SERVICE_35_DEVELOPMENT_MATRIX_v492.csv').open(encoding='utf-8-sig',newline='') as f:matrix=list(csv.DictReader(f))
cross_ids={r['id'] for r in crosswalk};service_ids={r['id'] for r in services};factor_ids={r['ID'] for r in factors}
matrix_by_id={r['service_id']:r for r in matrix}
crosswalk_mismatches=[r['id'] for r in crosswalk if r['id'] not in matrix_by_id or r.get('implementation')!=matrix_by_id[r['id']]['development_classification'] or r.get('acceptance_status')!=matrix_by_id[r['id']]['acceptance_status']]
semantic={'services':len(services),'unique_service_ids':len(service_ids),'factors':len(factors),'unique_factor_ids':len(factor_ids),'crosswalk_rows':len(crosswalk),'crosswalk_unknown_or_missing_ids':sorted(cross_ids.symmetric_difference(service_ids)),'crosswalk_status_mismatches':crosswalk_mismatches,'status':'PASS' if len(services)==35 and len(service_ids)==35 and len(factors)==349 and len(factor_ids)==349 and cross_ids==service_ids and not crosswalk_mismatches else 'FAIL'}
summary={'version':'v492','date':'2026-10-28','scope':'All files in the project tree except this audit output directory and its own not-yet-built archive/checksum. Historical versioned files are retained and labeled; age alone is not a defect.','files_inventoried':len(rows),'bytes_inventoried':sum(r['bytes'] for r in rows),'category_counts':dict(categories),'currentness_counts':dict(freshness_counts),'validation_counts':dict(counts),'failed_file_integrity_checks':errors,'markdown_link_findings':link_errors,'inventory_csv':str(INVENTORY.relative_to(ROOT)),'currentness_semantics':'CURRENT means reviewed as a current handoff/reference or active project file; versioned reports and archives remain historical evidence. This does not claim every code path was executed.'}
summary['semantic_registry_checks']=semantic
REPORT.write_text(json.dumps(summary,ensure_ascii=False,indent=2)+'\n',encoding='utf-8')
print(json.dumps({'files':len(rows),'bytes':summary['bytes_inventoried'],'categories':dict(categories),'validations':dict(counts),'integrity_failures':len(errors),'markdown_files_with_missing_links':len(link_errors)},ensure_ascii=False))
