<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
use AIVisiory\Crawl\UrlReference as Url;
use AIVisiory\ServiceWorkbench\Input;

final class TopicMap {
 private static function valid(bool $ok):void {
  if(!$ok)throw new \InvalidArgumentException('INVALID_HTML_INPUT');
 }
 /** Only the current page has HTML. All other edges and topic labels are declared. */
 public static function analyze(string $url,mixed $pages,array $visible,callable $add):void {
  self::valid(is_array($pages)&&array_is_list($pages)&&count($pages)>=2&&count($pages)<=200);
  $topics=$hubs=$links=[];
  foreach($pages as $p){
   self::valid(is_array($p)&&!array_diff(array_keys($p),['url','topic','hub','links']));
   $u=Input::url($p['url']??null);
   $t=Input::key(Input::text($p['topic']??null,80));
   self::valid($t!==''&&Url::origin($url)===Url::origin($u)&&!isset($links[$u])&&is_bool($p['hub']??null));
   $topics[$t][$u]=true;
   if($p['hub'])$hubs[$t][]=$u;
   if($u===$url){
    self::valid(!array_key_exists('links',$p));
    $links[$u]=$visible;
   }else{
    $edges=$p['links']??null;
    self::valid(is_array($edges)&&array_is_list($edges)&&count($edges)<=100);
    $links[$u]=[];
    foreach($edges as $v){
     $v=Input::url($v);
     self::valid(Url::origin($url)===Url::origin($v));
     $links[$u][$v]=true;
    }
   }
  }
  self::valid(isset($links[$url]));
  $unreachable=$missing=$ambiguous=$compared=$eligible=0;
  foreach($topics as $t=>$members){
   if(count($members)<2)continue;
   $eligible++;
   if(count($hubs[$t]??[])!==1){$ambiguous++;continue;}
   $hub=$hubs[$t][0];
   $compared++;
   $missing+=count(array_diff_key($members,$links[$hub],[$hub=>true]));
   $visited=[$hub=>true];$queue=[$hub];
   while($queue){
    $at=array_pop($queue);
    foreach($links[$at] as $to=>$_)if(isset($members[$to])&&!isset($visited[$to])){
     $visited[$to]=true;$queue[]=$to;
    }
   }
   $unreachable+=count($members)-count($visited);
  }
  $facts=['topic_count'=>$eligible,'hub_errors'=>$ambiguous,'topic_map_sha256'=>hash('sha256',json_encode($pages,JSON_THROW_ON_ERROR))];
  $add('E02',$unreachable?true:($compared&&!$ambiguous?false:null),$facts+['unreachable_pages'=>$compared?$unreachable:null]);
  $add('E05',$eligible?($ambiguous+$missing)>0:null,$facts+['missing_hub_links'=>$compared?$missing:null]);
 }
 /** Bounded dictionary for unambiguous single labels. Preserve conservative matching for other terms. */
 public static function review(array $words,array $title,array $stop,bool $approved,bool $restricted):bool {
  $neg=['no','not','never','without','unavailable','disabled','prohibited','forbidden','нет','не','без','нельзя','недоступна','запрещена','запрещено','немає','заборонена','заборонено'];
  if((bool)array_intersect($neg,$words)!==(bool)array_intersect($neg,$title))return true;
  if($approved)return false;
  if($restricted)return true;
  $aliases=['автомобиль'=>'машина','авто'=>'машина','автомобіль'=>'машина','automobile'=>'car','shipping'=>'delivery','стоимость'=>'цена','вартість'=>'ціна'];
  $meaning=array_values(array_diff($words,$stop));
  $target=array_values(array_diff($title,$stop));
  if(count($meaning)===1&&count($target)===1)return ($aliases[$meaning[0]]??$meaning[0])!==($aliases[$target[0]]??$target[0]);
  return !$meaning||array_diff($meaning,$target)!==[];
 }
}
