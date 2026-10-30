#!/usr/bin/env python3
"""Deterministic prelaunch audit. Does not replace MySQL, browser, provider, or security testing."""
from pathlib import Path
import json,re,sys,html
root=Path(__file__).resolve().parents[1]
issues=[];metrics={}
def load(p):return json.loads((root/p).read_text())
routes=load('config/routes.json'); pages=load('content/public/pages.json'); articles=load('content/blog/seed_18_drafts.json'); services=load('config/services.json')
metrics['routes']=len(routes);metrics['blog_articles']=len(articles);metrics['service_groups']=len(services)
if len(articles)!=18:issues.append('Expected 18 localized blog articles')
for a in articles:
 lang=a['locale'];path=f"/{'ua' if lang=='uk' else lang}/"
 if re.search(r'href=["\']/uk/',a['body_html']):issues.append('Incorrect /uk/ link in '+a['slug'])
 for link in re.findall(r'href="(/[^"]+)"',a['body_html']):
  if not link.startswith(path):issues.append(f'Wrong locale link {lang}: {link}')
 image=root/'public'/a['image_path'].lstrip('/')
 if not image.is_file():issues.append('Missing blog image: '+str(a['image_path']))
 if a['status']!='published':issues.append('Editorial draft: '+lang+'/'+a['slug'])
 text=re.sub('<[^>]+>',' ',a['body_html']); words=len(text.split())
 if words<600:issues.append(f'Article below 600-word editorial review threshold: {lang}/{a["slug"]} ({words})')
metrics['missing_image_count']=len(set(x for x in issues if x.startswith('Missing blog image')))
metrics['editorial_drafts']=sum(a['status']!='published' for a in articles)
# Routes and content are audited for structural coverage, not full editorial merit.
ids=[r['id'] for r in routes]
if len(ids)!=len(set(ids)):issues.append('Duplicate route IDs')
report={'status':'NOT_LAUNCH_READY' if issues else 'STRUCTURAL_CHECKS_PASSED_NOT_LAUNCH_CERTIFIED','metrics':metrics,'blocking_issues':sorted(set(issues)),'caveats':['No real MySQL integration test','No real PayPal/Google/DataForSEO integration','No V8.13 browser screenshot comparison','No independent security audit','Legal and provider configurations pending']}
(root/'docs/READINESS_AUDIT_v46.json').write_text(json.dumps(report,ensure_ascii=False,indent=2)+'\n')
print(json.dumps({'status':report['status'],'metrics':metrics,'unique_issues':len(report['blocking_issues'])},ensure_ascii=False))
# Exit success for valid audit execution, not launch readiness.
