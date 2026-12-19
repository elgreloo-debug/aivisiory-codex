<?php
declare(strict_types=1);
require_once __DIR__.'/../src/PublicPage.php';
require_once __DIR__.'/../src/BlogRepository.php';
require_once __DIR__.'/../src/BlogRenderer.php';
require_once __DIR__.'/../src/BlogText.php';
require_once __DIR__.'/../src/BlogSeo.php';
require_once __DIR__.'/../src/Routing/RouteResolver.php';
require_once __DIR__.'/../src/Registry/Registry.php';
use AIVisiory\Routing\RouteResolver;
use AIVisiory\Registry\Registry;
use AIVisiory\Blog\BlogRepository;
use AIVisiory\Blog\BlogRenderer;
use AIVisiory\PublicSite\PublicPage;
header('Content-Type: text/html; charset=UTF-8');
header('X-Content-Type-Options: nosniff');
$base='/aivisiory';
$uri=(string)($_SERVER['REQUEST_URI']??'/');
$requestPath=(string)parse_url($uri,PHP_URL_PATH);
$root=!str_starts_with($requestPath,$base.'/')&&$requestPath!==$base;
// Accept legacy English paths as well as the canonical root paths.
// Only the public registry is rendered below. Private handlers remain separate.
$relative=$root?$requestPath:substr($requestPath,strlen($base));
if($relative==='')$relative='/';
$localized=preg_match('~^/(en|ru|ua)(?:/|$)~D',$relative);
$resolveUri=$base.($localized?'':'/en').$relative;
$publicHtml=static fn(string $html):string=>$root?\AIVisiory\PublicSite\PublicUrls::rootLinks($html):$html;
$route=RouteResolver::resolve($resolveUri,Registry::read('routes'),$base);
if(!$route||($route['zone']??'')!=='public'){http_response_code(404);echo 'Not found';exit;}
$lang=(string)($route['language']??'ru');
$id=(string)$route['id'];
$locale=$lang==='ua'?'uk':$lang;
if($id==='blog'||$id==='blog_article'){
 $blogBufferLevel=ob_get_level();
 try{
  require_once __DIR__.'/../src/Db.php';
  $pdo=\AIVisiory\Infrastructure\Db::connect();
  $repo=new BlogRepository($pdo);
  $blogText=\AIVisiory\Blog\BlogText::dictionary($lang);
  $blogOptions=BlogRepository::listingOptions(array_intersect_key($_GET,array_flip(['q','sort'])));
  $blogPage=$id==='blog'?filter_var($_GET['page']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>100000]]):1;
  if($blogPage===false)throw new InvalidArgumentException('INVALID_BLOG_PAGE');
  $page=$id==='blog_article'?null:$repo->page($locale,$blogPage,6,$blogOptions);
  if($page!==null&&$blogPage>1&&!$page['items']){http_response_code(404);echo htmlspecialchars($blogText['page_not_found'],ENT_QUOTES,'UTF-8');exit;}
  $slug=basename((string)parse_url($uri,PHP_URL_PATH));
  $article=$id==='blog_article'?$repo->article($locale,$slug):null;
  if($id==='blog_article'&&!$article){http_response_code(404);echo htmlspecialchars($blogText['not_found'],ENT_QUOTES,'UTF-8');exit;}
  $title=$article['title']??(['ru'=>'Блог','ua'=>'Блог','en'=>'Blog'][$lang]);
  if(!$article&&$blogPage>1)$title.=' — '.$blogPage;
  $desc=$article['meta_description']??(['ru'=>'Практические статьи об SEO','ua'=>'Практичні статті про SEO','en'=>'Practical SEO guides'][$lang]);
  $e=static fn($s)=>htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
  $path=$id==='blog_article'?'blog/'.$slug:'blog';
  $canonical=$article?BlogRenderer::path($locale,$slug,\AIVisiory\Blog\BlogSeo::ORIGIN):\AIVisiory\Blog\BlogSeo::pageUrl($locale,$blogPage,\AIVisiory\Blog\BlogSeo::ORIGIN);
  ob_start();
  echo '<!doctype html><html lang="'.$e($locale).'"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.$e($title).' | AIVisiory</title><meta name="description" content="'.$e($desc).'"><link rel="canonical" href="'.$e($canonical).'">';
  if($article)echo \AIVisiory\Blog\BlogSeo::alternates($repo->translations((string)$article['translation_group']));
  else foreach(['en'=>'en','ru'=>'ru','uk'=>'uk-UA'] as $code=>$hreflang)if($blogPage===1||$repo->publishedCount($code)>($blogPage-1)*6)echo '<link rel="alternate" hreflang="'.$hreflang.'" href="'.$e(\AIVisiory\Blog\BlogSeo::pageUrl($code,$blogPage,\AIVisiory\Blog\BlogSeo::ORIGIN)).'">';
  if(!$article&&($blogOptions['q']!==''||$blogOptions['sort']!=='newest'))echo '<meta name="robots" content="noindex,follow">';
  if($article){
    echo '<meta property="og:type" content="article"><meta property="og:title" content="'.$e($title).'"><meta property="og:description" content="'.$e($desc).'"><meta property="og:url" content="'.$e($canonical).'">';
    $structured=['@context'=>'https://schema.org','@type'=>'BlogPosting','headline'=>$title,'description'=>$desc,'mainEntityOfPage'=>$canonical,'inLanguage'=>$locale,'publisher'=>['@type'=>'Organization','name'=>'AIVisiory']];
    foreach(['published_at'=>'datePublished','updated_at'=>'dateModified'] as $field=>$key)if(!empty($article[$field]))$structured[$key]=(new DateTimeImmutable((string)$article[$field],new DateTimeZone('UTC')))->format('Y-m-d\TH:i:s\Z');
    echo '<script type="application/ld+json">'.json_encode($structured,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT).'</script>';
  }
  echo '<link rel="stylesheet" href="'.$base.'/assets/css/public.css"><link rel="stylesheet" href="'.$base.'/assets/css/blog-editorial.css"><link rel="icon" type="image/svg+xml" href="/aivisiory/assets/favicon.svg"></head><body><header><a class="brand" href="'.$base.'/'.$lang.'/">AIVisiory.com</a><nav><a href="'.$base.'/'.$lang.'/features">'.(['ru'=>'Инструменты','ua'=>'Інструменти','en'=>'Tools'][$lang]).'</a> <a href="'.$e(BlogRenderer::path($locale,'',$base)).'">'.(['ru'=>'Блог','ua'=>'Блог','en'=>'Blog'][$lang]).'</a> <a href="'.$base.'/'.$lang.'/faq">'.(['ru'=>'Вопросы','ua'=>'Запитання','en'=>'FAQ'][$lang]).'</a></nav></header><main class="article-shell"><nav class="breadcrumbs" aria-label="'.$e($blogText['breadcrumb']).'"><ol><li><a href="'.$base.'/'.$lang.'/">'.(['ru'=>'Главная','ua'=>'Головна','en'=>'Home'][$lang]).'</a></li>'.($article?'<li><a href="'.$e(BlogRenderer::path($locale,'',$base)).'">'.(['ru'=>'Блог','ua'=>'Блог','en'=>'Blog'][$lang]).'</a></li>':'').'<li aria-current="page">'.$e($title).'</li></ol></nav><article><h1>'.$e($title).'</h1>';
  if($article){$body=(string)$article['body_html'];$body=preg_replace('~(src|href)="/(assets/|en/|ru/|ua/)~','$1="'.$base.'/$2',$body);echo '<p class="article-lead">'.$e($desc).'</p>'; if(!empty($article['hero_image_path'])){ $hero=(string)$article['hero_image_path']; if(preg_match('~^/assets/blog/[a-z0-9-]+\.(?:svg|webp|png|jpg)$~i',$hero))echo '<figure class="article-figure"><img loading="eager" src="'.$e($base.$hero).'" alt="'.$e((string)($article['hero_alt']??$title)).'"></figure>'; } echo $body;echo BlogRenderer::relatedCards($repo->related($locale,(int)$article['id'],(string)$article['translation_group'],(string)$article['title']),$locale,$base);}
  else {
   echo '<p>'.$e($desc).'</p><form id="blog-filters" method="get" action="'.$e(BlogRenderer::path($locale,'',$base)).'">';
   echo '<label for="blog-query">'.$e($blogText['search']).'</label> <input id="blog-query" type="search" name="q" maxlength="200" value="'.$e($blogOptions['q']).'"> ';
   echo '<label for="blog-sort">'.$e($blogText['sort']).'</label> <select id="blog-sort" name="sort">';
   foreach(['newest','oldest','title_asc','title_desc'] as $order){
    echo '<option value="'.$order.'"'.($order===$blogOptions['sort']?' selected':'').'>'.$e($blogText[$order]).'</option>';
   }
   echo '</select> <button type="submit">'.$e($blogText['apply']).'</button></form>';
   echo '<div class="tiles" id="blog-list">'.BlogRenderer::cards($page['items'],$locale,$base).'</div><p id="blog-error" role="status" aria-live="polite" tabindex="-1">'.(!$page['items']?$e($blogText['empty']):'').'</p>';
   echo '<button id="blog-more" type="button" aria-controls="blog-list" hidden data-has-more="'.($page['has_more']?'1':'0').'" data-lang="'.$lang.'" data-page="'.($blogPage+1).'" data-q="'.$e($blogOptions['q']).'" data-sort="'.$e($blogOptions['sort']).'" data-cursor="'.$e($page['next_cursor']??'').'">'.$e($blogText['more']).'</button><script id="blog-text" type="application/json">'.json_encode($blogText,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_QUOT|JSON_HEX_APOS|JSON_UNESCAPED_UNICODE).'</script><script src="'.$base.'/assets/js/blog-more.js" defer></script>';
  }
  if(!$article&&($blogPage>1||$page['has_more'])){
   $pagination=static function(int $number)use($locale,$base,$blogOptions):string{$params=['page'=>$number];if($blogOptions['q']!=='')$params['q']=$blogOptions['q'];if($blogOptions['sort']!=='newest')$params['sort']=$blogOptions['sort'];return BlogRenderer::path($locale,'',$base).'?'.http_build_query($params);};
   echo '<nav id="blog-pages" aria-label="'.$e($blogText['page_navigation']).'">';
   if($blogPage>1)echo '<a rel="prev" href="'.$e($pagination($blogPage-1)).'">'.$e($blogText['previous_page']).'</a> ';
   echo '<span aria-current="page">'.$blogPage.'</span> ';
   if($page['has_more'])echo '<a rel="next" href="'.$e($pagination($blogPage+1)).'">'.$e($blogText['next_page']).'</a>';
   echo '</nav>';
  }
  echo '</article></main><footer>© AIVisiory.com · <a href="'.$base.'/blog-sitemap.xml">'.$e($blogText['sitemap']).'</a></footer></body></html>';
  $blogHtml=(string)ob_get_clean();echo $publicHtml(\AIVisiory\PublicSite\ApprovedHome::interior($blogHtml,$lang,$base,$path));
 }catch(Throwable $e){while(ob_get_level()>$blogBufferLevel)ob_end_clean();http_response_code($e instanceof InvalidArgumentException?400:503);echo htmlspecialchars(\AIVisiory\Blog\BlogText::dictionary($lang)[$e instanceof InvalidArgumentException?'invalid':'unavailable'],ENT_QUOTES,'UTF-8');}
 exit;
}
if($id==='registration'){require __DIR__.'/register.php';exit;}
$page=$id;
// PublicPage's content keys follow the URL slug (feature-ai-seo-analysis),
// while route IDs use underscores for registry identifiers. Resolve the page
// key from the registered path so every configured landing page reaches its
// localized content without maintaining a second, drifting alias list.
if(($route['controller']??'')==='FeatureLanding' && $id!=='competitor'){
 $segments=explode('/',trim((string)($route['path']??''),'/'));
 $slug=end($segments);
 if(is_string($slug)&&$slug!==''&&$slug!=='{lang}')$page='feature_'.$slug;
}
try{echo $publicHtml(PublicPage::render($page,$lang,$base));}catch(Throwable $e){http_response_code(404);echo 'Not found';}
