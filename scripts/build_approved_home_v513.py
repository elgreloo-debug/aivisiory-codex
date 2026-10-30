#!/usr/bin/env python3
"""Build homepage fragments from browser-localized, immutable V8.13 markup.
Tooling only: lxml and Selenium export are not application runtime dependencies.
"""
import json,pathlib,hashlib
from lxml import html,etree
root=pathlib.Path(__file__).resolve().parents[1]
source=root/'docs/design/AIVisiory_PUBLIC_SITE_DESIGN_PROTOTYPE_v8_13.html'
assert hashlib.sha256(source.read_bytes()).hexdigest()=='d97a0fb800e9ce5e420336880fe277a5dc29b962be21c706c9150b9aec230baf'
rendered=json.loads((root/'verification/v513/prototype-rendered.json').read_text())
original=html.fromstring(source.read_text());css='\n'.join(n.text or '' for n in original.xpath('//style'))
(root/'public/assets/css/approved-home-v813.css').write_text(css)
fragments={}
for lang,item in rendered.items():
 doc=html.fromstring('<html><body>'+item['body']+'</body></html>');body=doc.find('body')
 for n in list(body.xpath('.//script|.//style|.//*[@data-page-id and @data-page-id!="home"]|.//*[contains(concat(" ",normalize-space(@class)," ")," prototype-note ")]')):
  if n.getparent() is not None:n.getparent().remove(n)
 home=body.xpath('.//*[@data-page-id="home"]')[0];home.set('class','page active')
 # Real endpoints replace prototype-only click destinations; existing pages remain available.
 special={'home':f'/{lang}/','login':'/login?lang='+('uk' if lang=='ua' else lang),'register':'/register?lang='+('uk' if lang=='ua' else lang),'dashboard':'/dashboard','report':'/analysis-workspace','keyword':f'/{lang}/features/keyword-research','competitor':f'/{lang}/features/competitor-analysis','cookies':f'/{lang}/privacy'}
 for n in body.iter():
  for key in list(n.attrib):
   if key.lower().startswith('on'):del n.attrib[key]
  src=n.get('src','')
  if src.startswith('https://cdn.simpleicons.org/'):
   icon=src.split('/')[3];icon='google' if icon=='googlesearch' else icon
   n.set('src','{{BASE}}/assets/vendor/simple-icons/'+icon+'.svg')
  if n.get('id')=='hamb':n.set('aria-label',{'en':'Open menu','ru':'Открыть меню','ua':'Відкрити меню'}[lang])
  if n.get('id')=='lang':n.set('aria-label',{'en':'Language','ru':'Язык','ua':'Мова'}[lang])
  page=n.get('data-page')
  if page and n.tag=='a':n.set('href','{{BASE}}'+special.get(page,f'/{lang}/'+page))
  href=n.get('href','')
  if href.startswith('#') and href not in ['#','#!']:
   target=href[1:]
   if not body.xpath('.//*[@id=$id]',id=target):n.set('href','{{BASE}}'+special.get(target,f'/{lang}/features'))
  if n.get('id')=='lang':
   for option in n:
    option.attrib.pop('selected',None)
    if option.get('value')==lang:option.set('selected','selected')
 fragments[lang]=''.join(etree.tostring(n,encoding='unicode',method='html') for n in body)
(root/'content/public/approved_home_v813.json').write_text(json.dumps({'source_sha256':hashlib.sha256(source.read_bytes()).hexdigest(),'fragments':fragments},ensure_ascii=False,indent=2))
