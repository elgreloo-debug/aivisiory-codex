<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
use AIVisiory\ServiceWorkbench\LargeDataset as D;
if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')exit(77);
$f=new LargeDatasetFixture();$db=$f->db;$t=$f->tenant;$u=$f->user;$p=$f->projects[0];putenv('AIVISIORY_LARGE_DATASET_ENABLED=YES');$n=0;
function ng(bool $v,string $label):void{global $n;$n++;if(!$v)throw new RuntimeException($label);}
function ngDeny(callable $call,string $error):void{try{$call();throw new LogicException('invalid request accepted '.$error);}catch(InvalidArgumentException|RuntimeException|DomainException $e){ng($e->getMessage()===$error,'expected '.$error.' got '.$e->getMessage());}}
try{
 $meta=['start'=>'2026-10-01','end'=>'2026-10-31'];$hash=str_repeat('a',64);ngDeny(fn()=>D::create($db,$t,$u,$p,'gsc',$meta+['unknown'=>1],$hash,bin2hex(random_bytes(16))),'INVALID_IMPORT_METADATA');
 $s=D::create($db,$t,$u,$p,'gsc',$meta,$hash,bin2hex(random_bytes(16)));$id=$s['id'];$row=['date'=>'2026-10-20','query'=>'negative','url'=>'https://example.org/a','clicks'=>1,'impressions'=>2,'position'=>3];
 ngDeny(fn()=>D::create($db,$t,$u,$p,'gsc',$meta,$hash,bin2hex(random_bytes(16))),'LARGE_ACTIVE_QUOTA');ngDeny(fn()=>D::append($db,$t,$u,$p,$id,0,[$row+['unknown'=>1]]),'UNKNOWN_IMPORT_COLUMNS');ngDeny(fn()=>D::append($db,$t,$u,$p,$id,0,[$row+['access_token'=>'SYNTHETIC_SECRET']]),'SECRET_FIELD_NOT_ALLOWED');
 ngDeny(fn()=>D::append($db,$t,$u,$p,$id,0,[]),'INVALID_ROWS');ngDeny(fn()=>D::append($db,$t,$u,$p,$id,0,array_fill(0,501,$row)),'INVALID_ROWS');ngDeny(fn()=>D::append($db,$t,$u,$p,$id,D::MAX_CHUNKS,[$row]),'LARGE_CHUNK_LIMIT');ngDeny(fn()=>D::append($db,$t,$u,$p,$id,0,[['query'=>str_repeat('x',D::CHUNK_BYTES)]]),'LARGE_CHUNK_LIMIT');
 D::append($db,$t,$u,$p,$id,0,[$row]);$before=D::status($db,$t,$u,$p,$id);$new=$row;$new['query']='next';
 // Synthetic boundary counters test admission/rollback, not a second million-row load.
 $db->prepare('UPDATE large_datasets SET row_count=? WHERE id=?')->execute([D::MAX_ROWS,$id]);ngDeny(fn()=>D::append($db,$t,$u,$p,$id,1,[$new]),'LARGE_TOTAL_LIMIT');ng(D::status($db,$t,$u,$p,$id)['next_sequence']===1,'row limit rollback');$db->prepare('UPDATE large_datasets SET row_count=1,byte_count=? WHERE id=?')->execute([D::MAX_BYTES,$id]);ngDeny(fn()=>D::append($db,$t,$u,$p,$id,1,[$new]),'LARGE_TOTAL_LIMIT');ng(D::status($db,$t,$u,$p,$id)['next_sequence']===1,'byte limit rollback');$db->prepare('UPDATE large_datasets SET byte_count=? WHERE id=?')->execute([$before['bytes'],$id]);
 ngDeny(fn()=>D::append($db,$t,$u,$p,$id,2,[$new]),'LARGE_SEQUENCE_CONFLICT');$changed=$row;$changed['clicks']=2;ngDeny(fn()=>D::append($db,$t,$u,$p,$id,0,[$changed]),'LARGE_REPLAY_CONFLICT');ngDeny(fn()=>D::finish($db,$t,$u,$p,$id,1,2,$hash),'LARGE_COMPLETION_MISMATCH');D::finish($db,$t,$u,$p,$id,1,1,$hash);
 foreach([[-1,10],[D::MAX_ROWS+1,10],[0,0],[0,501]] as [$after,$limit])ngDeny(fn()=>D::rows($db,$t,$u,$p,$id,$after,$limit),'INVALID_DATASET_CURSOR');foreach([['unknown','',25],['query','',0],['query','',51]] as [$dim,$after,$limit])ngDeny(fn()=>D::groups($db,$t,$u,$p,$id,$dim,$after,$limit),'INVALID_DATASET_DIMENSION');ngDeny(fn()=>D::groups($db,$t,$u,$p,$id,'query',str_repeat('x',2049)),'INVALID_TEXT');
 ngDeny(fn()=>D::status($db,$t,$f->other,$p,$id),'LARGE_DATASET_NOT_FOUND');ngDeny(fn()=>D::status($db,$t,$u,$f->projects[1],$id),'LARGE_DATASET_NOT_FOUND');ng(D::listing($db,$t,$f->other,$p)['items']===[],'owner filtered listing');
 $db->prepare('UPDATE project_memberships SET revoked_at=UTC_TIMESTAMP() WHERE project_id=? AND user_id=?')->execute([$p,$u]);
 foreach([fn()=>D::status($db,$t,$u,$p,$id),fn()=>D::listing($db,$t,$u,$p),fn()=>D::summary($db,$t,$u,$p,$id),fn()=>D::rows($db,$t,$u,$p,$id),fn()=>D::groups($db,$t,$u,$p,$id,'query'),fn()=>D::factors($db,$t,$u,$p,$id),fn()=>D::erase($db,$t,$u,$p,$id),fn()=>D::append($db,$t,$u,$p,$id,1,[$new]),fn()=>D::finish($db,$t,$u,$p,$id,1,1,$hash),fn()=>D::create($db,$t,$u,$p,'gsc',$meta,$hash,bin2hex(random_bytes(16)))] as $call)ngDeny($call,'FORBIDDEN');
 $db->prepare('UPDATE project_memberships SET revoked_at=NULL WHERE project_id=? AND user_id=?')->execute([$p,$u]);$second=D::create($db,$t,$u,$p,'gsc',$meta,$hash,bin2hex(random_bytes(16)));ngDeny(fn()=>D::create($db,$t,$u,$p,'gsc',$meta,$hash,bin2hex(random_bytes(16))),'LARGE_USER_QUOTA');ng(count(D::listing($db,$t,$u,$p)['items'])===2,'bounded listing');
 ng(D::summary($db,$t,$u,$p,$id)['metrics']['clicks']===1,'rejected requests preserve original result');echo json_encode(['status'=>'PASS','assertions'=>$n,'scope'=>'Own small fixtures and explicit synthetic quota counters; no repeated million-row load.'])."\n";
}finally{$f->cleanup();}
