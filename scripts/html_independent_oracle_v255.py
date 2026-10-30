#!/usr/bin/env python3
"""Independent lxml fixture oracle, NOT a substitute for PHP DOM execution."""
import json, pathlib, re, sys
from lxml import html
root=pathlib.Path(__file__).resolve().parents[1]
source=(root/'src/Services/LocalPageAnalyzer.php').read_text()
checks=[]
def check(name, ok):
 checks.append({'name':name,'pass':bool(ok)})
 if not ok: print('FAIL',name)
markup='''<html><head><title>Fixture</title><script type="application/ld+json; charset=utf-8">{"@context":"https://schema.org","@type":"WebPage"}</script><script type="application/ld+json">{bad</script><script type="application/ld+json-extra">{}</script></head><body><h1>Visible heading</h1><p>Public content here</p><div hidden>hidden alpha</div><div style="display: none">hidden beta</div><div aria-hidden="true">hidden gamma</div><script>hidden delta</script><p>Final visible text</p></body></html>'''
doc=html.fromstring(markup)
blocks=[x for x in doc.xpath('//script[@type]') if re.match(r'^application/ld\+json(?:\s*;|\s*$)',x.get('type','').strip(),re.I)]
check('jsonld MIME matching with charset and exclusion of near-match',len(blocks)==2)
invalid=0
for x in blocks:
 try:
  value=json.loads((x.text or '').strip())
  if not isinstance(value,(dict,list)) or not value: invalid+=1
 except (ValueError,TypeError): invalid+=1
check('malformed JSON-LD counted',invalid==1)
for x in list(doc.xpath('//body//script|//body//style|//body//noscript|//body//template|//body//svg')):
 x.drop_tree()
for x in list(doc.xpath('//body//*[@hidden or translate(@aria-hidden,"TRUE","true")="true" or contains(translate(translate(@style,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz")," \t\r\n",""),"display:none") or contains(translate(translate(@style,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz")," \t\r\n",""),"visibility:hidden")]')):
 x.drop_tree()
text=' '.join(doc.xpath('//body')[0].itertext())
check('hidden content excluded from independent reference',all(s not in text for s in ('hidden alpha','hidden beta','hidden gamma','hidden delta')))
check('visible text retained',all(s in text for s in ('Visible heading','Public content here','Final visible text')))
check('PHP implementation includes DOM availability gate',"class_exists('DOMDocument')" in source and "class_exists('DOMXPath')" in source)
check('PHP implementation includes JSON-LD MIME matching',r'application/ld\+json' in source)
check('PHP implementation includes snapshot-before-remove',source.count('iterator_to_array($xp->query(')>=2)
report={'scope':'INDEPENDENT_PYTHON_HTML_REFERENCE_AND_PHP_SOURCE_GUARDS_NOT_PHP_DOM_RUNTIME','checks':checks,'pass':all(c['pass'] for c in checks)}
(root/'HTML_INDEPENDENT_ORACLE_v255.json').write_text(json.dumps(report,indent=2),encoding='utf-8')
print(f"{'PASS' if report['pass'] else 'FAIL'} {sum(c['pass'] for c in checks)}/{len(checks)} independent oracle assertions")
sys.exit(0 if report['pass'] else 1)
