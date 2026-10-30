<?php
declare(strict_types=1);
namespace AIVisiory\AI;
require_once __DIR__.'/ModelRegistry.php';
/** Pure, fail-closed admin change review. Persistence/auth must be server-owned. */
final class ModelRegistryChange {
 public static function propose(array $current,array $next,int $authorId,string $reason):array {
  if($authorId<1||trim($reason)===''||strlen($reason)>500)throw new \InvalidArgumentException('Invalid author or reason');
  $before=ModelRegistry::validate($current);$after=ModelRegistry::validate($next);
  $changed=[];
  foreach(array_unique(array_merge(array_keys($before),array_keys($after))) as $id){
   if(($before[$id]??null)!==($after[$id]??null))$changed[]=$id;
  }
  sort($changed,SORT_STRING);
  if($changed===[])throw new \InvalidArgumentException('No changes');
  // Proposal is not approval: never permit an enabled model in a proposed update.
  foreach($changed as $id)if(($after[$id]['enabled']??false)===true)throw new \InvalidArgumentException('Enabling models requires independently verified live workflow');
  $json=json_encode($next,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES);
  return ['status'=>'PENDING_REVIEW','author_id'=>$authorId,'reason'=>trim($reason),'changed_ids'=>$changed,'base_sha256'=>hash('sha256',json_encode($current,JSON_THROW_ON_ERROR)),'proposed_sha256'=>hash('sha256',$json),'document'=>$next,'can_apply'=>false,'provider_called'=>false,'wallet_mutated'=>false];
 }
 public static function review(array $proposal,int $reviewerId,string $decision,string $currentSha256):array {
  if($reviewerId<1||!in_array($decision,['APPROVE','REJECT'],true)||($proposal['status']??null)!=='PENDING_REVIEW'||!is_int($proposal['author_id']??null)||$reviewerId===$proposal['author_id'])throw new \InvalidArgumentException('Invalid review');
  if(!is_string($currentSha256)||!hash_equals((string)($proposal['base_sha256']??''),$currentSha256))throw new \RuntimeException('REGISTRY_CHANGED');
  if(!is_array($proposal['document']??null)||!hash_equals((string)($proposal['proposed_sha256']??''),hash('sha256',json_encode($proposal['document'],JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES))))throw new \RuntimeException('PROPOSAL_TAMPERED');
  ModelRegistry::validate($proposal['document']);
  return ['status'=>$decision==='APPROVE'?'APPROVED_OFFLINE_ONLY':'REJECTED','reviewer_id'=>$reviewerId,'can_apply'=>false,'provider_called'=>false,'wallet_mutated'=>false];
 }
}
