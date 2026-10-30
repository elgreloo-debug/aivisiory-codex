import json,pathlib,collections
p=pathlib.Path(__file__).resolve().parents[1]
r=json.loads((p/'config/routes.json').read_text());s=json.loads((p/'config/services.json').read_text());b=json.loads((p/'content/blog/seed_18_drafts.json').read_text())
assert len(s)==35 and len(r)>=46 and len(b)==18
assert len({x['id'] for x in s})==len(s)
assert len({(x['zone'],x['path']) for x in r})==len(r)
assert len({(x['translation_group'],x['locale']) for x in b})==18
assert collections.Counter(x['locale'] for x in b)=={'en':6,'ru':6,'uk':6}
assert all(x['title'] and x['body_html'] and x['meta_description'] for x in b)
print('PASS: 35 services, 46+ routes, 18 drafts (6 per language), no duplicate IDs')
print('WARNING: editorial content, illustrations, DB import and service contracts NOT complete')
