"""Project authored P1 mode definitions and actual executed coverage into reviewable artifacts."""
from pathlib import Path
import argparse,csv,hashlib,json
ROOT=Path(__file__).resolve().parents[1]
def main():
 p=argparse.ArgumentParser(description=__doc__);p.add_argument('--out',required=True);args=p.parse_args();out=(ROOT/args.out).resolve()
 if not out.is_relative_to(ROOT/'verification') or out.exists():raise SystemExit('NEW_PROOF_DIRECTORY_REQUIRED')
 manifest=json.loads((ROOT/'config/service_input_modes_20261106.json').read_text());proof=json.loads((ROOT/'verification/p1-services-2026-11-06/accepted-protocol/protocol.json').read_text());registry=json.loads((ROOT/'config/services.json').read_text());assert proof['status']=='PASS' and len(manifest['services'])==35
 ids={r['service_id'] for r in manifest['services']};assert ids=={r['id'] for r in registry};identities=ids|{f['id'] for r in registry for f in r.get('features',[])};assert len(identities)==39
 cache={};rows=[];services=[];expected=set()
 for s in manifest['services']:
  modes=s['modes']+s['feature_modes'];services.append({'service_id':s['service_id'],'main_modes':'; '.join(m['id'] for m in s['modes']),'feature_modes':'; '.join(m['service_id']+'/'+m['id'] for m in s['feature_modes']),'empty_policy':s['empty_status'],'html_supported':s['html_supported'],'full_accepted':False})
  for m in modes:
   id=m.get('service_id',s['service_id']);key=id+'/'+m['id'];assert id in identities and key not in expected;expected.add(key);assert key in proof['modes'] and proof['modes'][key]['status']=='PASS'
   cache.setdefault(m['fixture'],json.loads((ROOT/m['fixture']).read_text()));f=cache[m['fixture']]['cases'][m['case']];assert f['expected_paths'] and f['independent_reason'] and 'counterexample_input' in f;assert 'counterexample_error' in f or f.get('counterexample_expected_paths')
   rows.append({'service_id':s['service_id'],'executor_id':id,'mode':m['id'],'required_business_fields':'; '.join(m['required_business_fields']),'authorized_context':'; '.join(m['authorized_context']),'api_resolved_fields':'; '.join(m['api_resolved_fields']),'fixture':m['fixture']+'#cases.'+m['case'],'positive_expected':json.dumps(f['expected_paths'],ensure_ascii=False),'counterexample_expected':f.get('counterexample_error') or json.dumps(f['counterexample_expected_paths'],ensure_ascii=False),'status':'PASS'})
 assert len(rows)==59 and expected==set(proof['modes']);out.mkdir(parents=True)
 for name,data in [('services-35.csv',services),('modes-59.csv',rows)]:
  with (out/name).open('w',newline='') as f:w=csv.DictWriter(f,fieldnames=list(data[0]));w.writeheader();w.writerows(data)
 text=['# P1: реестр поддержанных входных режимов','', '35 основных сервисов, 39 executor identities с aliases; 48 основных режимов и 11 feature-вариантов. Все 59 имеют независимый положительный пример, контрпример и PASS. Для всех 35 также проверены отсутствие данных и общий негативный протокол.','', 'Это перечень top-level input/transport/context dispatch, не исчерпывающий перебор всех числовых и quality-предикатов. Полные критерии сервисов не закрываются автоматически.','', '| Сервис | Основные режимы | Features | Нет данных |','|---|---|---|---|']
 for s in services:text.append('| '+s['service_id']+' | '+s['main_modes']+' | '+s['feature_modes']+' | '+s['empty_policy']+' |')
 text+=['','Источники и независимые expected paths для каждого режима — modes-59.csv. Изменять ожидания только после смыслового разбора; не генерировать их из вывода реализации. Ранее написанные fixtures переиспользованы без подгонки.','', 'Отдельные batch/retained-dataset API не являются дополнительными Executor modes. Их числовые алгоритмы и браузерный миллион не изменялись и не прогонялись заново.','']
 (out/'protocol.md').write_text('\n'.join(text));summary={'status':'PASS','canonical_services':35,'executor_identities':39,'primary_modes':48,'feature_variants':11,'executed_modes':59,'protocol_assertions':proof['assertions'],'full_accepted_services':0}
 (out/'coverage.json').write_text(json.dumps(summary,indent=2)+'\n');print(json.dumps(summary))
if __name__=='__main__':main()
