"""Validate a writable, unsealed proof directory; read-only source artifacts may live elsewhere."""
from pathlib import Path
def output_directory(root,value):
 root=Path(root).resolve();base=(root/'verification').resolve();path=(root/value).resolve()
 if not base.is_relative_to(root) or not path.is_relative_to(base):raise ValueError('PROOF_OUTPUT_ESCAPES_VERIFICATION')
 for parent in [path,*path.parents]:
  if (parent/'receipt.json').exists() or (parent/'ledger.json').exists():raise ValueError('REFUSE_SEALED_PROOF_OUTPUT; use a new --report-dir')
  if parent==base:break
 path.mkdir(parents=True,exist_ok=True);return path
