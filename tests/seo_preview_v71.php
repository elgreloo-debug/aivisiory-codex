<?php
declare(strict_types=1);
$base=dirname(__DIR__);$ui=file_get_contents($base.'/public/seo_preview.php');$js=file_get_contents($base.'/public/assets/js/seo-preview.js');$api=file_get_contents($base.'/public/page_check.php');
foreach(['ProjectRepository::activeProject','ProjectBar::options','Security::requireIdentity','project_urls pu','pu.tenant_id=? AND pu.project_id=?','Grid::live','20,[','LIMIT \'.$grid->limit.\' OFFSET \'.$grid->offset','Security::csrfToken'] as $v)if(!str_contains($ui,$v))throw new RuntimeException('Missing '.$v);
foreach(['textContent','credentials:','response.ok'] as $v)if(!str_contains($js,$v))throw new RuntimeException('Missing '.$v);
if(!str_contains($api,'session_write_close()'))throw new RuntimeException('Session lock not released');
echo "SEO preview contract OK\n";
