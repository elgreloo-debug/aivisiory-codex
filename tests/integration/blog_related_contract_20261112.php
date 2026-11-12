<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/Db.php';
require_once __DIR__.'/../../src/BlogRepository.php';
use AIVisiory\Blog\BlogRepository as R;
if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'||!str_contains((string)getenv('AIVISIORY_DSN'),'dbname=aivisiory_integration_test;'))exit(77);
$db=AIVisiory\Infrastructure\Db::connect();$tag='rel-'.bin2hex(random_bytes(8));$n=0;
function relatedDbCheck(bool $ok,string $name):void{global $n;if(!$ok)throw new RuntimeException($name);$n++;}
$db->beginTransaction();
try{
 $q=$db->prepare('INSERT INTO blog_posts(translation_group,locale,slug,title,meta_description,body_html,published_at,source_version,editorial_status) VALUES(?,?,?,?,?,?,?,?,?)');
 $add=static function(string $locale,string $key,string $slug,string $title,string $status='approved',?string $date='2020-01-01 00:00:00')use($q,$db,$tag):int{
  $q->execute([$tag.'-'.$key,$locale,$slug,$title,'Fixture only','<p>Fixture</p>',$date,$tag,$status]);return (int)$db->lastInsertId();
 };
 $r=new R($db);
 foreach(['en','ru','uk'] as $locale){
  $ids=[];foreach(range(1,6) as $i)$ids[]=$add($locale,'valid-'.$i,$tag.'-'.$locale.'-'.$i,$tag.' specialtoken'.$i);
  $current=$add($locale,'current',$tag.'-'.$locale.'-current',$tag);
  foreach([['draft','2020-01-01 00:00:00'],['reviewed','2020-01-01 00:00:00'],['approved',null],['approved','2099-01-01 00:00:00']] as $i=>$v)$add($locale,'hidden-'.$i,$tag.'-'.$locale.'-hidden-'.$i,$tag.' specialtoken1',$v[0],$v[1]);
  // These used to occupy the entire 120-row candidate pool, hiding valid guides.
  foreach(range(1,125) as $i)$add($locale,'invalid-'.$i,'Uppercase-'.$tag.'-'.$i,$tag.' specialtoken1','approved','2021-01-01 00:00:00');
  $rows=$r->related($locale,$current,$tag.'-current',$tag.' specialtoken1');
  relatedDbCheck(count($rows)===6,'six routable published candidates '.$locale);
  relatedDbCheck(array_map('intval',array_column($rows,'id'))===[$ids[0],$ids[5],$ids[4],$ids[3],$ids[2],$ids[1]],'semantic score then stable descending ID '.$locale);
  foreach($rows as $row)relatedDbCheck($r->article($locale,$row['slug'])!==null,'every recommendation resolves '.$locale);
  relatedDbCheck(count($r->related($locale,$current,$tag.'-current',$tag,1))===1,'lower bound '.$locale);
  relatedDbCheck(count($r->related($locale,$current,$tag.'-current',$tag,999))===6,'upper bound '.$locale);
  $all=$r->related($locale,0,$tag.'-valid-1',$tag.' specialtoken1');
  relatedDbCheck(!in_array($ids[0],array_map('intval',array_column($all,'id')),true),'same translation group excluded '.$locale);
  relatedDbCheck(!in_array($current,array_map('intval',array_column($rows,'id')),true),'current article excluded '.$locale);
 }
}finally{if($db->inTransaction())$db->rollBack();}
$q=$db->prepare('SELECT COUNT(*) FROM blog_posts WHERE source_version=?');$q->execute([$tag]);relatedDbCheck((int)$q->fetchColumn()===0,'own fixtures rolled back');
echo json_encode(['status'=>'PASS','checks'=>$n,'scope'=>'Disposable MySQL EN/RU/UA recommendations; 125 invalid candidates per locale; no retained writes/API']).PHP_EOL;
