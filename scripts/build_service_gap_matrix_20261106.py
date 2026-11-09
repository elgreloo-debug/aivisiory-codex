"""Read-only projection of explicit service evidence into an actionable 35-service gap matrix."""
from pathlib import Path
import argparse,collections,csv,hashlib,json
ROOT=Path(__file__).resolve().parents[1]
GATES={
 'complete_specification':('Контракт','Согласовать все ветви, смысл результата, допустимые источники, единицы, ограничения и неприменимость.'),
 'all_branch_oracles':('Независимые ожидания','Для каждой ветви задать независимый результат и контрпример; не копировать snapshot реализации.'),
 'invalid_empty_boundary':('Пустые/ошибочные входы','Проверить missing/null/empty/invalid/unknown поля и граничные значения во всех ветвях.'),
 'row_size_time_limits':('Лимиты','Проверить реальные row/byte/time/precision пороги, превышение и сохранность прежнего результата.'),
 'repeat_cancel_retry':('Повтор/отмена','Проверить применимые replay/retry/cancel/race сценарии; неприменимость документировать.'),
 'recommendation_chain':('Цепочка рекомендаций','Подтвердить evidence → рекомендация → UI/PDF → повторный анализ; неизвестные impact/cost не угадывать.'),
 'persistence_and_access':('Хранение/ACL','Сохранить независимый результат; проверить владельца/проект/tenant/revocation, replay и immutable history.'),
 'browser_all_locales':('UI/локали','Пройти supported success/loading/error/empty/offline состояния в EN/RU/UA и нужных браузерах.'),
 'visual_pdf_and_reading_order':('PDF','Проверить содержимое, переносы, таблицы, Unicode и порядок чтения во всех локалях.'),
 'accessibility_and_pdfua':('Доступность','Подтвердить labels/focus/keyboard/contrast/screen reader и PDF/UA отдельно от axe/машинной структуры.')}

def local(path):
 p=(ROOT/path).resolve()
 if not p.is_relative_to(ROOT) or any(x in p.relative_to(ROOT).parts for x in ['.local','.git','.aws','.codex','.agents']):raise ValueError('UNSAFE_INPUT_PATH')
 return p

def read(path):return json.loads(local(path).read_text())
def digest(p):
 h=hashlib.sha256()
 with p.open('rb') as f:
  for block in iter(lambda:f.read(131072),b''):h.update(block)
 return h.hexdigest()

def build():
 plan=read('config/service_gap_plan_20261106.json');ledger=read(plan['baseline']);catalog=read('config/services.json');draft=read('config/service_io_contracts_v511.json')
 ids={s['service_id'] for s in ledger['services']};assert len(ids)==35 and ids==set(plan['services'])=={s['id'] for s in catalog}
 titles={s['id']:s['title_ru'] for s in catalog};drafts={s['service_id']:s for s in draft};current_profiles=read('config/service_p0_contracts_20261106.json');p1_modes={r['service_id']:r for r in read('config/service_input_modes_20261106.json')['services']};receipt_refs={}
 for service in ledger['services']:
  for ref in service['evidence']:
   path=ref.split('#')[0]
   if path.endswith('/receipt.json'):receipt_refs.setdefault(path,set()).add(service['service_id'])
 # Include newer bounded stages absent from inherited service receipt lists. Never imply full coverage.
 for path,services in {
  'verification/declarations-final-2026-11-06/receipt.json':['page_seo'],
  'verification/url-inventory-2026-11-06/receipt.json':['technical_seo'],
  'verification/browser-upload-2026-11-06/receipt.json':['gsc','ga4'],
  'verification/eight-tasks-2026-11-06/receipt.json':['gsc','ga4'],
  'verification/p0-services-2026-11-06/receipt.json':['fix_verification','technical_seo','keyword_recommendations'],
  'verification/metadata-local-2026-11-06/receipt.json':['metadata'],
  'verification/html-local-states-2026-11-06/receipt.json':['metadata','content'],
  'verification/html-hardening-2026-11-06/receipt.json':['metadata','content'],
  'verification/p1-services-2026-11-06/receipt.json':sorted(ids)}.items():receipt_refs.setdefault(path,set()).update(services)
 reviews={id:read(item['local_review_ref']) for id,item in plan['services'].items() if item.get('local_review_ref')}
 for id,review in reviews.items():
  if review.get('service_id')!=id or set(review.get('gates',{}))!=set(GATES) or review.get('full_service_accepted') is not False or review.get('full_local_gate_promotions')!=0:raise ValueError('LOCAL_REVIEW_CANNOT_PROMOTE_FULL_ACCEPTANCE')
  for gate in review['gates'].values():
   if gate.get('full_gate_closed') is not False or gate.get('local_scope_status') not in ['VERIFIED_LOCAL_SCOPE','PARTIAL','OPEN']:raise ValueError('INVALID_LOCAL_SCOPE_REVIEW')
 cache={};receipts={}
 for ref,services in sorted(receipt_refs.items()):
  proof=read(ref);pins=next((proof[k] for k in ['sha256','source_sha256','evidence_hashes'] if isinstance(proof.get(k),dict)),{});changed=[];missing=[];invalid=[]
  for path,expected in pins.items():
   if not isinstance(path,str) or not isinstance(expected,str) or len(expected)!=64:invalid.append(str(path));continue
   p=local(path)
   if not p.is_file():missing.append(path);continue
   if path not in cache:cache[path]=digest(p)
   if cache[path]!=expected:changed.append(path)
  runtime=[p for p in changed if p.startswith(('src/','public/','sql/','resources/','infra/')) or (p.startswith('config/') and p!='config/documentation_index.json')]
  tests=[p for p in changed if p.startswith(('tests/','scripts/'))]
  state='MISSING_OR_INVALID_PINS' if missing or invalid else 'RUNTIME_REVIEW_REQUIRED' if runtime else 'TEST_TOOL_REVIEW_REQUIRED' if tests else 'OTHER_SNAPSHOT_DRIFT' if changed else 'EXACT_SNAPSHOT_MATCH' if pins else 'UNPINNED_SCOPE_REVIEW'
  receipts[ref]={'recorded_status':proof.get('status','UNKNOWN'),'freshness':state,'pinned_files':len(pins),'changed_runtime':runtime,'changed_tests_or_tools':tests,'changed_other':[p for p in changed if p not in runtime+tests],'missing':missing,'invalid_pin_entries':invalid,'service_candidates':sorted(services),'coverage_warning':'Bounded candidate evidence only; shared/representative proofs do not close full per-service gates.'}
 rows=[];gate_rows=[]
 for old in ledger['services']:
  id=old['service_id'];item=plan['services'][id];assert set(old['local_gates'])==set(GATES)
  refs=[path for path,service_ids in receipt_refs.items() if id in service_ids]
  gates=[]
  for gate,(label,done) in GATES.items():
   state=old['local_gates'][gate];closed=state=='PASS';assert not closed,'Unexpected full gate: review acceptance semantics before projecting'
   criterion={'service_id':id,'gate':gate,'label_ru':label,'baseline_status':state,'full_gate_closed':False,'work_without_api':True,'done_when':done,'bounded_candidate_receipts':refs,'evidence_scope_review_required':True,'execution_constraints':('Нужны соответствующие браузеры/доступ к Safari; это зависимость окружения, не API.' if gate=='browser_all_locales' else 'Нужны ручная screen-reader оценка и подходящий PDF-UA валидатор; axe недостаточно.' if gate=='accessibility_and_pdfua' else 'Нужен ручной визуальный осмотр и проверка чтения.' if gate=='visual_pdf_and_reading_order' else 'Локальная реализация/fixtures; содержательное ревью критериев обязательно.')}
   if id in reviews:criterion['local_scope_review']=reviews[id]['gates'][gate]
   gates.append(criterion);gate_rows.append(criterion)
  rows.append({'service_id':id,'title_ru':titles[id],**item,'local_accepted':old['local_accepted'],'full_accepted':old['full_accepted'],'baseline_bounded_claims':old['bounded_claims_from_previous_ledger'],'gate_ids_open':[g['gate'] for g in gates],'gates':gates,'evidence_refs':old['evidence'],'receipt_candidates':refs,'receipt_freshness':{p:receipts[p]['freshness'] for p in refs},'packages':[p['id'] for p in plan['packages'] if id in p['services']],'current_contract_ref':'config/service_p0_contracts_20261106.json' if id in current_profiles['services'] else 'config/service_io_contracts_v511.json','current_profile_required_fields':[b['required'] for b in current_profiles['services'][id]['branches']] if id in current_profiles['services'] else None,'static_contract_status':'BOUNDED_RUNTIME_PROFILE_NOT_FULL_SERVICE_ACCEPTANCE' if id in current_profiles['services'] else 'DRAFT_NOT_RUNTIME_AUTHORITY','static_required_fields':[b.get('required',[]) for b in drafts[id]['workspace_data_schema'].get('oneOf',[drafts[id]['workspace_data_schema']])],'p1_primary_modes':[m['id'] for m in p1_modes[id]['modes']],'p1_feature_variants':[m['service_id']+'/'+m['id'] for m in p1_modes[id]['feature_modes']],'input_mode_contract_ref':'config/service_input_modes_20261106.json','branch_inventory_status':'P1_TOP_LEVEL_MODES_TESTED_NOT_ALL_NUMERICAL_PREDICATES'})
 assert len(rows)==35 and len(gate_rows)==350 and not any(r['full_accepted'] or r['local_accepted'] for r in rows)
 for package in plan['packages']:assert set(package['services'])<=ids and set(package['gates'])<=set(GATES)
 summary={'services':35,'local_gates':350,'full_local_gates_closed':0,'fully_accepted_services':ledger['summary']['fully_accepted_services'],'bounded_factors':ledger['summary']['bounded_factors'],'unproven_factors':ledger['summary']['unproven_factors'],'receipts_reviewed':len(receipts),'explicit_pinned_files_hashed_once':len(cache),'freshness_counts':dict(collections.Counter(r['freshness'] for r in receipts.values())),'application_tests_run':False,'completed_bounded_packages':[p['id'] for p in plan['packages'] if p.get('status')=='COMPLETE_BOUNDED_STAGE'],'next_open_package':next((p['id'] for p in plan['packages'] if p.get('status')!='COMPLETE_BOUNDED_STAGE'),None),'interpretation':'350 open acceptance criteria, not 350 confirmed defects. No gates promoted; freshness is a hash comparison, not a new test run.'}
 return {'summary':summary,'baseline':plan['baseline'],'services':rows,'criteria':gate_rows,'receipts':receipts,'packages':plan['packages'],'static_findings':plan['static_findings'],'source_inputs':['config/service_gap_plan_20261106.json',plan['baseline'],'config/services.json','config/service_io_contracts_v511.json','src/ServiceWorkbench/Executor.php','src/ServiceWorkbench/FormSchemas.php','src/ServiceWorkbench/Analyses.php','config/service_p0_contracts_20261106.json','src/ServiceWorkbench/ServiceBranchContracts.php','src/ServiceWorkbench/FixVerificationComparison.php','config/service_input_modes_20261106.json','src/ServiceWorkbench/ServiceInputProtocol.php']+[item['local_review_ref'] for item in plan['services'].values() if item.get('local_review_ref')]}

def markdown(data):
 lines=['# Единая матрица пробелов — 35 сервисов','', 'Снимок 6 ноября 2026. Это план приёмки, а не новая сертификация. Источник статусов — r20; все 350 полных локальных критериев открыты. Старые bounded PASS сохранены отдельно. Внешние проверки не являются причиной откладывать локальные задачи.','', 'В JSON сохранены все 350 критериев с условиями завершения, ссылки на доказательства и расхождения хешей. CSV удобен для фильтров. Свежесть receipt не означает полноту его охвата; общий/representative тест нельзя автоматически засчитать каждому сервису.','', '## По сервисам','', '| Сервис | Рассмотренные ветви | Следующий локальный шаг | Внешняя проверка | Пакеты |','|---|---|---|---|---|']
 for r in data['services']:
  cells=[r['service_id']+' — '+r['title_ru'],r['runtime_branches_reviewed'],r['next_local_action'],r['external_validation'],', '.join(r['packages'])];lines.append('| '+' | '.join(str(x).replace('|','/').replace('\n',' ') for x in cells)+' |')
 lines+=['','## Содержательное локальное ревью','', 'VERIFIED_LOCAL_SCOPE подтверждает только явно названный локальный режим; полный критерий и счётчики приёмки остаются отдельными.','', '| Сервис | Критерий | Локальный статус | Доказанный объём и остаток |','| --- | --- | --- | --- |']
 for row in data['services']:
  for gate in row['gates']:
   if 'local_scope_review' in gate:
    review=gate['local_scope_review'];lines.append('| '+' | '.join(str(x).replace('|','/').replace('\n',' ') for x in [row['service_id'],gate['label_ru'],review['local_scope_status'],review['review_ru']])+' |')
 lines+=['','## Общие пакеты — выполнять по порядку','']
 for p in data['packages']:lines+=['### '+p['id']+'. '+p['title'],'','Статус: '+p.get('status','OPEN')+'. Охват: '+str(len(p['services']))+' сервисов. Завершение: '+p['done'],'','Сервисы: '+', '.join(p['services'])+'.','']
 lines+=['## Следующая волна','', 'P0 и P1 закрыты в ограниченных областях. P1:35 canonical services,59 top-level modes с независимыми positive/counter oracles; полные service gates и все numeric/quality ветви этим не закрыты.','', 'Следующий пакет P2: общие и branch-specific лимиты, ACL/revocation/replay/cancel/races; неприменимость обосновать. Сначала целевые проверки; full regression/миллион/ZIP только по новым основаниям.','', '## Свежесть доказательств','']
 for state,count in data['summary']['freshness_counts'].items():lines.append('- '+state+': '+str(count)+' receipts.')
 lines+=['', 'Без API не означает без дополнительных условий: Safari требует подходящего окружения, visual/screen-reader/PDF-UA — инструментов и ручной оценки. Эти зависимости не объявлены доступными в текущем Linux автоматически.','', 'Несовпадение хеша не доказывает поломку: сначала определить затронутую ветвь. EXACT_SNAPSHOT_MATCH означает только совпадение записанного снимка. Старые receipts не переписывались. Новые browser upload/A14/A31/A35 доказательства привязаны к конкретным сервисам, не всем 35.','', '## Экономия лимита','', 'Один связанный пакет за этап; существующие ожидания использовать после проверки применимости. Сначала целевые тесты, расширение только по изменённым контрактам. Один commit/push после завершённого этапа, без повторной полной проверки, Docker build, ZIP и длинных логов ради сохранения.','', 'Пересборка: `python3 scripts/build_service_gap_matrix_20261106.py --out verification/<новый-каталог>`. Скрипт читает только перечисленные inputs/receipts и явно закреплённые файлы; существующие результаты не перезаписывает.','']
 return '\n'.join(lines)

def main():
 p=argparse.ArgumentParser(description=__doc__);p.add_argument('--out',required=True);args=p.parse_args();out=local(args.out)
 if not out.is_relative_to(ROOT/'verification') or out.exists():raise SystemExit('NEW_VERIFICATION_DIRECTORY_REQUIRED')
 data=build();out.mkdir(parents=True);(out/'matrix.json').write_text(json.dumps(data,ensure_ascii=False,indent=2)+'\n');(out/'matrix.md').write_text(markdown(data))
 for name,rows,fields in [('services-35.csv',data['services'],['service_id','title_ru','family','runtime_branches_reviewed','next_local_action','external_validation','packages','gate_ids_open','full_accepted']),('criteria-350.csv',data['criteria'],['service_id','gate','label_ru','baseline_status','full_gate_closed','work_without_api','done_when'])]:
  with (out/name).open('w',newline='') as f:
   w=csv.DictWriter(f,fieldnames=fields,extrasaction='ignore');w.writeheader();w.writerows({k:('; '.join(map(str,row.get(k,[]))) if isinstance(row.get(k),list) else row.get(k)) for k in fields} for row in rows)
 hashes={path:digest(local(path)) for path in data['source_inputs']};hashes.update({path:digest(local(path)) for path in data['receipts']});hashes[str(Path(__file__).relative_to(ROOT))]=digest(Path(__file__))
 (out/'provenance.json').write_text(json.dumps({'input_sha256':hashes,'summary':data['summary']},ensure_ascii=False,indent=2)+'\n');print(json.dumps(data['summary'],ensure_ascii=False))
if __name__=='__main__':main()
