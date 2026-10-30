#!/usr/bin/env python3
"""Evidence-based offline inventory; never equate local implementation with live readiness."""
import json, pathlib, re
root=pathlib.Path(__file__).resolve().parents[1]
services=json.loads((root/'config/services.json').read_text())
files=['LocalPageAnalyzer.php','LocalDataProcessors.php','LocalAdditionalProcessors.php','LocalOperationalProcessors.php']
local={}
for name in files:
    s=(root/'src/Services'/name).read_text()
    match=re.search(r'const\s+SUPPORTED\s*=\s*\[([^]]*)\]',s)
    if not match: raise RuntimeError('Missing supported registry: '+name)
    for service in re.findall(r"'([^']+)'",match.group(1)):
        if service in local: raise RuntimeError('Duplicate local processor '+service)
        local[service]=name
fixture_processors={'rank_tracking','competitor_analysis','pagespeed','backlinks'}
ids=[s['id'] for s in services]
if len(ids)!=35 or len(set(ids))!=35: raise RuntimeError('Expected 35 unique services')
if set(local)-set(ids) or fixture_processors-set(ids): raise RuntimeError('Processor absent from registry')
rows=[]
for s in services:
    id=s['id']
    mode='LOCAL_PROCESSOR' if id in local else ('FIXTURE_PROCESSOR' if id in fixture_processors else 'FIXTURE_REPLAY_ONLY')
    rows.append({'service':id,'name_ru':s.get('title_ru',''),'offline_mode':mode,'processor':local.get(id,'OfflineEvidenceExecutors.php' if id in fixture_processors else None),'live_api_verified':False,'mysql_verified':False,'production_ready':False,'blocking_gate':'MYSQL_AND_LIVE_INTEGRATION' if mode=='LOCAL_PROCESSOR' else 'REAL_PROVIDER_OR_PERSISTENCE_AND_MYSQL'})
summary={m:sum(r['offline_mode']==m for r in rows) for m in ['LOCAL_PROCESSOR','FIXTURE_PROCESSOR','FIXTURE_REPLAY_ONLY']}
report={'scope':'AUTONOMOUS_ONLY','total_services':len(rows),'summary':summary,'no_live_api_tested':True,'no_mysql_tested':True,'services':rows}
(root/'SERVICE_READINESS_v264.json').write_text(json.dumps(report,ensure_ascii=False,indent=2)+'\n')
lines=['# AIVisiory — readiness of all 35 services (v264)','', 'This is an **offline implementation inventory**, not a production certification. No XAMPP, MySQL or live external APIs were used.','', '| Service | Autonomous capability | Production |','|---|---|---|']
for r in rows:lines.append(f"| `{r['service']}` | {r['offline_mode']} | NOT VERIFIED |")
lines+=['',f"**Totals:** {summary['LOCAL_PROCESSOR']} local processors; {summary['FIXTURE_PROCESSOR']} fixture processors; {summary['FIXTURE_REPLAY_ONLY']} fixture replay only.",'','All services require integration verification. Fixture evidence is not live provider data; local processors may still depend on unavailable PHP extensions.']
(root/'SERVICE_READINESS_v264.md').write_text('\n'.join(lines)+'\n')
print('PASS: 35 unique services; '+str(summary))
