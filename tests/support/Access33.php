<?php
declare(strict_types=1);
function access33():array{
 $cases=[];
 foreach(['page','text'] as $kind)foreach(['before','after'] as $stage){
  $fixed=$stage==='after';
  $html=$kind==='page'?($fixed?
   '<meta property="article:modified_time" content="2026-03-02"></head><body><img alt="Tea" src="/tea"><input aria-label="Search"><button>Buy</button><cite>Study</cite><a rel="citation" href="/study">Study</a>':
   '<meta property="article:modified_time" content="2026-02-28"></head><body><img src="/tea"><input><button></button><cite></cite><a rel="citation" href="#">Study</a>'):
   ($fixed?'</head><body><nav><a href="/shop">Shop</a></nav><main><h1>Tea</h1><h2>Tips</h2><p>Boil water for tea. Pour water over the leaves.</p></main>':
   '</head><body><nav><a href="#">Shop</a></nav><main><h1>Tea</h1><h3>Tips</h3><p>Boil water and pour over leaves.</p></main>');
  $cases["access_{$kind}_{$stage}"]=['url'=>'https://example.org/page','html'=>'<html><head><title>Tea</title><meta property="article:published_time" content="2026-03-01">'.$html.'</body></html>'];
 }
 return $cases;
}
