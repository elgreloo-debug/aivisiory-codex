<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;

require_once __DIR__.'/ReportDetailGrid.php';

/** Optional workbench POST presentation. The immutable report and normal API stay complete. */
final class CompactServiceResponse
{
    public static function prepare(array $saved,?string $preference):array
    {
        if($preference!=='compact')return $saved;
        $service=$saved['service_id']??null;
        if(!is_string($service)||($saved['result']['service']??null)!==$service)return $saved;
        $key=ReportDetailGrid::rowKey($service);
        if($key===null)return $saved;
        $rows=$saved['result']['detail'][$key]??null;
        if(!is_array($rows)||!array_is_list($rows))return $saved;
        if($service==='ai_mentions'&&(($saved['result']['source']??null)!=='USER_IMPORTED_AI_OBSERVATIONS'
            ||isset($saved['result']['detail']['groq_import_receipt'])))return $saved;
        if($key==='opportunities'){
            require_once __DIR__.'/OpportunityRows.php';
            if(!$rows)return OpportunityRows::trimSuppressed($saved);
        }elseif(count($rows)<=20)return $saved;
        $original=$saved;
        $saved['detail_grid']=['key'=>$key,'count'=>count($rows)];
        unset($saved['result']['detail'][$key]);
        if($key==='opportunities'){
            $saved=OpportunityRows::collapse($saved,$rows);
            if(count($rows)<=20&&!isset($saved['detail_grid']['recommendations_count']))return $original;
        }
        return $saved;
    }
}
