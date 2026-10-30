#!/usr/bin/env python3
"""Generate explicit, unaccepted v511 traceability handoff artifacts from source inventory."""
from __future__ import annotations
import csv, json, re
from pathlib import Path
ROOT=Path(__file__).resolve().parents[1]
V=ROOT/'verification/v511'; V.mkdir(parents=True,exist_ok=True)

def read_csv(path):
    with path.open(encoding='utf-8-sig',newline='') as f:return list(csv.DictReader(f))
def write_csv(path, rows):
    fields=list(rows[0]) if rows else []
    with path.open('w',encoding='utf-8-sig',newline='') as f:
        w=csv.DictWriter(f,fieldnames=fields);w.writeheader();w.writerows(rows)

factors=json.loads((ROOT/'config/factors.json').read_text(encoding='utf-8'))
old=read_csv(ROOT/'verification/v510/FACTOR_IMPLEMENTATION_TRACE_349_v510_NOT_RUN.csv')
old_by={r.get('factor_id') or r.get('\ufefffactor_id'):r for r in old}
source_files=[]
for p in (ROOT/'src').rglob('*.php'):
    try:source_files.append((p.relative_to(ROOT).as_posix(),p.read_text(encoding='utf-8')))
    except UnicodeDecodeError:pass
factor_rows=[]
category_sources={
 'A':'src/Seo/HtmlSignals.php; src/Seo/HttpFactorEvidence.php; src/Seo/FactorEvidence.php',
 'B':'src/Seo/ContentEvidence.php; src/Seo/TrustedVisibleText.php; src/Seo/FactorEvidence.php',
 'C':'src/ServiceWorkbench/Analyses.php::pagespeed; src/ServiceWorkbench/MetricContract.php',
 'D':'src/Seo/TrustProvenanceEvidence.php; src/Seo/MarkupFactorEvidence.php',
 'E':'src/Seo/SiteInternalLinkGraph.php; src/Seo/ProjectGraphFactorIntegration.php; src/PageSet/PageSetReport.php',
 'F':'src/ServiceWorkbench/Analyses.php::backlinks; src/Services/OfflineServiceGateway.php',
 'G':'src/Seo/AnswerStructureEvidence.php; src/Seo/EntityEvidence.php; src/ServiceWorkbench/Analyses.php::ai_mentions',
 'H':'src/Services/LocalAdditionalProcessors.php::conversion_opportunities; src/ServiceWorkbench/Analytics.php',
 'I':'src/Seo/FactorEvidence.php; src/Seo/TrustProvenanceEvidence.php',
 'J':'src/ServiceWorkbench/Analyses.php::search_intent; src/Seo/FactorEvidence.php',
 'K':'src/ServiceWorkbench/Analyses.php::rank_tracking; src/ServiceWorkbench/Analytics.php',
 'L':'src/Seo/MarkupFactorEvidence.php; src/Services/LocalPageBundle.php',
 'M':'src/ServiceWorkbench/Analyses.php::competitor_analysis; src/ServiceWorkbench/Analyses.php::content_gaps',
 'N':'src/ServiceWorkbench/Analyses.php::rank_tracking; src/ServiceWorkbench/Analyses.php::ai_mentions',
 'O':'src/ServiceWorkbench/Analyses.php::gsc; src/ServiceWorkbench/Analyses.php::ga4; src/ServiceWorkbench/Analytics.php',
 'P':'src/ServiceWorkbench/Analyses.php::conversion_opportunities; src/Services/LocalAdditionalProcessors.php'
}
external_patterns=[('GSC','Google Search Console import'),('GA4','Google Analytics 4 import'),('backlink','backlink-provider/user import'),('SERP','user-imported SERP snapshot'),('competitor','user-supplied competitor set'),('revenue','GA4/commerce import'),('conversion','analytics/experiment observation'),('crawl','user-supplied crawl capture'),('mobile','rendered-browser/device observation'),('core web vital','field or lab performance data'),('page speed','field or lab performance data'),('rank','SERP/rank snapshot'),('local','business/location source'),('schema','supplied HTML plus schema validation scope')]
for factor in factors:
    fid=factor['ID']; cat=fid[0]; label=factor['Factor']; oldrow=old_by.get(fid,{})
    refs=[]; rec_refs=[]; evid_refs=[]
    for path,txt in source_files:
        # Exact quoted factor id only; substring/category matches do not count.
        if re.search(r"['\"]"+re.escape(fid)+r"['\"]",txt):
            line_refs=[f'{path}:{n}' for n,line in enumerate(txt.splitlines(),1) if re.search(r"['\"]"+re.escape(fid)+r"['\"]",line)]
            refs.extend(line_refs)
            if 'Recommendation' in path or 'recommend' in path.lower():rec_refs.extend(line_refs)
            if 'Evidence' in path or 'Diagnostic' in path:evid_refs.extend(line_refs)
    lower=label.lower(); source=''; measurement=''
    for pattern,src in external_patterns:
        if pattern.lower() in lower: source=src;measurement='EXTERNAL_OR_USER_CAPTURE_REQUIRED';break
    if not source:
        if cat in 'ABDL':source='user-supplied HTML; restrict to the fields explicitly parsed by the referenced rule';measurement='LOCAL_HTML_SUBSET_ONLY'
        elif cat in 'EIM':source='bounded user-provided page/query/keyword set; coverage only for supplied sample';measurement='USER_SUPPLIED_SET_REQUIRED'
        elif cat in 'CFKNO':source='provider-native or user-imported observations with period and units';measurement='IMPORT_OR_EXTERNAL_SOURCE_REQUIRED'
        else:source='factor-specific source must be established from specification';measurement='SOURCE_NOT_ESTABLISHED'
    factor_literal='; '.join(refs) if refs else 'No exact factor ID literal found in src/ PHP files'
    algorithm='Exact factor ID literal located; inspect referenced source before asserting rule semantics' if refs else 'No factor-specific algorithm statically located; do not infer implementation from category-level classes'
    factor_rows.append({
      'factor_id':fid,'category':factor['Category'],'factor_text':label,
      'source_requirement_candidate':source,'measurement_scope':measurement,
      'exact_id_source_references':factor_literal,
      'candidate_category_sources':category_sources.get(cat,'Not mapped'),
      'algorithm_review':algorithm,'evidence_contract':'NOT_RECONCILED; identify observed value, unit, period, URL/entity, source, timestamp and reliability per factor',
      'recommendation_path':'; '.join(rec_refs) if rec_refs else 'No exact factor-specific recommendation reference located; common recommendation contract is not factor proof',
      'persist_read_path':oldrow.get('persist_read_candidate','Project report persistence candidate; exact factor-level lifecycle not accepted'),
      'client_display_path':oldrow.get('client_display_candidate','Candidate only; client visibility for this factor is not accepted'),
      'acl_cost_recheck':'Project ownership and service pricing must be checked for each concrete producer; no factor-level proof established',
      'missing_data_behavior':'NOT_MEASURED when required source/field/sample absent; never convert absence to PASS or fixed status',
      'substantive_manual_review':'NOT_RECONCILED_PER_FACTOR','acceptance_status':'NOT_RUN','evidence_id':'NOT_CREATED','revision':'v511 static source scan'
    })
write_csv(V/'FACTOR_349_TRACEABILITY_v511_NOT_RUN.csv',factor_rows)

services=read_csv(ROOT/'verification/v510/SERVICE_35_OUTPUT_RECONCILIATION_v510_NOT_RUN.csv')
contracts=json.loads((ROOT/'config/service_io_contracts_v507.json').read_text(encoding='utf-8'))
contract_by={x['service_id']:x for x in contracts}
service_rows=[]
base_required=['version','service','parent_service','project_id','url','scope','source','input_provenance','status','observed_at','analyzed_at','metric_provenance','metrics','checks','recommendations','detail','billing_status','billing','limits']
for row in services:
    sid=row.get('service_id') or row.get('\ufeffservice_id')
    c=contract_by.get(sid,{})
    schema={
      'contract_version':'service-io-v511-static','schema_state':'CODE_DERIVED_STATIC_NOT_RUNTIME_ACCEPTED',
      'service_id':sid,'runtime_executor_version':'service-workbench-v282',
      'input':{'required_from_current_static_inventory':row.get('input_required','UNKNOWN'),'documented_fields':row.get('input_documented_fields',''),'nested_fields':row.get('nested_input_fields',''),'bounds':'Per-field bounds must be checked in Input/processor; no runtime acceptance','provenance':['USER_SUPPLIED_HTML','USER_SUPPLIED_DATA','USER_IMPORTED','PROJECT_STORED_REPORTS'],'fixture_label':'DEMO only; fixture values are not customer observations'},
      'output':{'required_envelope':base_required,'field_types':{'version':'string','service':'string','parent_service':'string','project_id':'integer','url':['string','null'],'scope':'enum:SELECTED_SUPPLIED_PAGE|SUPPLIED_DATASET','source':'string','input_provenance':'object','status':'enum:PARTIAL|NEEDS_DATA|NEEDS_CONNECTION|ERROR','observed_at':'RFC3339 timestamp','analyzed_at':'RFC3339 timestamp','metric_provenance':'object of value/unit/source/period/reliability','metrics':'object of bounded scalar metrics','checks':'array of evidence/check objects','recommendations':'array of recommendation-contract objects','detail':'service-specific object; nested properties require further review','billing_status':'NOT_BILLABLE for local Workbench report','billing':'quote gate; does not imply reservation or charge','limits':'array of strings'},'detail_keys_code_derived':[x.strip() for x in row.get('detail_output_keys_static','').split('|') if x.strip()],'detail_nested_state':'TOP_LEVEL_KEYS_STATIC_ONLY_NESTED_TYPES_NOT_ACCEPTED'},
      'failure_empty_timeout':{'empty':row.get('empty_input_behavior','NEEDS_DATA or NEEDS_CONNECTION; no analysis performed'),'failure':'HTTP wrapper maps invalid input/access/not-found/rate-limit/service errors; branch-specific code list is in reconciliation matrix','timeout':'SYNCHRONOUS_LOCAL_PATH; explicit per-service runtime timeout not established; no timeout acceptance claimed'},
      'example':{'state':'SCHEMA_SKELETON_ONLY_NOT_FACTUAL','demo_policy':'A later example must be labeled DEMO and use conspicuously synthetic fixture data; no actual result asserted'},
      'acceptance_status':'NOT_RUN'
    }
    c['v511_static_contract']=schema
    service_rows.append({'service_id':sid,'required_input_candidate':schema['input']['required_from_current_static_inventory'],'input_fields':schema['input']['documented_fields'],'input_bounds_and_units':'Static source constraints require per-branch review; not runtime accepted','processor_path':row.get('producer_path_static',row.get('executor_or_processor_path','')),'result_envelope_fields':' | '.join(base_required),'detail_top_level_keys':row.get('detail_output_keys_static',''),'nested_output_types':'TOP_LEVEL_KEYS_STATIC_ONLY_NESTED_TYPES_NOT_ACCEPTED','empty_shape':schema['failure_empty_timeout']['empty'],'error_shape':'INVALID_REQUEST / UNAUTHENTICATED / FORBIDDEN / NOT_FOUND / RATE_LIMIT / SERVICE_UNAVAILABLE; branch details NOT_RUN','timeout_shape':'NOT_ESTABLISHED; no async timeout claim','provenance_scope':row.get('source_provenance_scope',''),'example':'SCHEMA_SKELETON_ONLY_NOT_FACTUAL','acceptance_status':'NOT_RUN'})
(ROOT/'config/service_io_contracts_v511.json').write_text(json.dumps(contracts,ensure_ascii=False,indent=2)+'\n',encoding='utf-8')
write_csv(V/'SERVICE_35_OUTPUT_CONTRACTS_v511_NOT_RUN.csv',service_rows)

# Acceptance scenarios remain explicit and non-executed.
case_rows=[]
for f in factor_rows:
    case_rows.append({'case_id':'FACTOR-'+f['factor_id'],'subject_type':'FACTOR','subject_id':f['factor_id'],'precondition':'source/evidence fixture and project ACL defined','expected':'evidence, recommendation, persistence/read/recheck and NOT_MEASURED behavior match contract','evidence_id':'NOT_CREATED','status':'NOT_RUN'})
for s in service_rows:
    for suffix,expected in [('success','valid input yields documented output and provenance'),('empty','missing source yields explicit NEEDS_DATA/NEEDS_CONNECTION without fabricated zero'),('invalid','invalid fields/unit/date/duplicate rejected safely'),('access','unauthorized project cannot read/write/report/export'),('timeout','provider/worker timeout is bounded and has documented failure shape')]:
        case_rows.append({'case_id':f"SERVICE-{s['service_id']}-{suffix}",'subject_type':'SERVICE','subject_id':s['service_id'],'precondition':'target test environment and isolated fixtures required','expected':expected,'evidence_id':'NOT_CREATED','status':'NOT_RUN'})
write_csv(V/'ACCEPTANCE_CASES_v511_NOT_RUN.csv',case_rows)
print('static artifacts written:',len(factor_rows),'factor rows,',len(service_rows),'service contracts,',len(case_rows),'acceptance cases')
