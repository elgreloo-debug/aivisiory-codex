from playwright.sync_api import sync_playwright
import os,re
e=os.environ
if not re.fullmatch(r'127\.0\.0\.1:[0-9]+',e['DASHBOARD_ADDRESS']):
 raise ValueError('Expected local dashboard fixture')
base='http://'+e['DASHBOARD_ADDRESS']
url=base+'/aivisiory/'
query='?lang=ru&project_id='+e['PROJECT']+'&url_id='+e['URLID']
with sync_playwright() as pw:
 b=pw.chromium.launch(executable_path=e['CHROME_BIN'])
 p=b.new_page(viewport={'width':1440,'height':960})
 p.context.add_cookies([dict(name='PHPSESSID',value=e['SID'],url=base)])
 p.route('**/*',lambda r:r.continue_() if r.request.url.startswith(base+'/') else r.abort())
 errors=[]
 p.on('pageerror',lambda exc:errors.append(str(exc)))
 def go(href):
  r=p.goto(href,timeout=45000)
  print(href.split('/aivisiory/')[-1],r.status,flush=True)
  assert r.status==200
  p.wait_for_selector('#client-services',state='attached',timeout=5000)
 for lang in ('en','uk','ru'):
  response=p.goto(url+'seo-preview'+query.replace('lang=ru','lang='+lang)+'&check_id='+e['SAVED_CHECK']+'#result')
  assert response.status==200
  p.wait_for_selector('#result .next-action',timeout=15000)
  assert p.locator('#result > ul.result-list > li:has(> strong):has(> p.fact)').count()==8
  assert p.locator('#result > ul.result-list').nth(0).locator('li').count()==8
  assert p.locator('#result > ol.result-list li').count()>=7
  copy=p.locator('#result').inner_text()
  assert 'Example title' in copy
  if lang!='ru':
   assert not any(s in copy for s in ('Используйте','отсутствует','Добавьте','Язык HTML'))
  first=p.locator('#result > ol.result-list li').first.locator('p').last.inner_text()
  assert first and first in p.locator('#result .next-action').inner_text()
 print('PASS full saved findings and next step in three locales')
 go(url+'analysis-workspace'+query)
 assert not (p.locator('[data-page-target]').evaluate_all("as=>as.filter(a=>!document.getElementById(a.dataset.pageTarget)).map(a=>a.dataset.pageTarget)"))
 p.locator('#client-services>summary').click()
 p.wait_for_selector('#client-services [data-tool]',state='attached')
 d=p.locator('#client-services')
 for kind,count in [('service',35),('feature',4),('research',49),('study',20)]:
  assert d.locator('[data-tool='+kind+']').count()==count,kind
 assert d.locator('a[data-key]').evaluate_all('''(links,expected)=>links.every(a=>{
   const params=new URL(a.href).searchParams;
   return params.get("focus_service")===a.dataset.key&&params.get("project_id")===expected[0]&&params.get("url_id")===expected[1];
 })''',[e['PROJECT'],e['URLID']])
 print('links',d.locator('[data-tool]').count(),'errors',errors)
 p.locator('.v-tool-search').fill('technical_seo')
 a=d.locator('[data-key=technical_seo]')
 print('technical',a.get_attribute('href'))
 a.click()
 p.wait_for_selector('#service-select',state='attached')
 print('selected',p.locator('#service-select').input_value(),p.locator('#selected-url-id').input_value())
 assert p.locator('#service-select').input_value()=='technical_seo'
 assert p.locator('#selected-url-id').input_value()==e['URLID']
 p.locator('#client-services>summary').click()
 p.locator('.client-rail [data-page-target=page-factor-index]').click()
 p.wait_for_selector('#factor-index-rows a',timeout=10000)
 assert p.locator('#factor-index-rows a').count()==25 and p.locator('#factor-matches').get_attribute('data-total')=='349'
 print('factors',p.locator('#factor-index-rows a').count())
 go(url+'dashboard?lang=ru&project_id='+e['PROJECT'])
 p.locator('#client-services>summary').click()
 print('dashboard menu',d.locator('[data-tool]').count())
 assert d.locator('[data-tool]').count()==108
 p.set_viewport_size({'width':390,'height':844})
 p.locator('button.v-toggle').click()
 p.locator('.v-tool-search').fill('GSC')
 assert d.locator('a[data-tool=service]:visible').count()>0
 assert p.locator('.client-rail').evaluate('x=>x.scrollWidth<=x.clientWidth')
 p.set_viewport_size({'width':1440,'height':960})
 go(url+'seo-action-workspace'+query+'&check_id='+e['SAVED_CHECK'])
 p.locator('#client-services>summary').click()
 p.wait_for_selector('#client-services [data-tool]',state='attached',timeout=10000)
 print('lazy',d.locator('[data-tool]').count(),errors)
 assert d.locator('[data-tool]').count()==108
 assert not errors,errors
 print('PASS client directory, scope, mobile search, lazy navigation')
 b.close()
