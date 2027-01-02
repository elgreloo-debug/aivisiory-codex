<?php
declare(strict_types=1);
// Strict machine-only PDF/UA gate. Manual visual and screen-reader review stays separate.
if(PHP_SAPI!=='cli')exit(77);
require __DIR__.'/pdf_release_check.php';
try{
    $root=realpath($argv[1]??'');
    pdfRequire($root!==false,'Require generated PDF review packet');
    $profiles=['catalog'=>125,'extra'=>36,'specimens'=>161];
    foreach($profiles as $profile=>$expected){
        $dir=$root.'/'.$profile;
        $paths=glob($dir.'/*.pdf');
        pdfRequire(count($paths)===$expected,"Incomplete $profile PDF set");
        if($profile!=='specimens')pdfCheckPacket($profile,$paths);
        $files=[];
        foreach($paths as $path){
            $name=basename($path);
            pdfRequire(!is_link($path)&&!isset($files[$name]),"Invalid or repeated file in $profile: $name");
            pdfRequire(str_contains(file_get_contents($path),'pdfuaid:part'),"Missing PDF/UA-1 identifier: $name");
            $files[$name]=hash_file('sha256',$path);
        }
        $xmlPath=$root.'/verapdf-'.$profile.'.xml';
        pdfRequire(is_file($xmlPath),"Missing veraPDF result for $profile");
        $missing=pdfMachine(file_get_contents($xmlPath),$files);
        pdfRequire($missing===[],"PDF/UA-1 declaration missing in $profile");
        echo "PASS $profile: ".count($files)." PDF/UA-1 compliant files\n";
    }
    echo "PASS 322 machine-validated PDFs; manual visual and screen-reader review is not inferred\n";
}catch(Throwable $e){
    fwrite(STDERR,$e->getMessage()."\n");exit(1);
}
