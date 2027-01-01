<?php
declare(strict_types=1);
namespace AIVisiory\Google;

use AIVisiory\Security\Security;
use AIVisiory\ServiceWorkbench\Store;
require_once __DIR__.'/StandardExport.php';
require_once __DIR__.'/../ServiceWorkbench/Store.php';

/** A validated import is saved in the same private project as its source.
 * A retry with the same nonce and same normalized rows reopens the report. */
trait SavesProjectTable
{
    public function save(\PDO $db,int $tenant,int $user,int $project,string $lang,string $nonce):array
    {
        if(!preg_match('/^[a-f0-9]{32}$/D',$nonce))throw new \InvalidArgumentException('INVALID_EXPORT_KEY');
        $key=substr(hash('sha256',self::VERSION.'/'.$nonce.'/'.$this->digest.'/'.json_encode($this->summary,JSON_THROW_ON_ERROR)),0,32);
        $db->beginTransaction();
        try{
            Security::lockProjectAccess($db,$tenant,$user,$project,activeOnly:true);
            $result=Store::saveWithinTransaction($db,$tenant,$user,$project,self::SERVICE,$this->summary,$key,$lang,importTable:$this);
            $db->commit();
            return $result;
        }catch(\Throwable $e){
            if($db->inTransaction())$db->rollBack();
            throw $e;
        }
    }
}
