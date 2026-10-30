#!/usr/bin/env python3
"""Offline source/content/asset integrity checks, NOT browser or live integrations."""
import pathlib,json,re,sys,collections
root=pathlib.Path(__file__).resolve().parents[1]
errors=[];stats={}
registry=json.loads((root/'config/services.json').read_text())
ids=[r['id'] for r in registry]
if len(ids)!=35 or len(ids)!=len(set(ids)):errors.append('Service registry IDs not exactly 35 unique')
pages=json.loads((root/'content/public/pages.json').read_text())
locales=('en','ru','ua'); counts=collections.Counter()
for key,translations in pages.items():
 for lang in locales:
  item=translations.get(lang)
  if not isinstance(item,dict):errors.append(f'{key}: missing {lang}');continue
  for field in ('title','description'):
   if not isinstance(item.get(field),str) or not item[field].strip():errors.append(f'{key}/{lang}: empty {field}')
  counts[lang]+=1
stats['public_pages']=len(pages);stats['localization_entries']=dict(counts)
for path in root.rglob('*'):
 if path.is_file() and path.suffix in ('.php','.js','.css','.json'):
  if path.stat().st_size==0:errors.append(f'Empty source {path.relative_to(root)}')
for essential in ['public/index.php','public/router.php','public/api/local_analyze.php','public/assets/css','public/assets/js','config/services.json','src/Services/OfflineServiceGateway.php']:
 if not (root/essential).exists():errors.append('Missing '+essential)
for path in (root/'public/assets/js').rglob('*.js'):
 data=path.read_text(encoding='utf-8')
 if '\x00' in data:errors.append('NUL JS '+str(path.relative_to(root)))
stats['js_files']=len(list((root/'public/assets/js').rglob('*.js')))
for path in (root/'public/assets/css').rglob('*.css'):
 data=path.read_text(encoding='utf-8')
 if '\x00' in data:errors.append('NUL CSS '+str(path.relative_to(root)))
stats['css_files']=len(list((root/'public/assets/css').rglob('*.css')))
report={'scope':'STATIC_ONLY_NOT_BROWSER_E2E','stats':stats,'errors':errors,'passed':not errors}
(root/'CONSOLIDATED_QUALITY_v247.json').write_text(json.dumps(report,indent=2,ensure_ascii=False)+'\n')
print('STATIC QUALITY',stats,'ERRORS',len(errors))
for e in errors[:30]:print('ERROR',e)
sys.exit(bool(errors))
