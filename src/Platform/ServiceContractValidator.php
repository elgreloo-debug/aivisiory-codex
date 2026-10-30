<?php
declare(strict_types=1);
namespace AIVisiory\Platform;
/** Strict, offline validation at the boundary between providers and service results. */
final class ServiceContractValidator {
 public static function validate(array $contract, array $result): array {
  $errors=[];
  $id=$contract['id']??null;
  $response=$contract['response']??[];
  if (!is_string($id)||$id==='') return ['CONTRACT_ID_MISSING'];
  if (($result['service_id']??null)!==$id) $errors[]='SERVICE_ID_MISMATCH';
  foreach(array_merge($response['common_required']??[],$response['required']??[]) as $field) {
   if(!is_string($field)||$field==='') {$errors[]='INVALID_REQUIRED_FIELD';continue;}
   if(!array_key_exists($field,$result)||$result[$field]===null) $errors[]='MISSING:'.$field;
  }
  $statuses=$response['statuses']??[];
  if(!in_array($result['status']??null,$statuses,true)) $errors[]='INVALID_STATUS';
  $types=$response['evidence_types']??[];
  if(!in_array($result['evidence_type']??null,$types,true)) $errors[]='INVALID_EVIDENCE_TYPE';
  foreach(['cost_usd','customer_charge_usd'] as $field) {
   if(array_key_exists($field,$result)&&(!is_numeric($result[$field])||!is_finite((float)$result[$field])||(float)$result[$field]<0)) $errors[]='INVALID_AMOUNT:'.$field;
  }
  foreach(['project_id','run_id'] as $field) if(isset($result[$field])&&(!is_scalar($result[$field])||(string)$result[$field]==='')) $errors[]='INVALID_IDENTIFIER:'.$field;
  return array_values(array_unique($errors));
 }
}
