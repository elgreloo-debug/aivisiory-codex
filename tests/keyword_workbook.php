<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') exit(77);
use AIVisiory\Seo\KeywordWorkbook;
require_once __DIR__.'/../src/Seo/KeywordWorkbook.php';

function keywordWorkbookCheck(bool $pass,string $case):void {
    if (!$pass) throw new RuntimeException($case);
}
$file=tempnam(sys_get_temp_dir(),'keyword-fixture-');
$sheet='xl/worksheets/sheet1.xml';
$dictionary='xl/sharedStrings.xml';
$wrap=static fn(string $rows)=>"<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n".
    '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'.PHP_EOL.
    '<sheetData>'.PHP_EOL.$rows.'</sheetData></worksheet>';
$write=static function(array $entries)use($file):void {
    $z=new ZipArchive();
    keywordWorkbookCheck($z->open($file,ZipArchive::OVERWRITE)===true,'fixture open');
    foreach ($entries as $name=>$content) keywordWorkbookCheck($z->addFromString($name,$content),'fixture entry');
    keywordWorkbookCheck($z->close(),'fixture close');
};
$reject=static function(?array $entries,string $code,string $case)use($write,$file):void {
    if ($entries!==null) $write($entries);
    try { KeywordWorkbook::rows($file); }
    catch (InvalidArgumentException $e) {
        keywordWorkbookCheck($e->getMessage()===$code,$case.' expected '.$code.' got '.$e->getMessage());
        return;
    }
    throw new RuntimeException('Accepted '.$case);
};
$warnings=0;
set_error_handler(static function()use(&$warnings){ ++$warnings; return true; });
$prior=libxml_use_internal_errors(true);
try {
    $row='<row r="3"><c r="A3" t="s"><v>0</v></c><c r="C3" t="inlineStr"><is><t>Ключові слова</t></is></c></row>'.
        '<row r="5"><c r="C5" t="s"><v>1</v></c><c r="D5"><v>0</v></c></row>'.
        '<row><c r="B8" t="inlineStr"><is><r><t xml:space="preserve">Green </t></r><r><t>tea</t></r></is></c></row>'.
        '<row r="9"><c r="A9"/><c r="B9"><f>1+2</f><v>3</v></c><c r="C9" t="e"><v>#N/A</v></c>'.
        '<c r="D9" t="s"><f/><v>99</v></c><c r="E9" t="str"><v>ok</v></c></row>'.
        '<row><c t="str"><v>cached</v><f>TEXT()</f></c></row><row/><row><c t="e"><v>#REF!</v></c></row>'.
        '<row><c><v>0</v></c></row>';
    $strings='<sst><si><t>URL</t></si><si><r><t>Чай &amp; </t></r><rPh><t>ignore</t></rPh><r><t>кава</t></r></si></sst>';
    $write([$sheet=>$wrap($row),$dictionary=>$strings]);
    keywordWorkbookCheck(KeywordWorkbook::rows($file)===[
        ['URL','','Ключові слова'],['','','Чай & кава','0'],['','Green tea'],['','','','','ok'],['0']
    ],'sparse refs, shared strings, rich text, skipped cells and rows');
    $rel='http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    $manifest='<workbook xmlns:r="'.$rel.'"><sheets><sheet r:id="r2"/><sheet r:id="r1"/></sheets></workbook>';
    $links='<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'.
        '<Relationship Id="r1" Type="'.$rel.'/worksheet" Target="worksheets/sheet1.xml"/>'.
        '<Relationship Id="r2" Type="'.$rel.'/worksheet" Target="/xl/worksheets/sheet2.xml"/></Relationships>';
    $book=['xl/workbook.xml'=>$manifest,'xl/_rels/workbook.xml.rels'=>$links,
        $sheet=>$wrap('<row><c><v>first file</v></c></row>'),
        'xl/worksheets/sheet2.xml'=>$wrap('<row><c r="AF1" t="str"><v>first tab</v></c></row>')];
    $write($book);
    keywordWorkbookCheck(KeywordWorkbook::rows($file)===[[...array_fill(0,31,''),'first tab']],'first tab and 32 columns');
    foreach (['../outside.xml','https://example.invalid/sheet.xml','file:///etc/passwd'] as $bad)
        $reject(['xl/_rels/workbook.xml.rels'=>str_replace('/xl/worksheets/sheet2.xml',$bad,$links)]+$book,'INVALID','unsafe target');
    $reject(['xl/_rels/workbook.xml.rels'=>str_replace('Id="r2"','Id="r2" TargetMode="External"',$links)]+$book,'INVALID','external relationship');
    $reject(['xl/externalLinks/externalLink1.xml'=>'<externalLink/>']+$book,'INVALID','external workbook link');
    $reject(['../xl/worksheets/sheet1.xml'=>$wrap('')],'INVALID','traversal');
    $reject([$sheet=>$wrap(''),strtoupper($sheet)=>$wrap('')],'INVALID','ambiguous zip names');
    foreach ([
        '<worksheet><sheetData></worksheet>','<worksheet/>','<html/>',$wrap('').'<trailing/>',
        '<!DOCTYPE worksheet [<!ENTITY fake "text">]><worksheet><sheetData/></worksheet>',
        '<!DOCTYPE worksheet SYSTEM "https://example.invalid/test"><worksheet><sheetData/></worksheet>',
        mb_convert_encoding($wrap(''),'UTF-16','UTF-8'),
        $wrap('<row><c t="s"><v>8</v></c></row>'),$wrap('<row><c t="s"><v>x</v></c></row>'),
        $wrap('<c r="B1"/>'),$wrap('<row><c><v>1</v><v>2</v></c></row>'),
        $wrap('<row><c t="inlineStr"><v>1</v></c></row>'),
        $wrap('<row r="1"><c r="A2"/></row>'),$wrap('<row><c r="A1"/><c r="A1"/></row>'),
        $wrap('<row r="2"/><row r="1"/>'),$wrap('<row><c r="3C"/></row>')
    ] as $i=>$xml) $reject([$sheet=>$xml],'INVALID','malformed XML or reference '.$i);
    $reject([$sheet=>$wrap(''),$dictionary=>'<!DOCTYPE sst><sst/>'],'INVALID','dictionary DTD');
    $reject([$sheet=>$wrap('<row><c r="AG1"/></row>')],'LIMIT','33 columns');
    $single='<row><c><v>1</v></c></row>';
    $write([$sheet=>$wrap(str_repeat($single,10_001))]);
    keywordWorkbookCheck(count(KeywordWorkbook::rows($file))===10_001,'header and 10000 rows');
    $reject([$sheet=>$wrap(str_repeat($single,10_002))],'LIMIT','row cap');
    $ten='<row>'.str_repeat('<c><v>1</v></c>',10).'</row>';
    $write([$sheet=>$wrap(str_repeat($ten,10_000))]);
    keywordWorkbookCheck(count(KeywordWorkbook::rows($file))===10_000,'100000 cells accepted');
    $reject([$sheet=>$wrap(str_repeat($ten,10_000).$single)],'LIMIT','cell cap');
    $sparse='';
    for ($i=1;$i<=3126;$i++) $sparse.='<row><c r="AF'.$i.'"><v>1</v></c></row>';
    $reject([$sheet=>$wrap($sparse)],'LIMIT','sparse expansion cap');
    $bytes='<sst><si><t>'.str_repeat('ab',1000).'</t></si></sst>';
    $shared='<row><c t="s"><v>0</v></c></row>';
    $write([$sheet=>$wrap(str_repeat($shared,1000)),$dictionary=>$bytes]);
    keywordWorkbookCheck(count(KeywordWorkbook::rows($file))===1000,'2000000 extracted bytes');
    $reject([$sheet=>$wrap(str_repeat($shared,1001)),$dictionary=>$bytes],'LIMIT','reused strings count towards byte cap');
    $reject([$sheet=>$wrap(''),'ignored.dat'=>str_repeat('x',2_500_000)],'LIMIT','archive expansion ratio');
    $reject([$sheet=>$wrap('')]+array_fill_keys(array_map(fn($i)=>"part$i.xml",range(1,256)),'x'),'LIMIT','archive entry cap');
    file_put_contents($file,str_repeat('x',2_000_001));
    $reject(null,'LIMIT','input bytes');
    file_put_contents($file,'invalid');
    $reject(null,'INVALID','not a zip');
    keywordWorkbookCheck(libxml_use_internal_errors()&&$warnings===0,'parser settings restored without warnings');
    echo "PASS XLSX worksheet order, sparse and rich strings, formula/error skipping, XML and ZIP safety, row, cell and byte limits\n";
} finally {
    libxml_use_internal_errors($prior);
    restore_error_handler();
    unlink($file);
}
