<?php
declare(strict_types=1);
namespace AIVisiory\DataLifecycle;

/** Fail closed on new cascading writes, even when a child has no project_id or user_id. */
final class DeletionEdges
{
    private const PROJECT_WRITES=[
        'large_datasets:large_dataset_chunks:CASCADE:dataset_id=id',
        'large_datasets:large_dataset_rows:CASCADE:dataset_id=id',
        'offline_analysis_jobs:offline_analysis_job_large_inputs:CASCADE:user_id=user_id,project_id=project_id,job_id=job_id',
        'offline_analysis_jobs:offline_analysis_job_results:CASCADE:user_id=user_id,project_id=project_id,job_id=job_id',
        'project_memberships:client_pagespeed_keys:CASCADE:tenant_id=tenant_id,project_id=project_id,user_id=user_id',
        'project_memberships:research_history:CASCADE:tenant_id=tenant_id,project_id=project_id,user_id=user_id',
        'project_memberships:google_serp_snapshots:CASCADE:tenant_id=tenant_id,project_id=project_id,user_id=user_id',
        'project_memberships:project_report_choices:CASCADE:tenant_id=tenant_id,project_id=project_id,user_id=user_id',
        'projects:operator_project_access:CASCADE:project_id=id,tenant_id=tenant_id',
        'service_import_sessions:service_import_chunks:CASCADE:session_id=id',
        'service_import_sessions:service_import_row_keys:CASCADE:session_id=id',
        'service_runs:service_import_sessions:SET NULL:report_id=id',
    ];

    public static function unknown(\PDO $db,array $roots,bool $project):array
    {
        $allowed=$project ? self::PROJECT_WRITES : [];
        $targets=array_fill_keys($roots,true);
        foreach ($allowed as $edge) $targets[explode(':',$edge)[1]]=true;
        $query="SELECT r.REFERENCED_TABLE_NAME,r.TABLE_NAME,r.DELETE_RULE,
                       GROUP_CONCAT(CONCAT(k.COLUMN_NAME,'=',k.REFERENCED_COLUMN_NAME) ORDER BY k.ORDINAL_POSITION)
                FROM information_schema.REFERENTIAL_CONSTRAINTS r
                JOIN information_schema.KEY_COLUMN_USAGE k USING(CONSTRAINT_SCHEMA,CONSTRAINT_NAME,TABLE_NAME)
                WHERE r.CONSTRAINT_SCHEMA=DATABASE() AND r.UNIQUE_CONSTRAINT_SCHEMA=DATABASE()
                AND r.DELETE_RULE IN ('CASCADE','SET NULL')
                GROUP BY r.REFERENCED_TABLE_NAME,r.TABLE_NAME,r.DELETE_RULE,r.CONSTRAINT_NAME
                ORDER BY r.REFERENCED_TABLE_NAME,r.TABLE_NAME,r.CONSTRAINT_NAME";
        $unknown=[];
        foreach ($db->query($query)->fetchAll(\PDO::FETCH_NUM) as $row) {
            $edge=implode(':',$row);
            if (isset($targets[$row[0]])&&!in_array($edge,$allowed,true)) $unknown[]=$edge;
        }
        // MySQL exposes only triggers visible to the current principal. Never read
        // their bodies or copy administrator-supplied names into the deletion plan.
        $writes=['DELETE'=>$targets,'INSERT'=>['data_deletion_events'=>true]];
        if (!$project) {
            $writes['UPDATE']=array_fill_keys(['users','tenant_memberships','project_memberships',
                'ai_registry_admin_permissions'],true);
        }
        $triggers=$db->query("SELECT DISTINCT EVENT_OBJECT_TABLE,EVENT_MANIPULATION
            FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE()
            ORDER BY EVENT_OBJECT_TABLE,EVENT_MANIPULATION");
        foreach ($triggers->fetchAll(\PDO::FETCH_NUM) as [$table,$event]) {
            if (isset($writes[$event][$table])) $unknown[]="TRIGGER:$table:$event";
        }
        return $unknown;
    }
}
