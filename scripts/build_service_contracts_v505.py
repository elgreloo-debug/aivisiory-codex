#!/usr/bin/env python3
"""Enrich the service draft with code-derived nested input shapes and honest output limits."""
import json
from pathlib import Path

ROOT=Path(__file__).resolve().parents[1]
rows=json.loads((ROOT/'config/service_io_contracts_v503.json').read_text(encoding='utf-8'))
S={'type':'string'}; I={'type':'integer','minimum':0}; N={'type':'number','minimum':0}; B={'type':'boolean'}
def arr(item,limit): return {'type':'array','items':item,'maxItems':limit}
def obj(props,required): return {'type':'object','properties':props,'required':required,'additionalProperties':True,'additionalPropertiesNote':'Current PHP row validators accept unknown keys; consumers may ignore them. This is not an allowlist or exact rejection contract.'}
stamp={'type':'string','pattern':'^\\d{4}-\\d{2}-\\d{2}T\\d{2}:\\d{2}:\\d{2}Z$','format':'date-time'}
gscrow=obj({'date':{'type':'string','format':'date'},'query':{'type':'string','maxLength':500},'url':{'type':'string','format':'uri','maxLength':2048},'clicks':I,'impressions':I,'position':{'type':['number','null'],'minimum':1,'maximum':1000},'device':{'type':'string','maxLength':20},'country':{'type':'string','maxLength':20}},['date','query','url','clicks','impressions'])
ga4row=obj({'date':{'type':'string','format':'date'},'url':{'type':'string','format':'uri','maxLength':2048},'channel':{'type':'string','maxLength':80},'sessions':I,'converted_sessions':I,'conversions':I,'revenue_cents':I,'currency':{'type':'string','pattern':'^[A-Z]{3}$'}},['date','url','channel','sessions','converted_sessions','conversions','revenue_cents','currency'])
gscmetric=obj({'query':{'type':'string','maxLength':500},'clicks':I,'impressions':I,'position':{'type':'number','minimum':1,'maximum':1000}},['query','clicks','impressions','position'])
history=obj({'date':{'type':'string','format':'date'},'value':N},['date','value'])
pagekeywords=obj({'url':{'type':'string','format':'uri','maxLength':2048},'keywords':arr({'type':'string','minLength':1,'maxLength':500},500)},['url','keywords'])
suggestion=obj({'problem':{'type':'string','maxLength':2000},'suggested_content':{'type':'string','maxLength':8000},'fact_ids':arr({'type':'string','maxLength':64},20)},['problem','suggested_content','fact_ids'])
fact=obj({'id':{'type':'string','maxLength':64},'observation':{'type':'string','maxLength':2000}},['id','observation'])
backlink=obj({'source_url':{'type':'string','format':'uri','maxLength':2048},'target_url':{'type':'string','format':'uri','maxLength':2048},'anchor':{'type':'string','maxLength':500},'nofollow':B},['source_url','target_url'])
rankrow=obj({'url':{'type':'string','format':'uri','maxLength':2048},'position':{'type':'integer','minimum':1,'maximum':1000}},['url','position'])
response=obj({'provider':{'type':'string','maxLength':80},'model':{'type':'string','maxLength':100},'observed_at':stamp,'prompt':{'type':'string','maxLength':2000},'answer':{'type':'string','maxLength':20000},'citations':arr({'type':'string','format':'uri','maxLength':2048},50)},['provider','model','observed_at','prompt','answer'])
rule=obj({'id':{'type':'string','maxLength':64},'metric':{'type':'string','maxLength':64},'operator':{'type':'string','enum':['lt','gt']},'threshold':N},['id','metric','operator','threshold'])
findings=obj({'code':{'type':'string','pattern':'^[A-Z][A-Z0-9_]{1,63}$'},'severity':{'type':'string','enum':['critical','high','medium','low']}},['code','severity'])
http_capture=obj({'status':{'type':'integer','minimum':100,'maximum':599},'observed_at':stamp,'headers':{'type':'object','properties':{'x-robots-tag':{'type':['string','array']},'location':{'type':['string','array']},'content-type':{'type':['string','array']},'cache-control':{'type':['string','array']}},'additionalProperties':False},'ttfb_ms':{'type':'number','minimum':0,'maximum':3600000},'response_ms':{'type':'number','minimum':0,'maximum':3600000}},['status','observed_at'])
crawl_capture={'type':'object','properties':{'robots':obj({'status':{'type':'integer','minimum':100,'maximum':599},'observed_at':stamp,'body':{'type':'string','maxLength':524288},'url':{'type':'string','format':'uri','maxLength':2048}},['status','observed_at']),'sitemap':obj({'status':{'type':'integer','minimum':100,'maximum':599},'observed_at':stamp,'body':{'type':'string','maxLength':1048576},'url':{'type':'string','format':'uri','maxLength':2048}},['status','observed_at']),'redirects':obj({'observed_at':stamp,'hops':arr(obj({'url':{'type':'string','format':'uri','maxLength':2048},'status':{'type':'integer','minimum':100,'maximum':599},'location':{'type':'string','maxLength':2048}},['url','status']),6)},['observed_at','hops'])},'additionalProperties':True,'size_limit_bytes':524288}
linkresponse=obj({'url':{'type':'string','format':'uri','maxLength':2048},'status':{'type':'integer','minimum':100,'maximum':599},'observed_at':stamp},['url','status','observed_at'])
special={
 'gsc':'gsc','gsc_queries':'gsc','cannibalization':'gsc','ctr_opportunities':'gscmetrics','ranking_opportunities':'gscmetrics',
 'ga4':'ga4','rank_tracking':'rank','backlinks':'backlink','competitor_analysis':'pages','content_gaps':'pages','keyword_research':'keyword_rows',
 'decline_detection':'history','growth_opportunities':'growth','action_plan':'findings','ai_page_analysis':'ai_suggestions','search_intent':'search_intent','ai_mentions':'mentions','pagespeed':'pagespeed','mobile':'mobile','monitoring':'monitoring','conversion_opportunities':'conversion_opportunities','broken_links':'link_responses','post_fix_impact':'post_fix_impact'
}
schemas={
 'gsc':{'rows':arr(gscrow,1000)},'ga4':{'rows':arr(ga4row,1000)},'gscmetrics':{'gsc_metrics':arr(gscmetric,1000)},
 'rank':{'rows':arr(rankrow,1000)},'backlink':{'rows':arr(backlink,1000)},'pages':{'pages':arr(pagekeywords,25)},
 'keyword_rows':{'rows':arr(obj({'keyword':{'type':'string','minLength':1,'maxLength':500},'volume':{'type':['integer','null'],'minimum':0},'difficulty':{'type':['number','null'],'minimum':0,'maximum':100},'intent':{'type':'string','enum':['unknown','informational','commercial','transactional','navigational','local']},'target_url':{'type':'string','format':'uri','maxLength':2048}},['keyword']),300)},
 'history':{'history':arr(history,365)},'growth':{'history':arr(history,365),'keywords':arr({'type':'string','minLength':1,'maxLength':500},500)},'findings':{'findings':arr(findings,500)},
 'ai_suggestions':{'facts':arr(fact,100),'suggestions':arr(suggestion,100)},
 'mentions':{'responses':arr(response,100)},
 'pagespeed':{'lcp_ms':arr({'type':'number','minimum':0,'maximum':3600000},1000),'inp_ms':arr({'type':'number','minimum':0,'maximum':3600000},1000),'cls':arr({'type':'number','minimum':0,'maximum':100},1000),'lighthouse_performance':{'type':'number','minimum':0,'maximum':1}},
 'mobile':{'viewport_width':{'type':'number','exclusiveMinimum':0,'maximum':10000},'content_width':{'type':'number','minimum':0,'maximum':100000}},
 'link_responses':{'link_responses':arr(linkresponse,200)},
 'conversion_opportunities':{'gsc':obj({'clicks':N,'impressions':N},['clicks','impressions']),'ga4':obj({'sessions':N,'conversions':N,'converted_sessions':{'type':['integer','null'],'minimum':0}},['sessions','conversions'])},
 'monitoring':{'readings':{'type':'object','additionalProperties':{'type':'number','minimum':0,'maximum':1000000000000}},'rules':arr(rule,100)},
 'post_fix_impact':{'baseline':obj({'gsc':obj({'clicks':I,'impressions':I},['clicks','impressions']),'ga4':obj({'sessions':I,'conversions':I},['sessions','conversions'])},['gsc','ga4']),'gsc':obj({'clicks':I,'impressions':I},['clicks','impressions']),'ga4':obj({'sessions':I,'conversions':I},['sessions','conversions'])}
}
detail_fields={
 'gsc':['period','rows','metrics','method'],'gsc_queries':['period','rows','metrics','method'],'ga4':['period','currency','rows','metrics','method'],
 'cannibalization':['period','overlaps','query_page_summaries','metrics','method'],'rank_tracking':['observed_at','keyword','location','observations','metrics','method'],
 'backlinks':['observed_at','target_url','links','metrics','method'],'competitor_analysis':['period','pages','gaps','gap_evidence','metrics','method'],'content_gaps':['period','pages','gaps','gap_evidence','metrics','method'],
 'keyword_research':['period','keywords','clusters','metrics','method'],'keyword_recommendations':['topic','checks','method','caveat'],'ai_mentions':['observations','metrics','method'],
 'pagespeed':['observed_at','kind','metrics','assessments','method'],'mobile':['observed_at','metrics','method'],
 'decline_detection':['service','source','status','observed_at','result','limits'],'growth_opportunities':['service','source','status','observed_at','result','limits'],
 'action_plan':['service','source','status','observed_at','result','limits'],'ctr_opportunities':['service','source','status','observed_at','result','limits'],'ranking_opportunities':['service','source','status','observed_at','result','limits'],
 'conversion_opportunities':['service','source','status','observed_at','result','limits'],'post_fix_impact':['service','source','status','observed_at','result','limits'],'search_intent':['diagnostics','query_alignment','suggestions','facts','metrics','method'],'ai_page_analysis':['observed_at','provider','model','facts','suggestions','metrics','method'],'fix_verification':['diagnostics','comparison','metric_comparison','limits'],
 'monitoring':['observed_at','alerts','not_measured_rules','metrics','method'],'history':['records','metrics','method'],'reports':['report','metrics','method'],'seo_copilot':['intent','report_id','answers','metrics','method']
}
html_services={'page_seo','technical_seo','metadata','content','geo_readiness','schema','images','internal_links','broken_links','indexability','robots_sitemap','fix_verification'}
for row in rows:
 sid=row['service_id'];base=row.get('workspace_data_schema',{})
 # Nested row shapes are sourced from bounded validators; preserve profile fields but replace their generic schemas.
 props=base.get('properties',{})
 kind=special.get(sid)
 if 'observed_at' in props: props['observed_at']=stamp
 for field,schema in schemas.get(kind,{}).items():
  if field in props: props[field]=schema
 if sid in html_services:
  props['html']={'type':'string','maxLength':1048576};props['url']={'type':'string','format':'uri','maxLength':2048};props['http_evidence']=http_capture;props['crawl_evidence']=crawl_capture
  req=['html']
 elif sid=='search_intent':
  row['workspace_data_schema']={'oneOf':[{'type':'object','properties':{'html':{'type':'string','maxLength':1048576},'url':{'type':'string','format':'uri','maxLength':2048},'query':{'type':'string','maxLength':500}},'required':['html','query'],'additionalProperties':True},{'type':'object','properties':{'observed_at':stamp,'provider':{'type':'string','maxLength':80},'model':{'type':'string','maxLength':100},**schemas['ai_suggestions']},'required':['observed_at','provider','model','suggestions'],'additionalProperties':True}],'schema_state':'TWO_CODE_PATHS_STATICALLY_DESCRIBED_NOT_RUNTIME_VERIFIED','additionalPropertiesNote':'Unknown outer keys are not uniformly rejected by current PHP validators.'}
  req=None
 elif sid=='mobile':
  row['workspace_data_schema']={'oneOf':[{'type':'object','properties':{'html':{'type':'string','maxLength':1048576},'url':{'type':'string','format':'uri','maxLength':2048}},'required':['html'],'additionalProperties':True},{'type':'object','properties':{'observed_at':stamp,**schemas['mobile']},'required':['observed_at','viewport_width','content_width'],'additionalProperties':True}],'schema_state':'TWO_CODE_PATHS_STATICALLY_DESCRIBED_NOT_RUNTIME_VERIFIED','additionalPropertiesNote':'Unknown outer keys are not uniformly rejected by current PHP validators.'}
  req=None
 elif sid=='monitoring':
  row['workspace_data_schema']={'oneOf':[{'type':'object','properties':{'observed_at':stamp,**schemas['monitoring']},'required':['observed_at','readings','rules'],'additionalProperties':True},{'type':'object','properties':{'rules':arr(rule,100),'schedule':obj({'rule_key':{'type':'string','maxLength':64},'source_service':{'type':'string','maxLength':64},'interval_seconds':{'type':'integer','minimum':60,'maximum':86400},'enabled':B},['rule_key','source_service','interval_seconds','enabled'])},'required':['rules','schedule'],'additionalProperties':True}],'schema_state':'TWO_CODE_PATHS_STATICALLY_DESCRIBED_NOT_RUNTIME_VERIFIED','additionalPropertiesNote':'Unknown outer keys are not uniformly rejected by current PHP validators.'}
  req=None
 else:req=base.get('required',[])
 if sid not in {'search_intent','mobile','monitoring'}:
  base['type']='object';base['properties']=props;base['required']=req;base['additionalProperties']=True;base['additionalPropertiesNote']='Current request validation does not reject all unknown keys; documented properties describe consumed fields, not a strict allowlist.'
  row['workspace_data_schema']=base
 else:
  for branch in row['workspace_data_schema'].get('oneOf',[]):
   if 'observed_at' in branch.get('properties',{}): branch['properties']['observed_at']=stamp
 row['contract_version']='service-io-v505-static'
 # The executor intentionally accepts an empty object as a NEEDS_DATA/NEEDS_CONNECTION
 # report; the populated profile schema describes the branch that can do work.
 row['empty_input_branch']={'type':'object','properties':{},'required':[],'additionalProperties':True,'result':'NEEDS_DATA or NEEDS_CONNECTION; no analysis performed','acceptance_status':'NOT_RUN'}
 if sid=='fix_verification':
  row['runtime_context_schema']={'type':'object','properties':{'report':{'type':'object','description':'Authorized project-owned baseline report is resolved server-side; no client report ID is accepted as a substitute.'}},'required':['report'],'schema_state':'STATIC_CONTEXT_DEPENDENCY_NOT_RUNTIME_VERIFIED'}
 elif sid=='seo_copilot':
  row['runtime_context_schema']={'type':'object','properties':{'report':{'type':'object','description':'Authorized project-owned report is resolved server-side.'}},'required':['report'],'schema_state':'STATIC_CONTEXT_DEPENDENCY_NOT_RUNTIME_VERIFIED'}
 else:
  row['runtime_context_schema']={'type':'object','properties':{},'required':[],'schema_state':'NO_EXTRA_CONTEXT_REQUIREMENT_IDENTIFIED_STATICALLY'}
 row['schema_state']='STATIC_INPUT_BRANCH_MAP_NOT_EXECUTED'
 row['runtime_input_schema_ref']='config/service_io_contracts_v505.json#/service_id='+sid+'/workspace_data_schema'
 row['runtime_output_schema_ref']='config/service_io_contracts_v505.json#/service_id='+sid+'/service_specific_detail_output_schema'
 row['service_result_envelope_schema']={
  'type':'object','required':['version','service','parent_service','project_id','url','scope','source','input_provenance','status','observed_at','analyzed_at','metric_provenance','metrics','checks','recommendations','detail','billing_status','limits'],
  'properties':{
   'version':{'type':'string'},'service':{'const':sid},'parent_service':{'type':'string'},'project_id':{'type':'integer','minimum':1},
   'url':{'type':['string','null'],'format':'uri'},'scope':{'type':'string','enum':['SELECTED_SUPPLIED_PAGE','SUPPLIED_DATASET']},
   'source':{'type':'string'},'input_provenance':obj({'origin':{'type':'string'},'independently_verified':{'const':False},'fixture_is_demo':B},['origin','independently_verified','fixture_is_demo']),
   'status':{'type':'string','pattern':'^[A-Z][A-Z0-9_]{1,63}$'},'observed_at':stamp,'analyzed_at':stamp,
   'metric_provenance':{'type':'object','additionalProperties':obj({'value':{'type':['number','integer','boolean','null']},'unit':S,'currency':{'type':['string','null']},'source':S,'period':{'type':'object'},'reliability':S,'analyzed_at':stamp},['value','unit','currency','source','period','reliability','analyzed_at'])},
   'metrics':{'type':'object','additionalProperties':{'type':['number','integer','boolean','null']}},
   'checks':arr({'type':'object','properties':{'code':S,'factors':arr(S,20),'status':S,'severity':S,'source':S,'observed_at':stamp,'evidence':{'type':'object'}},'additionalProperties':True},1000),
   'recommendations':arr({'type':'object','properties':{'recommendation_id':S,'problem':S,'recommended_fix':S,'priority':S,'evidence':{'type':'object'}},'additionalProperties':True},1000),
   'detail':row['service_specific_detail_output_schema'],'billing_status':{'const':'NOT_BILLABLE'},'limits':arr(S,100)
  },'additionalProperties':False,'schema_state':'COMMON_EXECUTOR_ENVELOPE_STATICALLY_MAPPED; DETAILS_AND_RUNTIME_ACCEPTANCE_INCOMPLETE'
 }
 row['service_route_error_schema']={'type':'object','properties':{'error':{'type':'string','enum':['INVALID_REQUEST','UNAUTHENTICATED','FORBIDDEN','NOT_FOUND','RATE_LIMIT','SERVICE_UNAVAILABLE','IDEMPOTENCY_CONFLICT','REQUEST_TOO_LARGE','UNSUPPORTED_MEDIA_TYPE','METHOD_NOT_ALLOWED']}},'required':['error'],'additionalProperties':False,'http_status_mapping':'400/405/409/413/415/422/429/401/403/404/503 in public/api/local_reports.php; exact branches must be accepted in target runtime','acceptance_status':'NOT_RUN'}
 row['input_contract_reconciliation']={**row.get('input_contract_reconciliation',{}),'state':'STATIC_FIELDS_MAPPED_FROM_CURRENT_VALIDATORS; NO_RUNTIME_ACCEPTANCE','nested_shape_source':'src/ServiceWorkbench/Analyses.php, src/ServiceWorkbench/Input.php, src/Services/LocalDataProcessors.php, src/ServiceWorkbench/Executor.php'}
 row['service_specific_detail_output_schema']={'type':'object','properties':{k:{'description':'Observed branch output key; nested shape remains to be reconciled per producer.','type':'object' if k in {'metrics','assessments','report','diagnostics','query_alignment','comparison','schedule'} else 'array' if k in {'rows','pages','links','observations','alerts','records','checks','suggestions','recommendations','limits','keywords','clusters','overlaps','facts','gaps','gap_evidence','actions','answers','not_measured_rules'} else ['string','number','integer','boolean','null']} for k in detail_fields.get(sid,['diagnostics','limits'])},'required':detail_fields.get(sid,['diagnostics','limits']),'schema_state':'STATIC_TOP_LEVEL_BRANCH_KEYS_NESTED_TYPES_UNVERIFIED_NOT_RUNTIME_ACCEPTED'}
 row['known_runtime_gaps']=(row.get('known_runtime_gaps') or [])+['v505 maps documented nested input envelopes to current validator fields; runtime type/edge-case behavior and full output nesting remain unverified.','CSV/JSON UI normalization is not server-side provenance or independent source verification.']
 if row['workspace_data_schema'].get('oneOf'):
  labels={
   'search_intent':[('Local exact-match HTML','Локальный точный поиск по HTML','Локальний точний пошук по HTML'),('Imported AI observations','Импортированные наблюдения ИИ','Імпортовані спостереження ШІ')],
   'mobile':[('Supplied HTML','Предоставленный HTML','Наданий HTML'),('Imported viewport measurements','Импортированные измерения viewport','Імпортовані вимірювання viewport')],
   'monitoring':[('Evaluate supplied readings','Оценить переданные измерения','Оцінити надані вимірювання'),('Configure a monitoring rule','Настроить правило мониторинга','Налаштувати правило моніторингу')],
  }.get(sid,[])
  for branch,label in zip(row['workspace_data_schema']['oneOf'],labels):
   branch['branch_label']={'en':label[0],'ru':label[1],'uk':label[2]}
 row['acceptance_status']='NOT_RUN'
out=ROOT/'config/service_io_contracts_v505.json'
out.write_text(json.dumps(rows,ensure_ascii=False,indent=2)+'\n',encoding='utf-8')
print(f'wrote {len(rows)} service contract rows to {out.relative_to(ROOT)}')
