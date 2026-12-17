<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
require_once __DIR__.'/PageReportIntegrity.php';

/** Localized snapshot shared by the authenticated action workspace and PDF. */
final class A01Presentation {
 public static function read(array $report, bool $latest, string $lang): ?array {
  if(!isset($report['canonical_factor_report']['factors']['A01']))return null;
  PageReportIntegrity::validate($report);
  $item=$report['canonical_factor_report']['factors']['A01'];
  $measured=$item['status']!=='NOT_MEASURED';
  $at=$report['data_provenance']['http_observed_at']??null;
  $t=match($lang){
   'ru'=>['A01 · Статус HTTP','Последний сохранённый анализ','Архивный анализ','Запись HTTP','Время ответа неизвестно','Нет записи HTTP. Статус не измерен.','Повторите запрос и сохраните ответ сервера.','Сервер вернул успешный ответ. Это не подтверждает индексацию.','Проверьте доступность страницы и повторите запрос.','Результат относится к моменту проверки.','Ответов','Время получения','Скачать PDF по A01'],
   'uk'=>['A01 · Статус HTTP','Останній збережений аналіз','Архівний аналіз','Запис HTTP','Час відповіді невідомий','Немає запису HTTP. Статус не виміряно.','Повторіть запит і збережіть відповідь сервера.','Сервер повернув успішну відповідь. Це не підтверджує індексацію.','Перевірте доступність сторінки та повторіть запит.','Результат стосується моменту перевірки.','Відповідей','Час отримання','Завантажити PDF за A01'],
   default=>['A01 · HTTP status','Latest saved analysis','Historical analysis','HTTP capture','Unknown capture time','No HTTP capture. Status not measured.','Repeat the request and save the server response.','Successful server response. This does not confirm indexing.','Check page availability and repeat the request.','This result applies only to the time of the check.','Responses','Captured at','Download A01 PDF']
  };
  $lines=[$t[$latest?1:2],$report['url']];
  if($measured){
   $lines[]=$t[3].' · HTTP '.$item['evidence']['final_status'].' · '.$t[10].' '.$item['evidence']['response_count'];
   $lines[]=$at===null?$t[4]:$t[11].' '.$at;
   $lines[]=$t[9];
  }else $lines[]=$t[5];
  $action=$t[!$measured?6:($item['status']==='OBSERVED'?7:8)];
  $lines[]=$action;
  return ['title'=>$t[0],'lines'=>$lines,'action'=>$action,'download'=>$t[12]];
 }
}
