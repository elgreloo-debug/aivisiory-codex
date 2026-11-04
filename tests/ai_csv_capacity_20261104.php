<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';require_once __DIR__.'/../src/ServiceWorkbench/Csv.php';
use AIVisiory\ServiceWorkbench\{Executor,Csv};
$rows=[];for($i=0;$i<100;$i++){$urls=[];for($j=0;$j<50;$j++)$urls[]='https://h'.$j.'.example/c'.$i;$rows[]=['provider'=>'supplied','model'=>'sample','observed_at'=>'2026-10-01T00:00:00Z','prompt'=>'P','answer'=>'Acme '.$i,'citations'=>$urls];}
$r=Executor::run('ai_mentions',['entity'=>'Acme','responses'=>$rows],8);if($r['metrics']['observations']!==100||$r['metrics']['listed_citations']!==5000)throw new RuntimeException('INDEPENDENT_COUNT_MISMATCH');
$record=['id'=>623,'created_at'=>'2026-11-04 12:00:00','result'=>$r];$csv=Csv::render($record);if(!str_contains($csv,'https://h49.example/c99')||!str_contains($csv,'h49.example')||strlen($csv)>Csv::MAX_OUTPUT_BYTES)throw new RuntimeException('INCOMPLETE_OR_OVERSIZE_CSV');
file_put_contents(__DIR__.'/../verification/report-detail-acceptance-2026-11-04/csv-capacity.json',json_encode(['status'=>'PASS','observations'=>100,'citations'=>5000,'result_json_bytes'=>strlen(json_encode($record,JSON_THROW_ON_ERROR)),'csv_bytes'=>strlen($csv),'scope'=>'Maximum supported AI observation/citation count; original generic CSV limits remain tested separately'],JSON_PRETTY_PRINT));echo "PASS maximum100x50 AI citations CSV\n";
