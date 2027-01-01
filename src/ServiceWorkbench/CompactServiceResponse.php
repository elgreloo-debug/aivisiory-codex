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
        if(!is_array($rows)||!array_is_list($rows)||count($rows)<=20)return $saved;
        $saved['detail_grid']=['key'=>$key,'count'=>count($rows)];
        unset($saved['result']['detail'][$key]);
        return $saved;
    }
}
