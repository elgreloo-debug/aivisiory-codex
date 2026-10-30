#!/usr/bin/env python3
import json,re,collections,html,pathlib,sys
root=pathlib.Path(__file__).resolve().parents[1]
posts=json.loads((root/'content/blog/seed_18_drafts.json').read_text(encoding='utf-8'))
reports=[]
for a in posts:
    body=a['body_html']
    plain=html.unescape(re.sub(r'<[^>]*>',' ',body))
    compact=re.sub(r'\s+','',plain)
    paragraphs=[html.unescape(re.sub(r'<[^>]*>',' ',s)).strip() for s in re.findall(r'<p(?:\s[^>]*)?>(.*?)</p>',body,re.S|re.I)]
    long=[re.sub(r'\s+',' ',x).strip().lower() for x in paragraphs if len(x)>100]
    count=collections.Counter(long)
    duplicate_excess=sum(v-1 for v in count.values() if v>1)
    links=re.findall(r'href=["\']([^"\']+)',body)
    cta=bool(re.search(r'class=["\'][^"\']*article-cta',body))
    headings=len(re.findall(r'<h[23]\b',body,re.I))
    images=len(re.findall(r'<img\b',body,re.I))
    issues=[]
    if len(compact)<10000:issues.append('UNDER_10000_VISIBLE_NONSPACE_CHARACTERS')
    if duplicate_excess:issues.append('DUPLICATED_LONG_PARAGRAPHS')
    if not cta:issues.append('MISSING_CTA')
    if headings<6:issues.append('INSUFFICIENT_HEADINGS')
    if not any('/features/' in x for x in links):issues.append('NO_SERVICE_LINKS')
    if not a.get('hero_image_path'):issues.append('MISSING_HERO_IMAGE')
    reports.append({'locale':a['locale'],'slug':a['slug'],'visible_nonspace_chars':len(compact),'headings':headings,'inline_images':images,'repeated_long_paragraphs':duplicate_excess,'issues':issues})
summary={'article_count':len(reports),'ready_for_publication':all(not x['issues'] for x in reports),'issues_by_type':dict(collections.Counter(i for x in reports for i in x['issues'])),'articles':reports}
out=root/'docs/BLOG_EDITORIAL_QA_v52.json';out.write_text(json.dumps(summary,ensure_ascii=False,indent=2),encoding='utf-8')
print('Articles:',len(reports),'Ready:',summary['ready_for_publication'],'Issues:',summary['issues_by_type'])
if len(reports)!=18:sys.exit(1)
