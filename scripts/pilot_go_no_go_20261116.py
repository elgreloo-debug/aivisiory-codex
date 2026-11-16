"""Read-only first-pilot release gate;local test counts cannot authorize launch."""
from pathlib import Path
import json
ROOT=Path(__file__).resolve().parents[1]
def evaluate(config):
    if not isinstance(config,dict):raise ValueError('INVALID_PILOT_CONFIG')
    if any(type(config.get(k)) is not bool for k in ['publication_authorized','customer_access_enabled']):raise ValueError('INVALID_PILOT_CONFIG')
    if not isinstance(config.get('accepted_services'),list) or not isinstance(config.get('candidates'),list):raise ValueError('INVALID_PILOT_CONFIG')
    if not config['candidates']:raise ValueError('NO_PILOT_CANDIDATE')
    gates=[]
    for c in config['candidates']:
        if not isinstance(c,dict) or not isinstance(c.get('blockers'),list) or not c.get('service'):raise ValueError('INVALID_PILOT_CANDIDATE')
        gates.append({'id':'accepted:'+c['service'],'pass':c['service'] in config['accepted_services'],'blocker':'Full candidate service acceptance required'})
        gates.append({'id':'blockers-cleared:'+c['service'],'pass':not c['blockers'],'remaining':c['blockers']})
    gates.extend([{'id':'release-decision','pass':config.get('status')=='GO'}, {'id':'publication-authorization','pass':config['publication_authorized']}, {'id':'customer-access-authorization','pass':config['customer_access_enabled']}])
    return {'decision':'GO' if all(g['pass'] for g in gates) else 'NO_GO','gates':gates,'scope':'Declared pilot configuration only;not deployment execution or external/manual evidence verification','action':'Read-only;never enable flags or traffic'}
if __name__=='__main__':
    result=evaluate(json.loads((ROOT/'config/first_pilot_scope_20261115.json').read_text()));print(json.dumps(result,ensure_ascii=False,indent=2))
