"""Read-only rendered account outage view, actual CSS, Chromium keyboard/mobile; no DB/API."""
import json,os,subprocess,sys
from pathlib import Path
from playwright.sync_api import sync_playwright
ROOT=Path(__file__).resolve().parents[1];sys.path.insert(0,str(ROOT/'scripts'))
from proof_output_guard import output_directory
OUT=output_directory(ROOT,os.getenv('AIVISIORY_ACCOUNT_VIEW_OUT','verification/login-storage-refusal-2026-11-16/browser'))
if any(OUT.iterdir()):raise RuntimeError('NEW_PROOF_REQUIRED')
checks=[]
def check(name,value):
 checks.append({'name':name,'pass':bool(value)})
 if not value:raise AssertionError(name)
css='\n'.join((ROOT/p).read_text() for p in ['public/assets/css/account.css','public/assets/css/approved-workspace-v813.css'])
with sync_playwright() as p:
 browser=p.chromium.launch(executable_path='/usr/bin/chromium',headless=True,args=['--no-sandbox','--disable-dev-shm-usage','--disable-background-networking'])
 try:
  for locale in ['en','ru','uk']:
   # Locale is an internal fixed allowlist; no user content or secret interpolation.
   php='require "src/Account/AccountPage.php";$l="'+locale+'";echo AIVisiory\\Account\\AccountPage::render("login",$l,"",AIVisiory\\Account\\AccountText::get($l)["unavailable"],true,"",false);'
   rendered=subprocess.run(['docker','exec','-w','/var/www/html','aivisiory-audit-20261103-scheduler-1','php','-r',php],capture_output=True,text=True,timeout=10,check=True).stdout
   for width in [390,1280]:
    page=browser.new_page(viewport={'width':width,'height':844});page.route('**/*',lambda route:route.abort())
    page.set_content(rendered,wait_until='domcontentloaded');page.add_style_tag(content=css)
    check(locale+str(width)+' visible error announcement',page.get_by_role('alert').is_visible() and bool(page.get_by_role('alert').inner_text().strip()))
    check(locale+str(width)+' no unusable form',page.locator('form,input,button').count()==0)
    check(locale+str(width)+' no horizontal overflow',page.evaluate('document.documentElement.scrollWidth<=innerWidth'))
    for tab in range(4):
     page.keyboard.press('Tab');check(locale+str(width)+' keyboard link'+str(tab),page.evaluate('document.activeElement.tagName==="A" && !!document.activeElement.getAttribute("href")'))
    page.close()
 finally:browser.close()
(OUT/'browser.json').write_text(json.dumps({'status':'PASS','checks':checks,'scope':'Rendered outage view with actual CSS,Chromium only;HTTP503 separately tested,not Safari/screen-reader or complete WCAG acceptance','provider_calls':0},indent=2)+'\n')
print(json.dumps({'status':'PASS','checks':len(checks)}))
