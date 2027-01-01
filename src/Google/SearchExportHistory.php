<?php
declare(strict_types=1);
namespace AIVisiory\Google;

use AIVisiory\Security\Security;
use AIVisiory\ServiceWorkbench\Store;

require_once __DIR__.'/../ServiceWorkbench/Store.php';

/** Save only the project analyses an authenticated user requested, never the archive or GA4 titles. */
final class SearchExportHistory
{
    private static function inputs(array $search): \Generator
    {
        $metrics=[];
        foreach ($search['queries'] as $term=>$row) {
            $metrics[]=['query'=>(string)$term]+$row;
        }
        foreach (['ctr_opportunities','ranking_opportunities'] as $service) {
            yield [$service,['start'=>$search['start'],'end'=>$search['end'],'gsc_metrics'=>$metrics]];
        }
        $history=[];
        foreach ($search['days'] as $date=>$row) {
            $history[]=['date'=>$date,'value'=>$row['clicks']];
        }
        // Keep the boundary comparison when splitting long histories just as in the preview.
        for ($i=0;$i<count($history)-1;$i+=364) {
            yield ['decline_detection',['history'=>array_slice($history,$i,365)]];
        }
        if (isset($search['windows'])) {
            $series=[];
            foreach ($search['windows'] as $week) {
                $series[]=['date'=>$week['end'],'value'=>$week['clicks']];
            }
            yield ['growth_opportunities',['history'=>$series,'keywords'=>[]]];
        }
    }

    public static function save(\PDO $db,int $tenant,int $user,int $project,string $host,
        string $lang,array $search,string $nonce): array
    {
        if (!preg_match('/^[a-f0-9]{32}$/D',$nonce)) throw new \InvalidArgumentException('INVALID_EXPORT_KEY');
        $saved=[];
        $identity=hash('sha256',json_encode([$nonce,$search['days'],$search['queries']],JSON_THROW_ON_ERROR));
        $db->beginTransaction();
        try {
            Security::lockProjectAccess($db,$tenant,$user,$project,activeOnly:true);
            $query=$db->prepare('SELECT hostname FROM projects WHERE tenant_id=? AND id=? FOR UPDATE');
            $query->execute([$tenant,$project]);
            if ($query->fetchColumn()!==$host) throw new \RuntimeException('FORBIDDEN');
            foreach (self::inputs($search) as $index=>[$service,$data]) {
                $key=substr(hash('sha256',"gsc-export/$identity/$index/$service"),0,32);
                $data['_input_origin']='USER_IMPORTED';
                $result=Store::saveWithinTransaction($db,$tenant,$user,$project,$service,$data,$key,$lang);
                $saved[]=['service'=>$service,'id'=>$result['report_id'],'replayed'=>$result['replayed']];
            }
            $db->commit();
            return $saved;
        } catch (\Throwable $error) {
            if ($db->inTransaction()) $db->rollBack();
            throw $error;
        }
    }
}
