// Browser receives only the requested page; the PHP endpoint must verify session and tenant.
export async function loadTablePage(endpoint, dataset, page, sort, append, target) {
 const url = new URL(endpoint, location.origin);
 url.searchParams.set('dataset', dataset); url.searchParams.set('page', String(page)); url.searchParams.set('sort', sort);
 const response = await fetch(url, {credentials:'same-origin', headers:{Accept:'application/json'}});
 if (!response.ok) throw new Error('Failed to load rows');
 const data = await response.json();
 if (!append) target.replaceChildren();
 for (const row of data.rows) {
  const tr=document.createElement('tr');
  for (const value of Object.values(row)) {const td=document.createElement('td');td.textContent=String(value??'');tr.append(td)}
  target.append(tr);
 }
 return data.has_more;
}
