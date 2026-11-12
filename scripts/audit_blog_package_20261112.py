"""Read-only content/requirement inventory. Does not publish, import or call APIs."""
from pathlib import Path
from html.parser import HTMLParser
from collections import Counter,defaultdict
import argparse,hashlib,json,re,sys
sys.path.insert(0,str(Path(__file__).resolve().parent))
from proof_output_guard import output_directory
if not __debug__:raise RuntimeError('ASSERTIONS_REQUIRED')
ROOT=Path(__file__).resolve().parents[1]
class Content(HTMLParser):
 def __init__(self,body):
  super().__init__(convert_charrefs=True);self.text=[];self.links=[];self.ids=[];self.paragraphs=[];self.p=None;self.feed(body)
 def handle_starttag(self,tag,attrs):
  a=dict(attrs)
  if a.get('id'):self.ids.append(a['id'])
  if tag=='a' and 'href' in a:self.links.append(a['href'])
  if tag=='p':self.p=[]
 def handle_endtag(self,tag):
  if tag=='p' and self.p is not None:self.paragraphs.append(' '.join(' '.join(self.p).split()));self.p=None
 def handle_data(self,data):
  self.text.append(data)
  if self.p is not None:self.p.append(data)

def main():
 p=argparse.ArgumentParser();p.add_argument('--out',required=True);args=p.parse_args();out=output_directory(ROOT,args.out)
 for name in ['content-inventory.json','link-candidates.json']:
  if (out/name).exists():raise ValueError('NEW_OUTPUT_REQUIRED')
 posts=json.loads((ROOT/'content/blog/seed_18_drafts.json').read_text());database=json.loads((out/'database-inventory.json').read_text());groups=defaultdict(list);rows=[];local=Counter();fragments=[];paragraphs=defaultdict(set)
 for a in posts:
  c=Content(a['body_html']);key=a['translation_group']+'/'+a['locale'];groups[a['translation_group']].append(a['locale'])
  for href in c.links:
   if href.startswith('#'):
    if href[1:] not in c.ids:fragments.append({'article':key,'href':href})
   elif href.startswith('/'):local[href]+=1
  for text in c.paragraphs:
   if len(text)>100:paragraphs[hashlib.sha256(text.casefold().encode()).hexdigest()].add(key)
  rows.append({'group':a['translation_group'],'locale':a['locale'],'slug':a['slug'],'title':a['title'],'visible_nonspace_chars':len(re.sub(r'\s','', ' '.join(c.text))),'body_sha256':hashlib.sha256(a['body_html'].encode()).hexdigest(),'duplicate_ids':[i for i,n in Counter(c.ids).items() if n>1],'within_article_duplicate_paragraphs':sum(n-1 for n in Counter(c.paragraphs).values() if n>1),'has_cta':'article-cta' in a['body_html'],'status':a.get('editorial_status',a.get('status'))})
 topics=[
 ('How to Check Your Website SEO: Complete Guide',['seo-page-audit']),
 ('Technical SEO Audit: Step-by-Step Guide',['technical-seo-errors']),
 ('Why Is My Website Not Ranking on Google?',['content-search-intent','technical-seo-errors']),
 ('SEO Audit Checklist: 50 Things to Check',['seo-page-audit']),
 ('Best SEO Audit Tools: Features and Pricing Compared',[]),
 ('How to Improve Google Rankings: Practical Guide',['keyword-optimization','search-console-ctr']),
 ('Content Gap Analysis: Find Missing Keywords',[]),
 ('Keyword Cannibalization: How to Find and Fix It',[]),
 ('Internal Linking Strategy: Complete SEO Guide',['technical-seo-errors']),
 ('AI SEO Tools: What They Can and Cannot Do',[]),
 ('Google Search Console vs Google Analytics 4',['search-console-ctr']),
 ('How to Measure SEO ROI and Organic Conversions',['measure-seo-impact'])]
 mapping=[{'topic_id':i,'topic':title,'candidate_groups':candidate,'coverage':'PARTIAL_RELATED_DRAFT' if candidate else 'ABSENT','missing_full_localizations':['en','ru','ua'],'note':'Related text is not proof of full topic coverage. Expand/review existing draft before creating a duplicate.' if candidate else 'No matching full topic in the versioned corpus or current DB snapshot.'} for i,(title,candidate) in enumerate(topics,1)]
 report={'scope':'Versioned draft corpus plus read-only current local MySQL snapshot; no production DB access claimed','draft_count':len(rows),'groups':{k:{'locales':v,'missing_locale_files':sorted(set(['en','ru','uk'])-set(v))} for k,v in groups.items()},'database_rows':len(database['rows']),'database_statuses':dict(Counter(r['editorial_status'] for r in database['rows'])),'database_note':'Current DB contains no articles; versioned drafts are not imported or published' if not database['rows'] else 'Current local DB snapshot only','topics':mapping,'articles':rows,'below_10000':[r['group']+'/'+r['locale'] for r in rows if r['visible_nonspace_chars']<10000],'duplicate_locale_slug_keys':[str(k) for k,n in Counter((a['locale'],a['slug']) for a in posts).items() if n>1],'duplicate_locale_titles':[str(k) for k,n in Counter((a['locale'],a['title']) for a in posts).items() if n>1],'cross_article_reused_long_paragraphs':[{'sha256':key,'articles':sorted(v)} for key,v in paragraphs.items() if len(v)>1],'broken_fragments':fragments,'publication_ready':False,'publication_note':'No automatic editorial approval; length and machine checks do not prove usefulness.'}
 (out/'content-inventory.json').write_text(json.dumps(report,ensure_ascii=False,indent=2)+'\n')
 (out/'link-candidates.json').write_text(json.dumps({'local_paths':sorted(local),'uses':dict(local),'broken_fragments':fragments,'scope':'All local href targets in all18 versioned drafts'},ensure_ascii=False,indent=2)+'\n')
 print(json.dumps({'drafts':len(rows),'groups':len(groups),'db_articles':len(database['rows']),'topics':len(mapping),'absent_topics':sum(t['coverage']=='ABSENT' for t in mapping),'below_length':len(report['below_10000']),'broken_fragments':len(fragments)}))
if __name__=='__main__':main()
