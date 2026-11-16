<?php
declare(strict_types=1);
// Own Apache only: original login.php is mounted as logout.php in this test container.
if(getenv('AIVISIORY_ENV')!=='test'||getenv('AIVISIORY_HEALTH_CORRUPT_DRILL')!=='YES'){http_response_code(404);exit;}
ob_start();require __DIR__.'/logout.php';$html=ob_get_clean();
if(($_SERVER['REQUEST_METHOD']??'')==='GET'&&is_file('/tmp/own-health-corrupt-active')){
 $file='/tmp/own-health-corrupt-counter';$count=is_file($file)?(int)file_get_contents($file):0;file_put_contents($file,(string)++$count);
 if($count%2===0)$html=str_replace('name="csrf"','name="health_removed"',$html);
}
echo $html;
