"""Reuse unchanged35-profile scan; recheck only changed validation flows in three locales."""
from pathlib import Path
root=Path(__file__).resolve().parents[1];test=root/'tests/browser_accessibility_forms.py';source=test.read_text()
for old,new in [('verification/accessibility-forms-2026-11-04','verification/accessibility-forms-2026-11-04/validation-focus'),('for sid in services:',"for sid in ['gsc']:")]:
 assert source.count(old)==1,old
 source=source.replace(old,new)
exec(compile(source,str(test),'exec'),{'__name__':'__main__','__file__':str(test)})
