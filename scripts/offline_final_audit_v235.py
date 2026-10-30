#!/usr/bin/env python3
"""Static, reproducible offline release audit. Never claims integration readiness."""
import json, pathlib, re, subprocess, sys
r=pathlib.Path(__file__).resolve().parents[1]
services=json.loads((r/'config/services.json').read_text())
routes=json.loads((r/'config/routes.json').read_text())
checks={
 '35_unique_service_ids':len(services)==35 and len({x['id'] for x in services})==35,
 'service_contract_fields':all(all(k in x for k in ('id','inputs','output_contract','billing','sources')) for x in services),
 '14_local_service_ids_exist':all(x in {s['id'] for s in services} for x in ['page_seo','technical_seo','metadata','content','search_intent','geo_readiness','mobile','schema','images','internal_links','broken_links','indexability','robots_sitemap','fix_verification']),
 'four_fixture_executors_present':all(x in (r/'src/Services/OfflineEvidenceExecutors.php').read_text() for x in ('rank_tracking','competitor_analysis','pagespeed','backlinks')),
 'protected_local_endpoint':all(x in (r/'public/api/local_analyze.php').read_text() for x in ('requireIdentity','requireCsrf','projectAccess','NOT_BILLABLE','CONTENT_LENGTH')),
 'billing_zero_for_local':"'charged_cents'=>0" in (r/'public/api/local_analyze.php').read_text(),
 'api_no_live_provider_calls':not any(x in (r/'public/api/local_analyze.php').read_text() for x in ('curl_exec','file_get_contents($url','ProviderLiveProbe')),
 'baseline_not_modified_in_package':not any('v8_13' in str(p).lower() for p in r.rglob('*') if p.is_file()),
 'required_language_catalogues':all((r/'src/Locale'/x).exists() for x in ('en.php','ru.php','uk.php')),
}
# Do not silently treat missing optional baseline paths as proof of modification.
report={'version':'v235','scope':'offline static gates only','checks':checks,'passed':sum(checks.values()),'failed':[k for k,v in checks.items() if not v], 'excluded':['MySQL runtime and concurrency','authenticated browser E2E','live provider APIs','HTML DOM execution when PHP ext-dom unavailable']}
(r/'OFFLINE_AUDIT_v235.json').write_text(json.dumps(report,indent=2,ensure_ascii=False)+'\n')
print(json.dumps(report,indent=2,ensure_ascii=False))
sys.exit(1 if report['failed'] else 0)
