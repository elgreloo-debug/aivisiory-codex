<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;
/** Labels for server-owned execution receipts, including reports without findings. */
final class GroqExecutionPresentation {
 public static function has(array $result):bool{return in_array($result['detail']['provider_execution']['transport']??null,['INJECTED_TEST','GROQ_HTTPS_ACCEPTANCE','GROQ_HTTPS'],true);}
 public static function limits(array $result,string $lang):array {
  // Only translate known boilerplate. Preserve source-specific qualifications and stored evidence.
  $old=['Provided evidence only; no external API/model/browser called or automatic application.','Проверены предоставленные данные; внешние API, модель и браузер не вызывались, изменения не применялись автоматически.','Перевірено надані дані; зовнішні API, модель і браузер не викликалися, зміни не застосовувалися автоматично.'];
  $partial=['PARTIAL covers measured output only; full factors, paid dispatch and external-source verification remain open.', 'Частичный результат относится к измеренной части; полный анализ, платный запуск и проверка внешнего источника ещё не завершены.', 'Частковий результат стосується виміряної частини; повний аналіз, платний запуск та перевірка зовнішнього джерела ще не завершені.'];
  if(!self::has($result)){
   if(!is_array($result['limits']??null))return $result;
   $index=match($lang){'ru'=>1,'uk','ua'=>2,default=>0};
   foreach($result['limits'] as $i=>$limit){
    if(in_array($limit,$old,true))$result['limits'][$i]=$old[$index];
    elseif(in_array($limit,$partial,true))$result['limits'][$i]=$partial[$index];
   }
   return $result;
  }
  $replacement=match($lang){'ru'=>'Результат требует проверки человеком; исходные факты независимо не подтверждены. Изменения автоматически не применялись.','uk','ua'=>'Результат потребує перевірки людиною; вихідні факти незалежно не підтверджені. Зміни автоматично не застосовувалися.',default=>'Human review required; input facts are not independently verified. No changes were applied automatically.'};
  $legacyOutcomes=['The change addresses the reported HTML/HTTP condition. Traffic, conversion and AI-answer effects are not measured or guaranteed.','Исправление относится к указанному состоянию HTML/HTTP. Влияние на трафик, конверсии и AI-ответы не измерено и не гарантируется.','Виправлення стосується зазначеного стану HTML/HTTP. Вплив на трафік, конверсії та AI-відповіді не виміряно й не гарантується.'];
  $outcome=match($lang){'ru'=>'Рекомендация относится к предоставленным наблюдениям и требует проверки. Изменения и влияние на трафик, конверсии или AI-ответы не подтверждены.','uk','ua'=>'Рекомендація стосується наданих спостережень і потребує перевірки. Зміни та вплив на трафік, конверсії або AI-відповіді не підтверджені.',default=>'This advice concerns supplied observations and requires review. Changes and effects on traffic, conversions or AI answers are not verified.'};
  foreach($result['recommendations']??[] as $i=>$rec)if(in_array($rec['expected_outcome']['text']??null,$legacyOutcomes,true))$result['recommendations'][$i]['expected_outcome']['text']=$outcome;
  $result['limits']=array_map(static fn($s)=>in_array($s,$old,true)?$replacement:$s,$result['limits']??[]);return $result;
 }
 public static function section(array $detail,string $lang):?array {
  if(!self::has(['detail'=>$detail]))return null;$e=$detail['provider_execution'];$live=$e['transport']!=='INJECTED_TEST';$test=($e['test_only']??($e['transport']!=='GROQ_HTTPS'))===true;
  $t=match($lang){'ru'=>['Получение ответа AI','Ответ получен через API Groq.','Синтетический ответ; внешний API не вызывался.','Модель','Расчёт только тестовыми средствами; реальные деньги клиента не списывались.','Клиентский расчёт сохранён вместе с отчётом.','Сумма расчёта не зафиксирована в этой версии квитанции.','Сумма','Сверка с настоящим счётом Groq не подтверждена.'], 'uk','ua'=>['Отримання відповіді AI','Відповідь отримано через API Groq.','Синтетична відповідь; зовнішній API не викликався.','Модель','Розрахунок лише тестовими коштами; реальні кошти клієнта не списувалися.','Клієнтський розрахунок збережено разом зі звітом.','Суму розрахунку не зафіксовано в цій версії квитанції.','Сума','Звірку зі справжнім рахунком Groq не підтверджено.'],default=>['AI response execution','Response received through the Groq API.','Synthetic response; no external API was called.','Model','Synthetic funds only; no real customer money was charged.','Customer settlement was committed with the report.','Settlement amount is not recorded in this receipt version.','Amount','Reconciliation with an actual Groq invoice is not confirmed.']};
  $lines=[$live?$t[1]:$t[2],$t[3].': '.($e['model']??'openai/gpt-oss-120b')];$amount=$e['client_charge_cents']??null;
  if(is_int($amount)&&$amount>=0&&$amount<=100000000){$lines[]=$test?$t[4]:$t[5];$lines[]=$t[7].': '.intdiv($amount,100).'.'.str_pad((string)($amount%100),2,'0',STR_PAD_LEFT).' USD';}else $lines[]=$t[6];$lines[]=$t[8];return ['title'=>$t[0],'lines'=>$lines];
 }
}
