<?php
declare(strict_types=1);
namespace AIVisiory\NetworkAnalysis;
final class NetworkText {
 public static function get(string $lang):array {
  $v=match($lang){
   'ru'=>['Сетевой отчёт','История сетевых проверок','Снимок HTTP-ответа: JavaScript не выполнялся; индексация, позиции и коммерческий эффект не подтверждены. Клиентская платная операция этим отчётом не запускается.','Контролируемый HTTP-тест: это тестовый сервер, а не проверка публичного сайта.','Перейти к результатам'],
   'uk','ua'=>['Мережевий звіт','Історія мережевих перевірок','Знімок HTTP-відповіді: JavaScript не виконувався; індексація, позиції та комерційний ефект не підтверджені. Клієнтська платна операція цим звітом не запускається.','Контрольований HTTP-тест: це тестовий сервер, а не перевірка публічного сайту.','Перейти до результатів'],
   default=>['Network report','Network check history','HTTP response snapshot: JavaScript was not executed; indexing, rankings and business impact are not verified. This report does not start a customer paid operation.','Controlled HTTP test: this is a test server, not a public website verification.','View results'],
  };return array_combine(['report_prefix','history','limit','controlled','open'],$v);
 }
 public static function link(int $project,string $lang,int $report=0,int $page=1):string{return '/aivisiory/analysis-workspace?'.http_build_query(['project_id'=>$project,'lang'=>$lang,'network_page'=>$page]+($report>0?['network_report_id'=>$report]:[]));}
}
