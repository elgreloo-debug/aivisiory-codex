#!/usr/bin/env python3
"""Offline conservative static checks; not a substitute for runtime integration."""
from pathlib import Path
import json, re, sys
root=Path(__file__).resolve().parents[1]
checks={}
php=list(root.rglob('*.php'))
checks['php_sources_present']=len(php)>600
checks['new_negative_tests_present']=(root/'tests/test_evidence_integrity_v436.php').is_file()
checks['canonical_design_preservation_policy']='V8.13 baseline must not be modified; visual equivalence not tested'
checks['locales_present']=all((root/'src/Locale'/f'{lang}.php').is_file() for lang in ['en','ru','uk'])
checks['service_registry_present']=(root/'src/ServiceWorkbench/Catalog.php').is_file()
checks['factor_catalog_present']=(root/'src/Seo/CanonicalFactorCatalog.php').is_file()
checks['live_api_credentials']='NOT_INSPECTED; no external API calls executed'
checks['static_pass']=all(v for v in checks.values() if isinstance(v,bool))
print(json.dumps(checks,ensure_ascii=False,indent=2))
sys.exit(0 if checks['static_pass'] else 1)
