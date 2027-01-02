<?php
declare(strict_types=1);
function pdfCheck(bool $ok,string $label):void{
    if(!$ok)throw new RuntimeException($label);
}
function pdfRead(string $command,string $file):string{
    exec($command.' '.escapeshellarg($file).(str_starts_with($command,'pdftotext')?' -':''),$lines,$status);
    pdfCheck($status===0,$command.' '.$file);
    return implode("\n",$lines);
}
function pdfCompact(string $text):string{return preg_replace('/\s+/u','',$text);}
function inspectCatalog(string $file,string $lang,array $fields):int{
    $bytes=file_get_contents($file);
    $locale=$lang==='ua'?'uk':$lang;
    pdfCheck(str_contains($bytes,"/Lang ($locale)")&&str_contains($bytes,'<pdfuaid:part xmlns:pdfuaid="http://www.aiim.org/pdfua/ns/id/">1</pdfuaid:part>'),"$file PDF/UA metadata");
    $xml=new DOMDocument();
    pdfCheck($xml->loadXML(pdfRead('pdftotext -bbox-layout -enc UTF-8',$file).' ',LIBXML_NONET),"$file bbox");
    $pages=$xml->getElementsByTagName('page');
    pdfCheck($pages->length>0,"$file pages");
    $visible='';
    foreach($pages as $index=>$page){
        $bottom=0;$body='';$footer='';
        foreach($page->getElementsByTagName('line') as $line){
            $top=(float)$line->getAttribute('yMin');
            pdfCheck($top>=$bottom-0.1&&$top>20&&(float)$line->getAttribute('xMin')>=45&&(float)$line->getAttribute('xMax')<=550,"$file $index overlap or overflow");
            $bottom=(float)$line->getAttribute('yMax');
            pdfCheck($bottom<826,"$file $index bottom");
            if($top>60&&$bottom<800)$body.=pdfCompact($line->textContent);
            if($bottom>=800)$footer.=pdfCompact($line->textContent);
        }
        $label=['en'=>'Page','ru'=>'Страница','uk'=>'Сторінка'][$locale];
        pdfCheck($body!==''&&$footer===$label.($index+1).'/'.$pages->length,"$file $index empty or footer");
        $visible.=$body;
    }
    pdfCheck(!str_contains($visible,'{"'),"$file raw recommendation object");
    pdfCheck(!preg_match("/(?:Status|Состояние|Стан):(?:PASS|ISSUE|NOT_APPLICABLE|SAMPLE_ONLY)/u",$visible),"$file untranslated status");
    $tree=pdfRead('pdfinfo -struct-text',$file);
    preg_match_all('/^\s*"(.*)"$/mu',$tree,$parts);
    pdfCheck(substr_count($tree,'H1 (block)')===1&&pdfCompact(implode('',$parts[1]))===$visible,"$file reading order");
    foreach($fields as $field)pdfCheck(str_contains($visible,pdfCompact($field)),"$file missing $field");
    return $pages->length;
}
