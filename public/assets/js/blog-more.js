// Requires #blog-list and #blog-more[data-lang][data-page]; server renders first six cards.
(() => { const button=document.getElementById('blog-more'), list=document.getElementById('blog-list'); if(!button||!list)return;
 button.addEventListener('click',async()=>{if(button.disabled)return;button.disabled=true;button.setAttribute('aria-busy','true');
 try {const p=new URLSearchParams({lang:button.dataset.lang,page:button.dataset.page});const res=await fetch('/aivisiory/api/blog/more?'+p.toString(),{credentials:'same-origin',headers:{'Accept':'application/json'}});if(!res.ok)throw Error('network');const data=await res.json();
 // HTML is escaped by PHP BlogRenderer and comes from the application's trusted same-origin endpoint.
 list.insertAdjacentHTML('beforeend',data.html);button.dataset.page=String(data.next_page);button.hidden=!data.has_more;
 }catch(e){const status=document.getElementById('blog-error');if(status)status.textContent=({ua:'Не вдалося завантажити статті. Спробуйте ще раз.',en:'Could not load articles. Please retry.',ru:'Не удалось загрузить статьи. Повторите попытку.'})[button.dataset.lang]||'Could not load articles.';}finally{button.disabled=false;button.removeAttribute('aria-busy');}
 });})();
