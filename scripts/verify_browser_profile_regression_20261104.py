"""Recheck shared profile synchronization without overwriting earlier browser evidence."""
from pathlib import Path
root=Path(__file__).resolve().parents[1]
test=root/'tests/browser_service_boundaries.py'
source=test.read_text();old='verification/service-boundaries-2026-11-04';new='verification/analytics-browser-2026-11-04/profile-regression'
assert source.count(old)==1
(root/new).mkdir(parents=True,exist_ok=True)
exec(compile(source.replace(old,new),str(test),'exec'),{'__name__':'__main__','__file__':str(test)})
