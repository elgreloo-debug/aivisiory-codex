<?php
declare(strict_types=1);
namespace AIVisiory\Ui;

final class CheckScore
{
    // c is the selected snapshot, pu its exact tenant/project URL. No fallback to older data.
    public const VALUE="CASE WHEN c.passed+c.issues>0 AND c.report_json->>'$.source'='LIVE_HTML'
        AND BINARY (c.report_json->>'$.url')=BINARY pu.url
        AND JSON_LENGTH(c.report_json,'$.checks')=c.passed+c.issues
        AND c.report_json->>'$.passed'=c.passed AND c.report_json->>'$.issues'=c.issues
        THEN 100.0*c.passed/NULLIF(c.passed+c.issues,0) END";
    // Resolve the indexed snapshot once per URL without materializing report JSON in the derived table.
    public const LATEST=' LEFT JOIN LATERAL (
        SELECT s.id FROM seo_page_checks s FORCE INDEX (idx_seo_history_scope)
        WHERE s.tenant_id=pu.tenant_id AND s.project_id=pu.project_id AND s.url_id=pu.id
        ORDER BY s.id DESC LIMIT 1
    ) latest_check ON TRUE LEFT JOIN seo_page_checks c ON c.id=latest_check.id
        AND c.tenant_id=pu.tenant_id AND c.project_id=pu.project_id AND c.url_id=pu.id ';

    public static function badge(array $row,string $lang,bool $project=false):string
    {
        [$none,$checks]=match($lang){
            'ru'=>['Нет оценки','проверок'],'uk','ua'=>['Немає оцінки','перевірок'],default=>['Not scored','checks']
        };
        $score=$row['check_score']??null;
        if ($score===null) return '<span class="check-score empty">'.$none.'</span>';
        $count=$project?(int)$row['rated'].' / '.(int)$row['url_count'].' URL':
            (int)$row['passed'].' / '.((int)$row['passed']+(int)$row['issues']).' '.$checks;
        return '<span class="check-score '.($score>=80?'good':($score>=50?'fair':'poor')).'">'.round((float)$score,1).' / 100</span> <small>'.$count.'</small>';
    }
}
