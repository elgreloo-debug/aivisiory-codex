"""Read-only Automate discovery. Never echo raw API responses, URLs or credentials."""
import base64
import json
import os
import re
from pathlib import Path
from urllib.request import Request, urlopen

OUT = Path(os.environ.get('AV_EVIDENCE','evidence'))
def record(name, data):
    OUT.mkdir(exist_ok=True)
    (OUT / (name+'.json')).write_text(json.dumps(data, indent=2, ensure_ascii=False)+'\n')

def api(path):
    user, key = (os.environ[k] for k in ('BROWSERSTACK_USERNAME','BROWSERSTACK_ACCESS_KEY'))
    token = base64.b64encode(f'{user}:{key}'.encode()).decode()
    with urlopen(Request('https://api.browserstack.com/automate/'+path,
                         headers={'Authorization':'Basic '+token}), timeout=25) as response:
        return json.load(response)

def physical(row):
    return (str(row.get('real_mobile')).lower() == 'true'
            and str(row.get('os')).lower() == 'ios'
            and str(row.get('browser')).lower() in ('iphone','safari','mobile safari')
            and re.fullmatch(r'(?:Apple )?iPhone [A-Za-z0-9 ()+.-]+',str(row.get('device')))
            and not re.search('simulator|emulator',row['device'],re.I)
            and bool(re.fullmatch(r'\d+(?:\.\d+){0,2}',str(row.get('os_version')))))

def devices(rows):
    return sorted({(r['device'],str(r['os_version'])) for r in rows if physical(r)},
                  key=lambda p:(tuple(map(int,p[1].split('.'))),p[0]), reverse=True)

def stop(reason):
    record('status',{'status':'BLOCKED','reason':reason,'session_created':False})
    raise SystemExit('BLOCKED '+reason)

def main():
    missing=[k for k in ('BROWSERSTACK_USERNAME','BROWSERSTACK_ACCESS_KEY') if not os.getenv(k,'').strip()]
    if missing:
        stop('Unavailable GitHub secrets: '+', '.join(missing))
    try:
        pairs=devices(api('browsers.json'))
        record('catalog',pairs)
        plan=api('plan.json')
    except Exception as exc:
        stop('Automate API '+str(getattr(exc,'code',type(exc).__name__)))
    matches=[(d,v) for d,v in pairs if os.getenv('DEVICE','auto') in ('auto',d)
             and os.getenv('IOS','auto') in ('auto',v)]
    if not matches:
        stop('No compatible physical iPhone in catalog')
    device,ios=matches[0]
    if ("iPhone 15","26") in matches: device,ios="iPhone 15","26"
    print('Physical iPhone combinations:',len(pairs),'selected',device,ios)
    if os.getenv('ONLY')=='true':
        return
    if not re.search(r'\b(free|trial)\b', str(plan.get('automate_plan','')),re.I):
        stop('Zero-cost Automate trial not confirmed')
    if int(plan.get('parallel_sessions_max_allowed',0))<=int(plan.get('parallel_sessions_running',0)):
        stop('No free parallel slot')
    with open(os.environ['GITHUB_OUTPUT'],'a') as out:
        modes={'RU':['RU'],'UA':['UA'],'ALL':['RU','UA']}[os.getenv('MODE','ALL')]
        print('languages='+json.dumps(modes),file=out)
        print('device='+device,'ios='+ios,'ready=yes',sep='\n',file=out)

if __name__=='__main__':
    main()
