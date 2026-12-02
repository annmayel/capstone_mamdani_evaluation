(() => {
  const page = document.querySelector('.history-page');
  if (!page) return;
  const rows = Array.from(page.querySelectorAll('[data-history-record]'));
  const controls = Array.from(page.querySelectorAll('[data-history-filter]'));
  const control = (name) => page.querySelector(`[data-history-filter="${name}"]`);
  const body = page.querySelector('.history-table tbody');
  const empty = page.querySelector('[data-history-empty]');
  const range = page.querySelector('#history-range');
  const pagination = page.querySelector('[data-history-pagination]');
  const sizeControl = page.querySelector('[data-history-page-size]');
  if (!body) return;
  let currentPage = 1;
  const val = (name) => control(name)?.value || '';
  const normalized = (s) => String(s || '').trim().toLocaleLowerCase();
  const availableScores = (row) => {
    const stage=val('stage');
    return (stage ? [stage] : ['proposal','final']).map((s) => row.dataset[s+'Score']).filter((s) => s !== '').map(Number).filter(Number.isFinite);
  };
  const matches = (row) => {
    if (val('search') && !normalized(row.dataset.search).includes(normalized(val('search')))) return false;
    const stage=val('stage');
    if (stage && row.dataset[stage]==='not_started') return false;
    if (val('status') && row.dataset.status!==val('status')) return false;
    if (val('date-from') && (!row.dataset.date || row.dataset.date<val('date-from'))) return false;
    if (val('date-to') && (!row.dataset.date || row.dataset.date>val('date-to'))) return false;
    if (val('score-min')!=='' || val('score-max')!=='') {
      if (!availableScores(row).some((s)=>(val('score-min')===''||s>=Number(val('score-min'))) && (val('score-max')===''||s<=Number(val('score-max'))))) return false;
    }
    return true;
  };
  const sortRows = (a,b) => {
    const order=val('sort');
    if(order==='title-asc') return a.dataset.title.localeCompare(b.dataset.title,undefined,{sensitivity:'base'});
    if(order==='score-high'||order==='score-low') {
      const av=availableScores(a),bv=availableScores(b);
      if(!av.length||!bv.length) return av.length? -1 : bv.length? 1 : 0;
      const score=(s)=>order==='score-high'?Math.max(...s):Math.min(...s);
      return order==='score-high'?score(bv)-score(av):score(av)-score(bv);
    }
    if(!a.dataset.date||!b.dataset.date) return a.dataset.date?-1:b.dataset.date?1:0;
    return order==='date-oldest'?a.dataset.date.localeCompare(b.dataset.date):b.dataset.date.localeCompare(a.dataset.date);
  };
  const render=()=>{
    const filtered=rows.filter(matches).sort(sortRows);
    filtered.forEach(row=>body.insertBefore(row,empty));
    const size=Number(sizeControl?.value)||10,totalPages=Math.max(1,Math.ceil(filtered.length/size));currentPage=Math.min(currentPage,totalPages);
    const start=(currentPage-1)*size,visible=new Set(filtered.slice(start,start+size));
    rows.forEach(row=>{row.hidden=!visible.has(row);});empty.hidden=filtered.length!==0;
    if(range)range.textContent=filtered.length?`Showing ${start+1}–${Math.min(start+size,filtered.length)} of ${filtered.length}`:'No matching records';
    if(pagination){pagination.replaceChildren();for(const [label,target] of [['Previous',currentPage-1],['Next',currentPage+1]]){const button=document.createElement('button');button.type='button';button.textContent=label;button.disabled=target<1||target>totalPages;button.addEventListener('click',()=>{currentPage=target;render();});pagination.append(button);}const label=document.createElement('span');label.textContent=`Page ${currentPage} of ${totalPages}`;pagination.insertBefore(label,pagination.lastChild);}
  };
  controls.forEach(c=>{c.addEventListener('input',()=>{currentPage=1;render();});c.addEventListener('change',()=>{currentPage=1;render();});});
  sizeControl?.addEventListener('change',()=>{currentPage=1;render();});
  page.querySelector('[data-history-reset]')?.addEventListener('click',()=>{controls.forEach(c=>{c.value='';});currentPage=1;render();});
  render();
})();
