<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';require_once __DIR__.'/../../src/BlogRepository.php';require_once __DIR__.'/../../src/Pagination/SqlPager.php';
use AIVisiory\Blog\BlogRepository as R;use AIVisiory\Pagination\SqlPager as P;
if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')exit(77);
$f=new LargeDatasetFixture();$db=$f->db;$tag='qa-blog-'.bin2hex(random_bytes(8));$n=0;
function packageCheck(bool $ok,string $name):void{global $n;if(!$ok)throw new RuntimeException($name);$n++;}
try{
 $insert=$db->prepare('INSERT INTO blog_posts(translation_group,locale,slug,title,meta_description,body_html,published_at,source_version,editorial_status) VALUES(?,?,?,?,?,?,?,?,?)');
 foreach(['en','ru','uk'] as $lang)foreach(range(1,16) as $i){$slug=$tag.'-'.$i;$insert->execute([$slug,$lang,$slug,$tag.' '.sprintf('%02d',$i),'literal%_query','<p>test only</p>',$i===16?'2099-01-01 00:00:00':sprintf('2020-01-%02d 00:00:00',min($i,14)),$tag,$i===15?'draft':'approved']);}
 $r=new R($db);
 foreach(['en','ru','uk'] as $lang)foreach(['newest','oldest','title_asc','title_desc'] as $sort){
  $ids=[];$titles=[];$cursor='';$page=1;do{$result=$r->page($lang,$page,6,['q'=>$tag,'sort'=>$sort,'cursor'=>$cursor]);foreach($result['items'] as $row){packageCheck(!in_array($row['id'],$ids,true),'no duplicate cursor rows');$ids[]=$row['id'];$titles[]=$row['title'];}if($page===1){try{$r->page($lang,2,6,['q'=>$tag.'changed','sort'=>$sort,'cursor'=>$result['next_cursor']]);throw new LogicException('wrong scope cursor accepted');}catch(InvalidArgumentException $e){packageCheck($e->getMessage()==='INVALID_BLOG_CURSOR','cursor bound to filters');}}
   $cursor=$result['next_cursor']??'';$page++;packageCheck($page<6,'bounded traversal');}while($result['has_more']);packageCheck(count($ids)===14,'all published only, final page');$wanted=array_map(static fn($i)=>$tag.' '.sprintf('%02d',$i),in_array($sort,['oldest','title_asc'],true)?range(1,14):range(14,1));packageCheck($titles===$wanted,'actual complete dataset sort order');
 }
 foreach(['!',rtrim(strtr(base64_encode('{"scope":"x","id":1,"value":"2020-01-01 00:00:00"}'),'+/','-_'),'=')] as $bad){try{$r->page('en',1,6,['q'=>$tag,'cursor'=>$bad]);throw new LogicException('bad cursor accepted');}catch(InvalidArgumentException){$n++;}}
 packageCheck($r->page('en',1,12,['q'=>'literal__query'])['items']===[],'blog wildcard metacharacters are literal');
 packageCheck(count($r->page('en',1,12,['q'=>'literal%_query'])['items'])===12,'literal blog search matches correct rows');
 $p=$f->projects[0];$db->prepare('UPDATE projects SET hostname=? WHERE id=?')->execute(['zeta-'.$tag.'.example',$p]);$db->prepare('UPDATE projects SET hostname=? WHERE id=?')->execute(['alpha-'.$tag.'.example',$f->projects[1]]);
 foreach(['newest','oldest','id_asc','id_desc','hostname_asc','hostname_desc'] as $sort){$result=P::fetch($db,'projects',$f->tenant,$f->user,1,1,$sort,$tag);packageCheck($result['total']===2&&$result['has_more']&&$result['q']===$tag&&$result['sort']===$sort,'server sorting/filter metadata');$next=P::fetch($db,'projects',$f->tenant,$f->user,2,1,$sort,$tag);packageCheck(!$next['has_more']&&$next['rows'][0]['id']!==$result['rows'][0]['id'],'filter stays on next page');if($sort==='hostname_asc')packageCheck(str_starts_with($result['rows'][0]['hostname'],'alpha-'),'hostname asc actual order');if($sort==='hostname_desc')packageCheck(str_starts_with($result['rows'][0]['hostname'],'zeta-'),'hostname desc actual order');}
 packageCheck(P::fetch($db,'projects',$f->tenant,$f->user,1,20,'newest',str_repeat('я',200))['total']===0,'Unicode200 search accepted');
 try{P::fetch($db,'projects',$f->tenant,$f->user,1,20,'newest',str_repeat('я',201));throw new LogicException('long Unicode search accepted');}catch(InvalidArgumentException){$n++;}
 packageCheck(P::fetch($db,'projects',$f->tenant,$f->user,1,20,'newest','%_')['total']===0,'literal wildcard escaping');
 $db->prepare('UPDATE project_memberships SET revoked_at=UTC_TIMESTAMP() WHERE user_id=?')->execute([$f->user]);packageCheck(P::fetch($db,'projects',$f->tenant,$f->user)['total']===0,'revoked membership stays excluded');
 try{P::fetch($db,'projects',$f->tenant,$f->user,1,20,'hostname;DROP');throw new LogicException('bad sort accepted');}catch(InvalidArgumentException){$n++;}
}finally{$db->prepare('DELETE FROM blog_posts WHERE source_version=?')->execute([$tag]);$f->cleanup();}
echo json_encode(['status'=>'PASS','checks'=>$n,'scope'=>'Disposable MySQL blog keyset/filter/sort and projects all columns/revocation; own fixtures removed']).PHP_EOL;
