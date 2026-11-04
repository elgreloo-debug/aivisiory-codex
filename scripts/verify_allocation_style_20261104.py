"""Focused visual/layout repeat after scoped allocation-table CSS changed."""
from pathlib import Path
root=Path(__file__).resolve().parents[1];test=root/'tests/browser_attribution_mentions.py';source=test.read_text()
changes={"verification/attribution-mentions-2026-11-04":"verification/attribution-mentions-2026-11-04/table-style", "for k in ['first_touch','last_touch','linear','ai_literal']":"for k in ['linear']", "for lang in ['en','ru','uk']:":"for lang in ['ru']:"}
for old,new in changes.items():
 assert source.count(old)==1,old
 source=source.replace(old,new)
exec(compile(source,str(test),'exec'),{'__name__':'__main__','__file__':str(test)})
