<?php
declare(strict_types=1);
require_once __DIR__.'/../src/PublicUrls.php';
require_once __DIR__.'/../src/Registry/Registry.php';
use AIVisiory\PublicSite\PublicUrls;
use AIVisiory\Registry\Registry;
header('X-Content-Type-Options: nosniff');
if(!in_array($_SERVER['REQUEST_METHOD']??'',['GET','HEAD'],true)){
 header('Allow: GET, HEAD');http_response_code(405);exit;
}
if(basename((string)parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH))==='robots.txt'){
 header('Content-Type: text/plain; charset=utf-8');
 echo "User-agent: *\nAllow: /\nDisallow: /aivisiory/admin\nDisallow: /aivisiory/api/\nDisallow: /aivisiory/dashboard\n";
 foreach(['sitemap.xml','blog-sitemap.xml'] as $name)echo 'Sitemap: '.PublicUrls::ORIGIN.'/'.$name."\n";
 exit;
}
header('Content-Type: application/xml; charset=utf-8');
$urls=PublicUrls::pages(Registry::read('routes'));
echo '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
foreach($urls as $url)echo '<url><loc>'.htmlspecialchars($url,ENT_XML1|ENT_QUOTES,'UTF-8').'</loc></url>';
echo '</urlset>';
