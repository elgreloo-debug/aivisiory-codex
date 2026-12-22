<?php
declare(strict_types=1);
use AIVisiory\Research\{SiteMetrics,ProjectSignals};
use AIVisiory\Security\Security;
require_once __DIR__.'/SiteMetrics.php';
require_once __DIR__.'/ProjectSignals.php';
$tool=$integer('signal');
$kind=SiteMetrics::source($tool);
$fields=ProjectSignals::fields($kind);
if($type!==10)throw new InvalidArgumentException('INVALID_REQUEST');
$dest='/aivisiory/analysis-workspace?'.http_build_query(['project_id'=>$project,'lang'=>$lang,'research'=>$tool,'view'=>'site']);
if(!$historyPost){header('Location: '.$dest,true,303);exit;}
Security::requireCsrf($_POST['csrf']??null);
try{
    if(!is_string($_POST['label']??null)||!is_string($_POST['signals']??null))throw new InvalidArgumentException();
    $body=$_POST['signals'];
    if(($_FILES['dataset']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE){
        $file=$_FILES['dataset'];
        if($body!==''||$file['error']!==UPLOAD_ERR_OK||!is_uploaded_file($file['tmp_name'])||$file['size']>1048576)throw new InvalidArgumentException();
        $body=file_get_contents($file['tmp_name']);
    }
    $store->saveSignals($kind,$_POST['label'],$body);
    header('Location: '.$dest,true,303);exit;
}catch(InvalidArgumentException|JsonException|TypeError){
    header('Location: '.$dest.'&invalid=1#import-signals',true,303);exit;
}
