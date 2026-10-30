<?php
declare(strict_types=1);
require_once __DIR__.'/../src/BlogRepository.php';
require_once __DIR__.'/../src/BlogRenderer.php';
use AIVisiory\Blog\BlogRenderer;
$html=BlogRenderer::cards([['slug'=>'seo-guide','title'=>'SEO <Guide>','meta_description'=>'Guide & tips']],'en','/aivisiory');
assert(str_contains($html,'href="/aivisiory/en/blog/seo-guide"'));
assert(str_contains($html,'SEO &lt;Guide&gt;'));
assert(str_contains($html,'Guide &amp; tips'));
assert(!str_contains($html,'href="/en/blog/'));
$root=file_get_contents(__DIR__.'/../.htaccess');
assert(str_contains($root,'public/router.php'));
assert(str_contains($root,'public/assets/$1'));
$js=file_get_contents(__DIR__.'/../public/assets/js/blog-more.js');
assert(str_contains($js,"/aivisiory/api/blog/more?"));
assert(!str_contains($js,"/aivisiory/public/blog_more.php"));
echo "Blog integration v50: PASS\n";
