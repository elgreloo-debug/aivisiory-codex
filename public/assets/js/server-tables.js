// The endpoint checks identity/tenant; each target keeps only its latest request.
const pending=new WeakMap();
export async function loadTablePage(endpoint,dataset,page,sort,append,target,options={}){
 const previous=pending.get(target);if(previous)previous.abort();const controller=new AbortController();pending.set(target,controller);
 const url=new URL(endpoint,location.origin);if(url.origin!==location.origin)throw new Error('INVALID_TABLE_ENDPOINT');
 url.searchParams.set('dataset',dataset);url.searchParams.set('page',String(page));url.searchParams.set('sort',sort);
 for(const key of ['q','size'])if(options[key]!==undefined)url.searchParams.set(key,String(options[key]));
 target.setAttribute('aria-busy','true');
 try{
  const response=await fetch(url,{credentials:'same-origin',signal:controller.signal,headers:{Accept:'application/json'}});
  if(!response.ok)throw new Error('TABLE_LOAD_FAILED');const data=await response.json();
  if(pending.get(target)!==controller)throw new DOMException('Superseded','AbortError');
  if(!Array.isArray(data.rows)||typeof data.has_more!=='boolean')throw new Error('INVALID_TABLE_RESPONSE');
  const fragment=document.createDocumentFragment(),seen=new Set(append?[...target.children].map(r=>r.dataset.rowId):[]);
  for(const row of data.rows){
   if(!row||typeof row!=='object'||Array.isArray(row))throw new Error('INVALID_TABLE_ROW');
   const key=row.id==null?'':String(row.id);if(key&&seen.has(key))continue;if(key)seen.add(key);
   const tr=document.createElement('tr');if(key)tr.dataset.rowId=key;
   for(const value of Object.values(row)){const td=document.createElement('td');td.textContent=String(value??'');tr.append(td);}fragment.append(tr);
  }
  if(!append)target.replaceChildren();target.append(fragment);return data.has_more;
 }finally{if(pending.get(target)===controller){pending.delete(target);target.removeAttribute('aria-busy');}}
}
