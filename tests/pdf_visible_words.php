<?php
declare(strict_types=1);
require_once __DIR__.'/support/PdfOrder.php';
if(PHP_SAPI!=='cli'||!isset($argv[1])||!is_dir($argv[1]))exit(77);
$files=glob(realpath($argv[1]).'/*.pdf');
pdfCheck(count($files)===(($argv[2]??"")==="--extra"?36:125),'generate the catalog first');
$pages=$words=0;
$tmp=sys_get_temp_dir().'/render-'.bin2hex(random_bytes(10));
pdfCheck(mkdir($tmp,0700),'temporary directory');
try{
    foreach($files as $file){
        $xml=new DOMDocument();
        pdfCheck($xml->loadXML(pdfRead('pdftotext -bbox-layout',$file),LIBXML_NONET),'bbox');
        $count=0;
        foreach([72,144] as $dpi){
            $scale=$dpi/72;
            exec("gs -q -dSAFER -dBATCH -dNOPAUSE -sDEVICE=pgmraw -r$dpi -o ".escapeshellarg("$tmp/%d.pgm").' '.escapeshellarg($file),$out,$status);
            pdfCheck($status===0,'Ghostscript');
            foreach($xml->getElementsByTagName('page') as $i=>$page){
                $path=$tmp.'/'.($i+1).'.pgm';
                $image=file_get_contents($path);
                unlink($path);
                pdfCheck(preg_match('/^P5\s+(?:#[^\n]*\n)*(\d+) (\d+)\s+255\n/',$image,$m)===1,'PGM header');
                $pixels=substr($image,strlen($m[0]));
                $width=(int)$m[1];
                pdfCheck(strlen($pixels)===$width*$m[2]&&$width===595*$scale&&(int)$m[2]===842*$scale,'page dimensions');
                $nodes=$page->getElementsByTagName('word');
                pdfCheck($nodes->length>0,'empty page');
                foreach($nodes as $node){
                    $left=(int)floor($scale*$node->getAttribute('xMin'));
                    $right=(int)ceil($scale*$node->getAttribute('xMax'));
                    $end=(int)ceil($scale*$node->getAttribute('yMax'));
                    $ink=false;
                    for($row=(int)floor($scale*$node->getAttribute('yMin'));$row<$end;$row++){
                        if(preg_match('/[\x00-\xBF]/',substr($pixels,$row*$width+$left,$right-$left))){
                            $ink=true;
                            break;
                        }
                    }
                    pdfCheck($ink,basename($file)." $dpi page ".($i+1)." invisible ".$node->textContent);
                }
                $pages++;
                $count+=$nodes->length;
            }
        }
        $words+=$count;
        echo basename($file).' '.hash_file('sha256',$file)." $count\n";
    }
    echo "PASS ".count($files)." files, $pages rendered pages, $words word regions with ink at 72 and 144 dpi combined\n";
}finally{
    foreach(glob("$tmp/*.pgm") as $imageFile)unlink($imageFile);
    rmdir($tmp);
}
