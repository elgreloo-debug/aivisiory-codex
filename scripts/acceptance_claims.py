"""Explicit criterion claims complement bounded proofs; stale receipts never close a gate."""
FACTOR_GATES={'specification','source_contract','algorithm_and_counterexamples','recommendation_ui_pdf_reanalysis'}
def apply_claims(services,factors,proof,fresh):
 if not fresh:return
 hashes=proof.get('sha256',{})
 for claim in proof.get('criterion_claims',[]):
  kind=claim.get('kind');identifier=claim.get('id');gate=claim.get('gate');status=claim.get('status');evidence=claim.get('evidence',[])
  if status not in ['PARTIAL','PASS'] or not evidence or not all(p in hashes for p in evidence):raise ValueError('INVALID_CRITERION_EVIDENCE')
  if status=='PASS' and (claim.get('scope')!='FULL_LOCAL_GATE' or any(claim.get(k) not in hashes for k in ['specification','independent_review'])):raise ValueError('FULL_GATE_REQUIRES_SPECIFICATION_AND_REVIEW')
  if kind=='service':
   if identifier not in services or gate not in services[identifier]['local_gates']:raise ValueError('UNKNOWN_SERVICE_CRITERION')
   row=services[identifier];row['local_gates'][gate]=status
  elif kind=='factor':
   if identifier not in factors or gate not in FACTOR_GATES:raise ValueError('UNKNOWN_FACTOR_CRITERION')
   row=factors[identifier];row[gate]=status
  else:raise ValueError('UNKNOWN_CRITERION_KIND')
  if status=='PASS' and claim.get('external_requirement')=='NOT_REQUIRED':
   if kind=='service' and gate=='complete_specification':row['external_gate']='NOT_REQUIRED'
   elif kind=='factor' and gate=='source_contract':row['real_source_authenticity']='NOT_REQUIRED'
   else:raise ValueError('EXTERNAL_REQUIREMENT_MUST_BELONG_TO_SOURCE_CONTRACT')
  row.setdefault('criterion_evidence',{})[gate]={'status':status,'scope':claim.get('scope','BOUNDED_ONLY'),'evidence':evidence}
