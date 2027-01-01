<?php
declare(strict_types=1);
require __DIR__.'/../scripts/pdf_release_check.php';
$name='ru-test.pdf';$digest=hash('sha256','v1');$files=[$name=>$digest];
$csv=tempnam(sys_get_temp_dir(),'review');
try{
    $header="Файл,Страниц,SHA256,Вид,Диктор,Устройство,Страница,Результат,Проверил\n";
    $line="$name,1,$digest,PASS,PASS,device,1,verified,reviewer\n";
    file_put_contents($csv,$header.$line);
    pdfRequire(!array_filter(pdfManual($files,$csv,[$name=>1])),'Reviewed file');
    $old=pdfManual([$name=>hash('sha256','v2')],$csv,[$name=>1]);
    pdfRequire($old['stale']===[$name]&&$old['reader']===[$name]&&$old['visual']===[$name],'Hash mismatch');
    file_put_contents($csv,$header.str_replace('PASS,PASS','PASS,FAIL',$line));
    $failed=pdfManual($files,$csv,[$name=>1]);
    pdfRequire(!$failed['visual']&&$failed['reader']===[$name]&&$failed['failed']===[$name],'Independent decisions');
    file_put_contents($csv,$header.str_replace('PASS,PASS','FAIL,FAIL',$line));
    $both=pdfManual($files,$csv,[$name=>1]);
    pdfRequire($both['failed']===[$name]&&$both['visual']===[$name]&&$both['reader']===[$name],'Count failed file once');
    file_put_contents($csv,$header.str_replace('PASS,PASS','INVALID,PASS',$line));
    $rejected=false;
    try{pdfManual([$name=>hash('sha256','v2')],$csv,[$name=>1]);}catch(RuntimeException){$rejected=true;}
    pdfRequire($rejected,'Reject malformed stale decisions');
    file_put_contents($csv,$header.str_replace('reviewer','',$line));
    pdfRequire(pdfManual($files,$csv,[$name=>1])['visual']===[$name],'Missing reviewer');
    file_put_contents($csv,$header);
    pdfRequire(pdfManual($files,$csv,[$name=>1])['reader']===[$name],'Missing file');
    file_put_contents($csv,$header.$line.$line);
    $xml='<report><jobs><job><item><name>ru-test.pdf</name></item><validationReport jobEndStatus="normal" profileName="PDF/UA-1 validation profile" isCompliant="true"><details failedRules="0"/></validationReport></job></jobs></report>';
    pdfRequire(pdfMachine($xml,$files)===[],'Clean report');
    $missing=str_replace(['isCompliant="true"','<details failedRules="0"/>'],['isCompliant="false"','<details failedRules="1"><rule status="failed" specification="ISO 14289-1:2014" clause="5" testNumber="1"><test>containsPDFUAIdentification == true</test></rule></details>'],$xml);
    pdfRequire(pdfMachine($missing,$files)===[$name],'Missing declaration must block');
    $bad=[fn()=>pdfManual($files,$csv,[$name=>1]),fn()=>pdfMachine(str_replace('clause="5"','clause="7"',$missing),$files),
        fn()=>pdfMachine(str_replace('normal','aborted',$xml),$files),fn()=>pdfMachine($xml,$files+['extra.pdf'=>'x']),
        fn()=>pdfMachine(str_replace('PDF/UA-1','PDF/A',$xml),$files),fn()=>pdfMachine(str_replace('true','false',$xml),$files)];
    $bad[]=fn()=>pdfMachine(str_replace('<details failedRules="0"/>','<details failedRules="0"/><details failedRules="1"/>',$xml),$files);
    foreach(['catalog'=>125,'extra'=>36] as $profile=>$total){
        $names=pdfPacketNames($profile);
        pdfRequire(count(array_unique($names))===$total,'Unique PDF names');
        pdfCheckPacket($profile,array_reverse($names));
        $names[0]='en-unexpected.pdf';
        $bad[]=fn()=>pdfCheckPacket($profile,$names);
    }
    $bad[]=fn()=>pdfCheckPacket('catalog',array_fill(0,125,'en-a01.pdf'));
    foreach($bad as $i=>$case){
        try{$case();}catch(RuntimeException){continue;}
        throw new RuntimeException("Invalid result accepted $i");
    }
    file_put_contents($csv,$header.$line);
    $rejected=false;
    try{pdfManual($files,$csv,[$name=>2]);}catch(RuntimeException){$rejected=true;}
    pdfRequire($rejected,'Wrong page count accepted');
    $stale=pdfManual([$name=>hash('sha256','new')],$csv,[$name=>2]);
    pdfRequire($stale['stale']===[$name],'Changed page count in new version');
    echo "PASS 21 PDF release controls\n";
}finally{unlink($csv);}
