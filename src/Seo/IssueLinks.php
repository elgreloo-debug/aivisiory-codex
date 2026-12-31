<?php
declare(strict_types=1);
namespace AIVisiory\Seo;

require_once __DIR__.'/../ServiceWorkbench/Catalog.php';
use AIVisiory\ServiceWorkbench\Catalog;

/** Page-scoped investigations only. Opening a link must never launch a job. */
final class IssueLinks
{
    private const TOPICS = [
        ['http_status HTTP_STATUS A01 A08 A09 A20 A25 A26', 'technical_seo broken_links'],
        ['title MISSING_TITLE DUPLICATE_TITLE B01', 'metadata content'],
        ['meta_description MISSING_DESCRIPTION DUPLICATE_DESCRIPTION B02', 'metadata content'],
        ['h1 H1_COUNT MISSING_H1 B03', 'content geo_readiness'],
        ['HEADING_STRUCTURE B04', 'content geo_readiness'],
        ['canonical CANONICAL_CONFLICT CANONICAL_TARGET A07 A31', 'indexability metadata'],
        ['image_alt MISSING_ALT_ATTRIBUTE B14 B15 IMAGE_DIMENSIONS C10 C11 C12', 'images page_seo'],
        ['html_lang N11 A22', 'technical_seo page_seo'],
        ['viewport VIEWPORT_ZOOM A16 C17 HORIZONTAL_OVERFLOW', 'mobile technical_seo'],
        ['FORM_LABELS INTERACTIVE_NAMES A28', 'mobile page_seo'],
        ['A02 A03 A04 A05 A06 A17 A32 A33 A35', 'indexability robots_sitemap'],
        ['A21 E08 BROKEN_LINK_TARGET LINK_TARGET_REL EMPTY_ANCHORS B16', 'broken_links internal_links'],
        ['A18 A19 E01', 'internal_links page_seo'],
        ['A24', 'schema geo_readiness'],
    ];

    public static function routes():array
    {
        $routes=[];
        foreach(self::TOPICS as [$keys,$services]){
            foreach(explode(' ',$keys) as $key)$routes[$key]=explode(' ',$services);
        }
        return $routes;
    }

    public static function html(string $key,int $project,int $url,string $lang,string $current=''):string
    {
        if($project<=0||$url<=0)return '';
        static $catalog=null,$routes=null;
        $routes??=self::routes();
        $catalog??=Catalog::all();
        $out='';
        foreach($routes[$key]??[] as $service){
            if($service===$current)continue;
            $query=http_build_query(['project_id'=>$project,'lang'=>$lang,'focus_service'=>$service,'url_id'=>$url],'','&amp;');
            $title=htmlspecialchars(Catalog::title($service,$lang,$catalog),ENT_QUOTES,'UTF-8');
            $out.='<a href="/aivisiory/analysis-workspace?'.$query.'#service-workbench">'.$title.' →</a>';
        }
        return $out===''?'':'<div class="av-issue-links">'.$out.'</div>';
    }
}
