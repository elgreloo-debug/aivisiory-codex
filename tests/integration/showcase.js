const $=id=>document.getElementById(id),list=$('list');let mode=innerWidth<700?390:1536;
function draw(){
const row=data[list.value];
$('prev').disabled=$('next').disabled=list.length<2;
$('phone').setAttribute('aria-pressed',mode===390);
$('wide').setAttribute('aria-pressed',mode===1536);
$('shot').hidden=!row;
$('caption').textContent=row?row[1]:'Ничего не найдено';
$('desc').textContent=row?row[2]+' · '+(mode===1536?'Компьютер':'Телефон')+'.'+' Кнопки внутри снимка неактивны.':'Попробуйте другое название.';
if(row){$('shot').src=row[0]+'-'+(mode)+'.jpg';
$('shot').alt=row[1]}}
function filter(){list.replaceChildren();const q=$('find').value.toLowerCase().trim();data.forEach(([key,title,section],i)=>{if((!$('group').value||section===$('group').value)&&(title+' '+section).toLowerCase().includes(q))list.add(new Option((i+1)+' · '+section+' / '+title,i))});draw()}
function step(d){list.selectedIndex=(list.selectedIndex+d+list.length)%list.length;draw()}
for(const name of new Set(data.map(r=>r[2]))) $('group').add(new Option(name,name));
$('group').onchange=filter; $('find').oninput=filter;list.onchange=draw;
$('next').onclick=()=>step(1);
$('prev').onclick=()=>step(-1);
$('wide').onclick=()=>{mode=1536;draw()};
$('phone').onclick=()=>{mode=390;draw()};filter();
