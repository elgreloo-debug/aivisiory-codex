<?php
declare(strict_types=1);
namespace AIVisiory\Seo;

/** Derive bounded observations from validated captures. Never store raw Location values here. */
final class ResponseChain {
 public const VERSION='response-chain-20261218';
 public static function checks(array $checks,string $lang):array {
  $by=array_column($checks,null,'code');
  $chain=$by['REDIRECT_CHAIN']??null;
  $row=$chain??$by['HTTP_STATUS']??null;
  if(!$row)return [];
  $e=$row['evidence'];
  $statuses=$chain?$e['status_chain']:[$e['status']];
  $complete=$chain?$e['complete_capture']:($e['status']>=200&&!in_array($e['status'],[301,302,303,307,308],true));
  $common=['measurement_version'=>self::VERSION,'status_chain'=>$statuses,'complete_capture'=>$complete];
  $out=[];
  $add=static function(string $id,string $state,array $fields)use(&$out,$row,$lang,$common):void{
   $out[]=self::display(['code'=>$id,'status'=>$state,'severity'=>$state==='NEEDS_REVIEW'?'high':'low',
    'source'=>$row['source'],'observed_at'=>$row['observed_at']??$row['evidence']['observed_at'],
    'evidence'=>$common+$fields,'verification_method'=>'RECHECK_COMPARABLE_SOURCE_SCOPE_AND_VERSION'],$lang);
  };
  if($chain){
   $loop=$by['REDIRECT_LOOP']['evidence']['loop_detected'];
   $add('A08',$chain['status']==='PASS'?'OBSERVED':'NEEDS_REVIEW',['redirect_hops'=>$e['redirects'],'state'=>$e['state']]);
   $add('A09',$loop===null?'NOT_MEASURED':($loop?'NEEDS_REVIEW':'OBSERVED'),['loop_detected'=>$loop]);
  }
  $errors=count(array_filter($statuses,static fn($s)=>$s>=400));
  $last=$statuses[array_key_last($statuses)];
  $add('A26',$errors?'NEEDS_REVIEW':(!$complete||$last<200?'NOT_MEASURED':'OBSERVED'),
   ['error_response_count'=>$errors,'final_status'=>$complete?$last:null]);
  return $out;
 }
 public static function display(array $check,string $lang):array {
  $i=match($lang){'ru'=>1,'uk','ua'=>2,default=>0};
  $e=$check['evidence'];$unknown=$check['status']==='NOT_MEASURED';
  $advice=match($check['code']){
   'A08'=>match(true){
    $e['state']==='INVALID_LOCATION'=>['Check the missing Location header.','Проверьте отсутствующий заголовок Location.','Перевірте відсутній заголовок Location.'],
    $e['state']==='LOOP'=>['Check the repeated redirect target.','Проверьте повторный адрес перехода.','Перевірте повторну адресу переходу.'],
    !$e['complete_capture']=>['Supply the next response.','Передайте следующий ответ.','Надайте наступну відповідь.'],
    $e['redirect_hops']>2=>['Review chains longer than two redirects.','Проверьте цепочку длиннее двух переходов.','Перевірте ланцюжок довший за два переходи.'],
    default=>['Check the final destination.','Проверьте конечный адрес.','Перевірте кінцеву адресу.']
   },
   'A09'=>match(true){
    $unknown=>['Loop check incomplete.','Проверка цикла не завершена.','Перевірку циклу не завершено.'],
    $e['loop_detected']=>['Repeated URL. Check for a loop.','Повтор адреса. Проверьте наличие цикла.','Повтор адреси. Перевірте наявність циклу.'],
    default=>['No repeated URL in this capture.','В снимке нет повторов адреса.','У знімку немає повторів адреси.']
   },
   'A26'=>match(true){
    $unknown=>['Supply the final HTTP response.','Передайте конечный ответ HTTP.','Надайте кінцеву відповідь HTTP.'],
    $e['final_status']>=500=>['Server error. Check logs and retry.','Ошибка сервера. Проверьте журналы и повторите запрос.','Помилка сервера. Перевірте журнали й повторіть запит.'],
    $e['final_status']>=400=>['Check the requested URL and permissions.','Проверьте адрес запроса и права доступа.','Перевірте адресу запиту та права доступу.'],
    default=>['No 4xx or 5xx in supplied responses.','В переданных ответах нет 4xx или 5xx.','У наданих відповідях немає 4xx або 5xx.']
   },
   default=>null
  };
  if(!$advice)return $check;
  $check['recommendation']=$advice[$i];
  $check['limitation']=['Supplied responses only. No live site check.','Только переданные ответы. Сайт в сети не проверялся.','Лише надані відповіді. Сайт у мережі не перевірявся.'][$i];
  $check['display_status']=(match($check['status']){
   'OBSERVED'=>['Observed','Измерено','Виміряно'],
   'NEEDS_REVIEW'=>['Needs review','Требует проверки','Потребує перевірки'],
   default=>['Not measured','Нет измерения','Немає вимірювання']
  })[$i];
  return $check;
 }
}
