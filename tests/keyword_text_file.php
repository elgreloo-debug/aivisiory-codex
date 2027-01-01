<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') exit(77);
require_once __DIR__.'/../src/Seo/KeywordTextFile.php';
use AIVisiory\Seo\KeywordTextFile;

(static function():void {
    $path=tempnam(sys_get_temp_dir(),'keyword-text-');
    if ($path===false) throw new RuntimeException('Could not create keyword fixture');
    try {
        $read=static function(string $text,string $extension='csv')use($path):array {
            if (file_put_contents($path,$text)!==strlen($text)) throw new RuntimeException('Could not write fixture');
            return KeywordTextFile::rows($path,$extension);
        };
        $check=static function(bool $ok):void {
            if (!$ok) throw new RuntimeException('Unexpected keyword text rows');
        };
        $reject=static function(string $text,string $code,string $ext='csv')use($read):void {
            try { $read($text,$ext); }
            catch (InvalidArgumentException $e) {
                if ($e->getMessage()!==$code) throw $e;
                return;
            }
            throw new RuntimeException('Accepted invalid keyword text');
        };
        $check($read("\xef\xbb\xbf Tea, milk; water \r\n\rКава\tчай\n\"буквы\"\n007\n007\n", 'TXT')===
            [[' Tea, milk; water '],["Кава\tчай"],['"буквы"'],['007'],['007']]);
        $check($read("Keyword\tCount\tNote\r\n\"orange\tpeel\"\t012\t\"a,b;c\"\r","tsv")===
            [['Keyword','Count','Note'],["orange\tpeel",'012','a,b;c']]);
        $check($read("\r\n\"Название, на сайте\";Запити\r\n\"олія; \"\"А\"\"\";0\r\nчай;\n")===
            [['Название, на сайте','Запити'],['олія; "А"','0'],['чай','']]);
        $check($read("a,b,c\n,,\r\n , , \nx,\"y\r\nz\",\n")===
            [['a','b','c'],['x',"y\r\nz",'']]);
        $check($read("key,notes\na,")=== [['key','notes'],['a','']]);
        $check($read("\"a,b\"\tvolume\n\"c,d\"\t2")=== [['a,b','volume'],['c,d','2']]);
        $check($read(" \t\t\nphrase;volume\ntea;12")=== [['phrase','volume'],['tea','12']]);
        foreach (['UTF-16LE'=>"\xff\xfe",'UTF-16BE'=>"\xfe\xff"] as $encoding=>$bom) {
            $bytes=mb_convert_encoding("Слово;Число\nПошук 🧰;42\n",$encoding,'UTF-8');
            $check($read($bom.$bytes)===[['Слово','Число'],['Пошук 🧰','42']]);
            $reject($bom.substr($bytes,0,-1),'ENCODING');
        }
        foreach (["\xff", "\x80", "\xEF\xBB\xBF\xC3", "\xff\xfe\x00\xd8", "\xfe\xff\xdc\x00",
                  "\x00\x00\xFE\xFF\x00\x00\x00\x41", "t\0e\0a\0"] as $invalid)
            $reject($invalid,'ENCODING');
        foreach (['',"\n\r\n",',,', 'x"y', '"unclosed', '"a""', "\"a\nb", '"a"trailing',
                  "a,b\nc", "a,b\nc,d,e", "a,b\nc,\"d\n"] as $invalid)
            $reject($invalid,'INVALID');
        $reject("a\tb\nc\t\"oops",'INVALID','tsv');
        $reject('tea','INVALID','xlsx');
        $check(count($read(str_repeat("kw\n",10001),'txt'))===10001);
        $reject(str_repeat("kw\n",10002),'LIMIT','txt');
        $check(strlen($read(str_repeat('a',2000000),'txt')[0][0])===2000000);
        $reject(str_repeat('a',2000001),'LIMIT','txt');
        $check(count($read(str_repeat('a,',31).'a')[0])===32);
        $reject(str_repeat('a,',32).'a','LIMIT');
        $line=str_repeat("a\t",9)."a\n";
        $check(count($read(str_repeat($line,10000),'tsv'))===10000);
        $reject(str_repeat($line,10001),'LIMIT','tsv');
        echo "PASS keyword text UTF-8/UTF-16, literal TXT, CSV/TSV quotes, malformed data and resource limits\n";
    } finally {
        unlink($path);
    }
})();
