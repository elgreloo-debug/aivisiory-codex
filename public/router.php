<?php
declare(strict_types=1);
require_once __DIR__.'/../src/PublicPage.php';
require_once __DIR__.'/../src/BlogRepository.php';
require_once __DIR__.'/../src/BlogRenderer.php';
require_once __DIR__.'/../src/BlogText.php';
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
$resolveUri=$uri;$publicPath=(string)parse_url($uri,PHP_URL_PATH);
if(preg_match('~^'.preg_quote($base,'~').'/blog(?:/[a-z0-9-]+)?/?$~D',$publicPath))$resolveUri=$base.'/en'.substr($publicPath,strlen($base));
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
  $page=$id==='blog_article'?null:$repo->page($locale,1,6,$blogOptions);
  $slug=basename((string)parse_url($uri,PHP_URL_PATH));
  $article=$id==='blog_article'?$repo->article($locale,$slug):null;
  if($id==='blog_article'&&!$article){http_response_code(404);echo htmlspecialchars($blogText['not_found'],ENT_QUOTES,'UTF-8');exit;}
  $title=$article['title']??(['ru'=>'Блог','ua'=>'Блог','en'=>'Blog'][$lang]);
  $desc=$article['meta_description']??(['ru'=>'Практические статьи об SEO','ua'=>'Практичні статті про SEO','en'=>'Practical SEO guides'][$lang]);
  $e=static fn($s)=>htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
  $path=$id==='blog_article'?'blog/'.$slug:'blog';
  $canonical=BlogRenderer::path($locale,$id==='blog_article'?$slug:'','https://aivisiory.com');
  ob_start();
  echo '<!doctype html><html lang="'.$e($locale).'"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.$e($title).' | AIVisiory</title><meta name="description" content="'.$e($desc).'"><link rel="canonical" href="'.$e($canonical).'">';
  foreach(($id==='blog_article'?[]:['en'=>'en','ua'=>'uk-UA','ru'=>'ru']) as $code=>$hreflang)echo '<link rel="alternate" hreflang="'.$hreflang.'" href="'.$e(BlogRenderer::path($code==='ua'?'uk':$code,'','https://aivisiory.com')).'">';
  if($article){
    echo '<meta property="og:type" content="article"><meta property="og:title" content="'.$e($title).'"><meta property="og:description" content="'.$e($desc).'"><meta property="og:url" content="'.$e($canonical).'">';
    $structured=['@context'=>'https://schema.org','@type'=>'BlogPosting','headline'=>$title,'description'=>$desc,'mainEntityOfPage'=>$canonical,'inLanguage'=>$locale,'publisher'=>['@type'=>'Organization','name'=>'AIVisiory']];
    if(!empty($article['published_at']))$structured['datePublished']=(string)$article['published_at'];
    echo '<script type="application/ld+json">'.json_encode($structured,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT).'</script>';
  }
  echo '<link rel="stylesheet" href="'.$base.'/assets/css/public.css"><link rel="stylesheet" href="'.$base.'/assets/css/blog-editorial.css"><link rel="icon" type="image/svg+xml" href="/aivisiory/assets/favicon.svg"></head><body><header><a class="brand" href="'.$base.'/'.$lang.'/">AIVisiory.com</a><nav><a href="'.$base.'/'.$lang.'/features">'.(['ru'=>'Инструменты','ua'=>'Інструменти','en'=>'Tools'][$lang]).'</a> <a href="'.$e(BlogRenderer::path($locale,'',$base)).'">'.(['ru'=>'Блог','ua'=>'Блог','en'=>'Blog'][$lang]).'</a> <a href="'.$base.'/'.$lang.'/faq">'.(['ru'=>'Вопросы','ua'=>'Запитання','en'=>'FAQ'][$lang]).'</a></nav></header><main class="article-shell"><nav class="breadcrumbs" aria-label="'.$e($blogText['breadcrumb']).'"><ol><li><a href="'.$base.'/'.$lang.'/">'.(['ru'=>'Главная','ua'=>'Головна','en'=>'Home'][$lang]).'</a></li>'.($article?'<li><a href="'.$e(BlogRenderer::path($locale,'',$base)).'">'.(['ru'=>'Блог','ua'=>'Блог','en'=>'Blog'][$lang]).'</a></li>':'').'<li aria-current="page">'.$e($title).'</li></ol></nav><article><h1>'.$e($title).'</h1>';
  if($article){$body=(string)$article['body_html'];$body=preg_replace('~(src|href)="/(assets/|en/|ru/|ua/)~','$1="'.$base.'/$2',$body);echo '<p class="article-lead">'.$e($desc).'</p>'; if(!empty($article['hero_image_path'])){ $hero=(string)$article['hero_image_path']; if(preg_match('~^/assets/blog/[a-z0-9-]+\.(?:svg|webp|png|jpg)$~i',$hero))echo '<figure class="article-figure"><img loading="eager" src="'.$e($base.$hero).'" alt="'.$e((string)($article['hero_alt']??$title)).'"></figure>'; } echo $body;echo BlogRenderer::relatedCards($repo->related($locale,(int)$article['id'],(string)$article['translation_group'],(string)$article['title']),$locale,$base);}
  else {
   echo '<p>'.$e($desc).'</p><form id="blog-filters" method="get"><label for="blog-search">'.$e($blogText['search']).'</label><input id="blog-search" name="q" type="search" maxlength="200" value="'.$e($blogOptions['q']).'"><label for="blog-sort">'.$e($blogText['sort']).'</label><select id="blog-sort" name="sort">';
   foreach(['newest','oldest','title_asc','title_desc'] as $sort)echo '<option value="'.$sort.'"'.($blogOptions['sort']===$sort?' selected':'').'>'.$e($blogText[$sort]).'</option>';
   echo '</select><button type="submit">'.$e($blogText['apply']).'</button></form><div class="tiles" id="blog-list">'.BlogRenderer::cards($page['items'],$locale,$base).'</div><p id="blog-error" role="status" aria-live="polite" tabindex="-1">'.(!$page['items']?$e($blogText['empty']):'').'</p>';
   echo '<button id="blog-more" type="button" aria-controls="blog-list"'.(!$page['has_more']?' hidden':'').' data-lang="'.$lang.'" data-page="2" data-q="'.$e($blogOptions['q']).'" data-sort="'.$e($blogOptions['sort']).'" data-cursor="'.$e($page['next_cursor']??'').'">'.$e($blogText['more']).'</button><script id="blog-text" type="application/json">'.json_encode($blogText,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_QUOT|JSON_HEX_APOS|JSON_UNESCAPED_UNICODE).'</script><script src="'.$base.'/assets/js/blog-more.js" defer></script>';
  }
  echo '</article></main><footer>© AIVisiory.com</footer></body></html>';
  $blogHtml=(string)ob_get_clean();echo \AIVisiory\PublicSite\ApprovedHome::interior($blogHtml,$lang,$base,$path);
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
try{echo PublicPage::render($page,$lang,$base);}catch(Throwable $e){http_response_code(404);echo 'Not found';}
