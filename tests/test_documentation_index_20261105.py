from pathlib import Path
import json
root=Path(__file__).resolve().parents[1];data=json.loads((root/'config/documentation_index.json').read_text());seen=set()
for row in data['documents']:
 p=(root/row['path']).resolve();assert p.is_relative_to(root) and p.is_file(),row;assert row['path'] not in seen;seen.add(row['path']);assert row['status'] in ['CURRENT','REQUIREMENTS','DRAFT','HISTORICAL']
assert any(x['path']=='docs/USER_WORK_PLAN_RU.md' and x['status']=='REQUIREMENTS' for x in data['documents'])
assert any(x['path'].endswith('v8_13.html') and x['status']=='REQUIREMENTS' for x in data['documents'])
print(json.dumps({'status':'PASS','documents':len(seen)}))
