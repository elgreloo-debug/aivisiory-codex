<?php
declare(strict_types=1);
namespace AIVisiory\AI;
require_once __DIR__.'/ModelRegistryChange.php';
/** Server-side, MySQL/InnoDB only. No HTTP endpoint, model deployment or provider execution. */
final class ModelRegistryReviewStore {
 public function __construct(private \PDO $db) {}
 private function requirePermission(int $userId,string $permission):void {
  if($userId<1||!in_array($permission,['can_propose','can_review'],true))throw new \InvalidArgumentException('Invalid permission');
  // Lock the account first, as in AccountErasure. Old grants may outlive a closed account.
  $account=$this->db->prepare('SELECT id FROM users WHERE id=? AND deleted_at IS NULL FOR UPDATE');
  $account->execute([$userId]);
  if($account->fetchColumn()===false)throw new \RuntimeException('ADMIN_PERMISSION_DENIED');
  // Permission column is selected from a fixed allowlist, never user input.
  $stmt=$this->db->prepare("SELECT {$permission} AS allowed, is_active FROM ai_registry_admin_permissions WHERE user_id=? FOR UPDATE");
  $stmt->execute([$userId]);$row=$stmt->fetch(\PDO::FETCH_ASSOC);
  if(!$row||(int)$row['is_active']!==1||(int)$row['allowed']!==1)throw new \RuntimeException('ADMIN_PERMISSION_DENIED');
 }
 private function stateHash():string {
  $stmt=$this->db->query('SELECT base_sha256 FROM ai_registry_review_state WHERE id=1 FOR UPDATE');
  $hash=$stmt->fetchColumn();
  if(!is_string($hash)||!preg_match('/^[a-f0-9]{64}$/D',$hash))throw new \RuntimeException('REGISTRY_STATE_UNINITIALIZED');
  return $hash;
 }
 private function atomic(callable $fn):mixed {
  if($this->db->inTransaction())throw new \RuntimeException('Nested registry transaction not allowed');
  $this->db->beginTransaction();
  try{$value=$fn();$this->db->commit();return $value;}
  catch(\Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
 }
 /** Caller must be authenticated by the existing server session; userId must never come from POST. */
 public function propose(array $current,array $next,int $authenticatedUserId,string $reason):int {
  return $this->atomic(function()use($current,$next,$authenticatedUserId,$reason):int {
   $this->requirePermission($authenticatedUserId,'can_propose');
   $p=ModelRegistryChange::propose($current,$next,$authenticatedUserId,$reason);
   if(!hash_equals($this->stateHash(),$p['base_sha256']))throw new \RuntimeException('REGISTRY_CHANGED');
   $stmt=$this->db->prepare('INSERT INTO ai_registry_proposals (author_id,reason,base_sha256,proposed_sha256,proposal_json,status) VALUES (?,?,?,?,?,?)');
   $stmt->execute([$authenticatedUserId,$p['reason'],$p['base_sha256'],$p['proposed_sha256'],json_encode($p,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES),'PENDING_REVIEW']);
   $id=(int)$this->db->lastInsertId();
   $this->event($id,$authenticatedUserId,'PROPOSED',$p['proposed_sha256']);
   return $id;
  });
 }
 /** Two-person review. Approval is OFFLINE ONLY; it never applies a registry change. */
 public function review(int $proposalId,int $authenticatedReviewerId,string $decision):array {
  if($proposalId<1)throw new \InvalidArgumentException('Invalid proposal id');
  return $this->atomic(function()use($proposalId,$authenticatedReviewerId,$decision):array {
   $this->requirePermission($authenticatedReviewerId,'can_review');
   $stmt=$this->db->prepare('SELECT * FROM ai_registry_proposals WHERE id=? FOR UPDATE');
   $stmt->execute([$proposalId]);$row=$stmt->fetch(\PDO::FETCH_ASSOC);
   if(!$row||$row['status']!=='PENDING_REVIEW')throw new \RuntimeException('PROPOSAL_NOT_PENDING');
   $p=json_decode((string)$row['proposal_json'],true,32,JSON_THROW_ON_ERROR);
   if(!is_array($p)||!hash_equals((string)$row['proposed_sha256'],(string)($p['proposed_sha256']??''))||!hash_equals((string)$row['base_sha256'],(string)($p['base_sha256']??''))||(int)$row['author_id']!==($p['author_id']??null))throw new \RuntimeException('PROPOSAL_TAMPERED');
   $result=ModelRegistryChange::review($p,$authenticatedReviewerId,$decision,$this->stateHash());
   $stmt=$this->db->prepare("UPDATE ai_registry_proposals SET status=?, reviewer_id=?, reviewed_at=UTC_TIMESTAMP() WHERE id=? AND status='PENDING_REVIEW'");
   $stmt->execute([$result['status'],$authenticatedReviewerId,$proposalId]);
   if($stmt->rowCount()!==1)throw new \RuntimeException('REVIEW_CONFLICT');
   $this->event($proposalId,$authenticatedReviewerId,$result['status'],$p['proposed_sha256']);
   return $result;
  });
 }
 private function event(int $proposalId,int $actorId,string $type,string $hash):void {
  $stmt=$this->db->prepare('INSERT INTO ai_registry_review_events (proposal_id,actor_id,event_type,payload_sha256) VALUES (?,?,?,?)');
  $stmt->execute([$proposalId,$actorId,$type,$hash]);
 }
}
