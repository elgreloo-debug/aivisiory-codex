"""Enumerate local launch criteria; bounded evidence never closes a full gate."""
from pathlib import Path
from collections import Counter
import argparse, csv, hashlib, json, re

ROOT = Path(__file__).resolve().parents[1]
SERVICE_GATES = {
 'complete_specification':'Полный контракт сервиса, источники, применимость и исключения согласованы с реализацией.',
 'all_branch_oracles':'Все применимые режимы и расчётные ветви имеют независимые ожидания и контрпримеры.',
 'invalid_empty_boundary':'Корректные, пустые, ошибочные и граничные входы проверены для всех режимов.',
 'row_size_time_limits':'Подтверждены ограничения строк/байтов/времени/памяти и отказ без повреждения данных.',
 'repeat_cancel_retry':'Проверены повтор, отмена, retry, конкурентные операции и восстановление.',
 'recommendation_chain':'Каждая рекомендация следует из evidence и сохраняет ограничения до повторного анализа.',
 'persistence_and_access':'Все режимы сохраняются; ACL/revocation/изоляция проектов/history проверены.',
 'browser_all_locales':'UI всех режимов принят EN/RU/UA: состояния, mobile и целевые браузеры.',
 'visual_pdf_and_reading_order':'PDF всех режимов и локалей визуально проверены, подтверждён порядок чтения.',
 'accessibility_and_pdfua':'Пройдены клавиатура/focus/контраст/screen-reader и применимые PDF/UA проверки.'}
FACTOR_GATES = {
 'specification':'Доказан смысл фактора, единицы, границы применимости и недопустимые выводы.',
 'source_contract':'Определены допустимый источник, provenance/полнота/актуальность и необходимая верификация.',
 'algorithm_and_counterexamples':'Реализован расчёт; независимые fixtures/контрпримеры покрывают все применимые ветви.',
 'recommendation_ui_pdf_reanalysis':'Evidence → рекомендация → сохранение/UI/PDF EN/RU/UA → повторный анализ проверены сквозным тестом.'}

def local_path(root, name):
    p=(root/name).resolve()
    if not p.is_relative_to(root.resolve()): raise ValueError('PATH_OUTSIDE_PROJECT')
    return p

def evidence_state(root, name, success_report=None):
    try:
        proof=json.loads(local_path(root,name).read_text())
        if not isinstance(proof,dict):return {'state':'REVIEW_REQUIRED','reason':'INVALID_PROOF'}
        hashes=proof.get('sha256')
        if not isinstance(hashes,dict) or not hashes:return {'state':'REVIEW_REQUIRED','reason':'HASHES_REQUIRED'}
        passed=proof.get('status')=='PASS'
        if proof.get('status') is None and success_report and success_report in hashes:
            report_path=local_path(root,success_report)
            if hashlib.sha256(report_path.read_bytes()).hexdigest()==hashes[success_report]:
                report=json.loads(report_path.read_text());checks=report.get('checks') if isinstance(report,dict) else None
                passed=isinstance(report,dict) and report.get('completed') is True and isinstance(checks,list) and bool(checks) and all(isinstance(c,dict) and c.get('status')=='PASS' for c in checks) and report.get('cleanup_errors')==[]
        if not passed:return {'state':'REVIEW_REQUIRED','reason':'PASS_WITH_HASH_BOUND_REPORT_REQUIRED'}
        changed=[];documents=[];observed={}
        for file,digest in hashes.items():
            p=local_path(root,file)
            observed[file]=hashlib.sha256(p.read_bytes()).hexdigest() if p.is_file() else None
            if observed[file]!=digest:
                (documents if file.startswith('docs/') else changed).append(file)
        return {'state':'REVIEW_REQUIRED' if changed else 'VERIFIED_SCOPED',
                'changed_or_missing':changed,'documentation_drift':documents,'observed_source_sha256':observed,
                'full_acceptance':False}
    except (OSError,ValueError,TypeError):
        return {'state':'REVIEW_REQUIRED','reason':'UNREADABLE_OR_INVALID_PROOF'}

def build(root, ledger, plan):
    services=ledger['services'];factors=ledger['factors'];rows=[]
    if len(services)!=35 or len(factors)!=349:raise ValueError('REGISTRY_CARDINALITY')
    if len({s['service_id'] for s in services})!=35 or len({f['factor_id'] for f in factors})!=349:raise ValueError('DUPLICATE_REGISTRY_ID')
    for service in services:
        if set(service['local_gates'])!=set(SERVICE_GATES):raise ValueError('UNKNOWN_SERVICE_GATE')
        for gate,criterion in SERVICE_GATES.items():
            rows.append({'id':'service:'+service['service_id']+':'+gate,'area':1,'status':'OPEN',
                'execution':'LOCAL_WITH_MANUAL_FINAL_CHECK' if gate in ['browser_all_locales','visual_pdf_and_reading_order','accessibility_and_pdfua'] else 'LOCAL',
                'criterion':criterion,'evidence':service.get('latest_receipts',''),
                'next_action':'Завершить полный gate; старые bounded проверки не дают полного PASS.'})
    for factor in factors:
        for gate,criterion in FACTOR_GATES.items():
            rows.append({'id':'factor:'+factor['factor_id']+':'+gate,'area':2,'status':'OPEN','execution':'LOCAL_DESIGN_AND_IMPLEMENTATION',
                'criterion':factor['factor_id']+' '+factor['name']+': '+criterion,
                'evidence':factor.get('evidence_paths',''),
                'next_action':factor['next_action'],'historical_bounded':factor['independent_bounded_calculation']=='BOUNDED_PASS'})
    # This baseline contains no independently accepted full gates. Fail instead of
    # silently ignoring future accepted gates or inventing closure from a PASS label.
    if any(s['local_accepted'] or s['full_accepted'] or any(v=='PASS' for v in s['local_gates'].values()) for s in services) or any(f['local_accepted'] or f['full_accepted'] or any(f.get(k)=='PASS' for k in FACTOR_GATES) for f in factors):
        raise ValueError('FULL_GATE_REQUIRES_NEW_BASELINE_REVIEW')
    for item in plan['remaining']:
        if item['status'] not in ['OPEN','NEEDS_DECISION','NEEDS_MANUAL','NEEDS_REAL_DATA','DEFERRED_EXTERNAL','COMPLETE_LOCAL']:raise ValueError('INVALID_PLAN_STATUS')
        item=dict(item)
        if item['status']=='COMPLETE_LOCAL':
            proof_path=item.get('receipt','');fresh=evidence_state(root,proof_path)
            try:
                proof=json.loads(local_path(root,proof_path).read_text());report_path=proof.get('verification_report','')
                report=json.loads(local_path(root,report_path).read_text())
                valid=fresh['state']=='VERIFIED_SCOPED' and item['id'] in proof.get('completed_local_criteria',[]) and report_path in proof.get('sha256',{}) and report.get('status')=='PASS' and type(report.get('assertions')) is int and report['assertions']>0 and item.get('execution')=='LOCAL'
            except (OSError,ValueError,TypeError,AttributeError):valid=False
            if not valid:item['status']='REVIEW_REQUIRED'
            item['proof_check']=fresh
        rows.append(item)
    if len({r['id'] for r in rows})!=len(rows):raise ValueError('DUPLICATE_CRITERION_ID')
    milestones=[]
    for item in plan['bounded_milestones']:
        milestones.append(item|evidence_state(root,item['receipt'],item.get('success_report')))
    return {'summary':{'service_full_local_criteria':350,'factor_full_local_criteria':1396,
             'cross_cutting_criteria':len(plan['remaining']),'total':len(rows),
             'status_counts':dict(Counter(r['status'] for r in rows)),
             'historical_bounded_factors':sum(f['independent_bounded_calculation']=='BOUNDED_PASS' for f in factors),
             'full_services':0,'full_factors':0,'production':'NO-GO','overall_percentage':None},
            'criteria':rows,'bounded_milestones':milestones,
            'note':'Full gates remain OPEN even with bounded evidence. External/owner/manual/data dependencies are explicit, not automatic local blockers.'}

def main():
    p=argparse.ArgumentParser();p.add_argument('--out',required=True);a=p.parse_args()
    if not re.fullmatch(r'verification/[A-Za-z0-9_-]+',a.out):raise ValueError('INVALID_OUTPUT')
    out=ROOT/a.out
    if out.exists():raise ValueError('NEW_OUTPUT_REQUIRED')
    for parent in out.parents:
        if parent==ROOT:break
        if parent.is_symlink() or (parent/'receipt.json').exists():raise ValueError('SEALED_OUTPUT')
    ledger_path=ROOT/'verification/acceptance-control-2026-11-10-r22/ledger.json'
    plan_path=ROOT/'config/local_completion_plan_20261110.json'
    result=build(ROOT,json.loads(ledger_path.read_text()),json.loads(plan_path.read_text()))
    result['inputs_sha256']={str(x.relative_to(ROOT)):hashlib.sha256(x.read_bytes()).hexdigest() for x in [ledger_path,plan_path,Path(__file__).resolve()]}
    out.mkdir(parents=True)
    (out/'matrix.json').write_text(json.dumps(result,ensure_ascii=False,indent=2)+'\n')
    with (out/'criteria.csv').open('w',newline='') as stream:
        w=csv.DictWriter(stream,fieldnames=['id','area','status','execution','criterion','evidence','next_action'],extrasaction='ignore');w.writeheader();w.writerows(result['criteria'])
    (out/'summary.json').write_text(json.dumps(result['summary'],ensure_ascii=False,indent=2)+'\n')
    print(json.dumps(result['summary'],ensure_ascii=False))
if __name__=='__main__':main()
