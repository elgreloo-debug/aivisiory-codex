<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') exit(77);
function queueOutput(array $ids,bool $csv=false,bool $reject=false):string {
    $in=tmpfile();
    fputcsv($in,['P','N','T','G','ID критерия','name','task','done'],';','"','');
    foreach ($ids as $id) fputcsv($in,['P0','1','MANUAL_REQUIRED','test',$id,'name','task','done'],';','"','');
    rewind($in);
    $cmd=[PHP_BINARY,__DIR__.'/../scripts/client_queue.php'];
    if ($csv) $cmd[]='--csv';
    $proc=proc_open($cmd,[$in,['pipe','w'],['pipe','w']],$pipes);
    $text=stream_get_contents($pipes[1]);
    $error=stream_get_contents($pipes[2]);
    fclose($pipes[1]);fclose($pipes[2]);fclose($in);
    if ((proc_close($proc)!==0)!==$reject || ($reject&&!str_contains($error.$text,'Review mapping')))
        throw new RuntimeException("Unexpected result $error");
    return $text;
}
$ids=['service:page_seo:browser_all_locales','service:page_seo:accessibility_and_pdfua',
    'service:reports:browser_all_locales','ui:states'];
$text=queueOutput($ids);
foreach(['этапах — 4','Групп работы — 3','Браузеры и языки | 2 |','Доступность и PDF/UA | 1 |'] as $needle)
    if (!str_contains($text,$needle)) throw new RuntimeException("Missing $needle");
$csv=queueOutput($ids,true);
foreach ($ids as $id) if (substr_count($csv,$id)!==1) throw new RuntimeException('Lost or duplicate ID');
if (str_contains(queueOutput(['ui:states']),'Общие проверки сервисов')) throw new RuntimeException('Empty group');
queueOutput([$ids[0],$ids[0]],false,true);
echo "PASS shared procedures, partial acceptance, independent CSV rows, no services and duplicate rejection\n";
