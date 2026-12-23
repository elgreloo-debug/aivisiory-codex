(() => {
    const bar=document.querySelector('#decisions .project-bar');
    if(bar){
        const menu=bar.querySelector('nav');
        const help=bar.querySelector('details');
        const narrow=window.matchMedia('(max-width:720px)');
        const group=document.createElement('details');
        const label=document.createElement('summary');
        label.textContent=({ru:'Разделы проекта и помощь',uk:'Розділи проєкту та допомога',ua:'Розділи проєкту та допомога'})[document.documentElement.lang]||'Project sections and help';
        group.append(label);
        const layout=()=>{
            if(narrow.matches){
                group.append(menu,help);
                bar.append(group);
            } else {
                bar.append(menu,help);
                group.remove();
            }
        };
        layout();
        narrow.addEventListener('change',layout);
    }
    const all = [...document.querySelectorAll('[data-decision]')];
    const more = document.getElementById('decision-more');
    if (more) {
        let limit = 10;
        const show = () => {
            all.forEach((el,i) => el.hidden = i >= limit);
            more.hidden = all.length <= limit;
        };
        more.addEventListener('click', () => {
            const first = all[limit];
            limit += 10;
            show();
            first.tabIndex = -1;
            first.focus();
        });
        show();
    }
    const root = document.getElementById('decision-fields');
    if (!root) return;
    const raw = document.querySelector('#decision-json textarea');
    const shape=JSON.parse(root.dataset.shape);
    let data;
    const readRows=()=>{
        let rows;
        try { rows=JSON.parse(raw.value); } catch { return false; }
        const fields=Object.keys(shape);
        if (!Array.isArray(rows)||!rows.length||rows.length>100||!rows.every(row=>
            row && Object.keys(row).length===fields.length && fields.every(key=>
                typeof row[key]===typeof shape[key] ||
                (row[key]===null && ['conversionPct','marginPerLead','fixCost'].includes(key))
            ))) return false;
        data=rows;
        return true;
    };
    const names = {
        url:'Страница|Сторінка',date:'Конец периода|Кінець періоду',days:'Дней в периоде|Днів у періоді',
        channel:'Канал|Канал',sessionsBefore:'Сеансы до|Сеанси до',sessionsAfter:'Сеансы после|Сеанси після',
        leadsBefore:'Заявки до|Заявки до',leadsAfter:'Заявки после|Заявки після',impressions:'Показы|Покази',clicks:'Клики|Кліки',
        targetMinPct:'Целевой CTR от, %|Цільовий CTR від, %',targetMaxPct:'Целевой CTR до, %|Цільовий CTR до, %',
        conversionPct:'Конверсия, %|Конверсія, %',currency:'Валюта|Валюта',marginPerLead:'Маржа на заявку|Маржа на заявку',fixCost:'Цена правки|Ціна зміни',
        metric:'Показатель|Показник',controlUrl:'Контрольная страница|Контрольна сторінка',before:'До|До',after:'После|Після',
        controlBefore:'Контроль до|Контроль до',controlAfter:'Контроль после|Контроль після',fixed:'Исправление проверено|Виправлення перевірено',
        model:'Модель|Модель',market:'Рынок|Ринок',prompt:'Вопрос|Запитання',rival:'Конкурент|Конкурент',
        mentioned:'Бренд упомянут|Бренд згадано',recommendedRival:'ИИ рекомендует конкурента|ШІ рекомендує конкурента',
        citation:'Источник в ответе|Джерело у відповіді',missingFact:'Факт для проверки|Факт для перевірки',
        item:'Код товара|Код товару',variant:'Вариант|Варіант',approved:'Товар допущен|Товар допущено',
        inStock:'Есть в наличии|Є в наявності',orders:'Заказы|Замовлення',issue:'Причина отклонения|Причина відхилення',
        title:'Текущий заголовок|Поточний заголовок',topic:'Тема|Тема',brand:'Бренд|Бренд',linkFrom:'Ссылка со страницы|Посилання зі сторінки',
        query:'Запрос|Запит',device:'Устройство|Пристрій',secondUrl:'Вторая страница|Друга сторінка',
        secondBefore:'Вторая до|Друга до',secondAfter:'Вторая после|Друга після',previousDate:'Первая дата|Перша дата',
        rivalUrl:'Страница конкурента|Сторінка конкурента',rankBefore:'Наша позиция до|Наша позиція до',rankAfter:'Наша позиция после|Наша позиція після',
        rivalBefore:'Конкурент до|Конкурент до',rivalAfter:'Конкурент после|Конкурент після',newLinks:'Новые ссылки конкурента|Нові посилання конкурента',
        contentChanged:'Текст конкурента изменился|Текст конкурента змінився'
    };
    const lang = document.documentElement.lang;
    const t = (ru,uk,en) => lang === 'ru' ? ru : ['uk','ua'].includes(lang) ? uk : en;
    const node = (tag,text) => {
        const el=document.createElement(tag);
        el.textContent=text;
        return el;
    };
    const result=document.getElementById('decision-result');
    const invalidate=()=>{
        if(result)result.hidden=true;
        if(more)more.hidden=true;
        raw.setCustomValidity('');
    };
    raw.addEventListener('input',invalidate);
    const sync = () => { invalidate(); raw.value = JSON.stringify(data,null,2); };
    const render = () => {
        root.replaceChildren();
        data.forEach((row,index) => {
            const card=node('fieldset','');
            const legend=node('legend',t('Запись','Запис','Entry')+' '+(index+1));
            card.append(legend);
            for (const [key,value] of Object.entries(row)) {
                const caption=t(...names[key].split('|'),key.replace(/[A-Z]/g,c=>' '+c.toLowerCase()));
                const label=node('label',caption);
                const input=document.createElement('input');
                const optional=['conversionPct','marginPerLead','fixCost'].includes(key);
                if (typeof value==='boolean') {
                    input.type='checkbox';
                    input.checked=value;
                } else {
                    input.required=!optional && key!=='issue' && key!=='citation';
                    if (typeof value==='number'||value===null) {
                        input.type='number';
                        input.step=optional||key.endsWith('Pct')?'any':'1';
                        input.min='0';
                        if (key.endsWith('Pct')) input.max='100';
                    } else if (/date/i.test(key)) input.type='date';
                    else if (/url|citation|linkFrom/i.test(key)) input.type='url';
                    if (optional) input.placeholder=t('Нет данных','Немає даних','Unknown');
                    input.value=value??'';
                }
                input.addEventListener('input',()=>{
                    row[key]=input.type==='checkbox'?input.checked:input.type==='number'?(input.value===''?null:Number(input.value)):input.value;
                    sync();
                });
                label.append(input);
                card.append(label);
            }
            if(data.length>1){
                const remove=node('button',t('Убрать строку','Прибрати рядок','Remove row'));
                remove.type='button';
                remove.addEventListener('click',()=>{data.splice(index,1);sync();render();root.querySelector('input').focus();});
                card.append(remove);
            }
            root.append(card);
        });
        const add=node('button',t('Добавить строку','Додати рядок','Add row'));
        add.type='button';
        add.disabled=data.length>=100;
        add.addEventListener('click',()=>{
            const row={...data[0]};
            for(const k of Object.keys(row)){
                if (typeof row[k]==='boolean') row[k]=false;
                else if(!['date','previousDate','days','currency','metric','device','market'].includes(k))row[k]=typeof row[k]==='string'?'':null;
            }
            data.push(row);sync();render();
            root.querySelector('fieldset:last-of-type input').focus();
        });
        root.append(add);
    };
    const toggle=node('button',t('Импорт JSON','Імпорт JSON','Import JSON'));
    toggle.type='button';
    const mode=fields=>{
        root.hidden=!fields;
        raw.parentElement.hidden=fields;
        raw.required=!fields;
        toggle.textContent=fields?t('Импорт JSON','Імпорт JSON','Import JSON'):t('Вернуться к полям','Повернутися до полів','Back to fields');
        if(fields)render();
        else root.replaceChildren();
    };
    toggle.addEventListener('click',()=>{
        if(root.hidden&&!readRows()){
            raw.setCustomValidity(t('Проверьте JSON и состав полей в каждой строке.','Перевірте JSON і поля кожного рядка.','Check JSON and the fields in each row.'));
            raw.reportValidity();
            return;
        }
        mode(root.hidden);
        (root.hidden?raw:root.querySelector('input')).focus();
    });
    mode(readRows());
    root.after(toggle);
})();
