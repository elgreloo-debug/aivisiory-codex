<?php
declare(strict_types=1);
use AIVisiory\ServiceWorkbench\{Executor,View,Pdf};
if(PHP_SAPI!=='cli')exit(1);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
require_once __DIR__.'/../src/ServiceWorkbench/View.php';
require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';

// Scenario only. No billing integration, provider calls, credentials or client data.
$catalog=json_decode(file_get_contents(__DIR__.'/../config/services.json'),true,32,JSON_THROW_ON_ERROR);
$fixture=json_decode(file_get_contents(__DIR__.'/fixtures/service_inputs_v276.json'),true,32,JSON_THROW_ON_ERROR);
if(count(array_unique(array_column($catalog,'id')))!==35)throw new RuntimeException('CATALOG');
$context=['url'=>$fixture['url']];
$base=Executor::run('page_seo',$fixture['inputs']['page_seo'],7,'ru',$context);
$context['report']=['id'=>1,'created_at'=>'2026-12-21 00:00:00','result'=>$base];
$context['records']=[['id'=>1,'service_id'=>'page_seo']];
echo <<<'MD'
# Проверка 35 сервисов и модель прямых расходов

Один синтетический анализ включает расчёт, HTML и PDF. В таблице медиана трёх запусков на русском языке. Число рекомендаций относится к примеру. Ноль сам по себе не означает ошибку. Пример с рекомендациями требует проверки полезности совета на реальной странице.

Все суммы в USD. В модели одна секунда работы PHP стоит 0,0001. Хранение результата JSON и PDF за месяц стоит 0,02 за ГиБ. Рабочее время процесса включает ожидание. В колонке «Сценарий» к локальной оценке добавлен один условный вызов на указанный источник. Для ИИ заложены 2000 входных и 500 выходных токенов по 0,20 и 0,80 за миллион, для DataForSEO или другого поставщика 0,005, для SMTP 0,0001. Google и локальная обработка без дополнительной платы за запрос в этой модели. Сценарий ×10 увеличивает только число внешних вызовов. Цены условные. Постоянные расходы, поддержка, налоги, резервные копии и комиссия оплаты исключены. Результаты не устанавливают тариф.

| Сервис | Источники по каталогу | Советов | мс | Локально | Сценарий | Сценарий ×10 |
|---|---|---:|---:|---:|---:|---:|

MD;
foreach($catalog as $spec){
    $id=$spec['id'];
    $times=[];
    for($i=0;$i<3;$i++){
        $start=hrtime(true);
        $result=Executor::run($id,$fixture['inputs'][$id],7,'ru',$context);
        $saved=['id'=>7,'created_at'=>'2026-12-21 00:00:00','result'=>$result];
        $html=View::render($saved,'ru');
        $pdf=Pdf::render($saved,'ru');
        $times[]=(hrtime(true)-$start)/1e6;
        if($result['service']!==$id||$result['billing_status']!=='NOT_BILLABLE'||$result['status']!=='PARTIAL'
            ||!$result['source']||!$result['limits']||!is_array($result['recommendations'])
            ||trim(strip_tags($html))===''||!str_starts_with($pdf,'%PDF-')||!str_ends_with(rtrim($pdf),'%%EOF'))
            throw new RuntimeException($id);
    }
    sort($times);
    $bytes=strlen($pdf)+strlen(json_encode($result,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
    $local=$times[1]/1000*0.0001+$bytes/1073741824*0.02;
    $extra=0.0;
    foreach(array_unique($spec['sources']) as $source){
        $extra+=match($source){
            'ai'=>(2000*0.20+500*0.80)/1000000,
            'dataforseo','providers','provider'=>0.005,
            'smtp'=>0.0001,
            'php','local','gsc','ga4','pagespeed'=>0.0
        };
    }
    printf("| %s | %s | %d | %.2f | %.8f | %.8f | %.8f |\n",$spec['title_ru'],implode(', ',$spec['sources']),
        count($result['recommendations']),$times[1],$local,$local+$extra,$local+10*$extra);
}
