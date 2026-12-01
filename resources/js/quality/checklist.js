// Qualidade › Checklist: busca, filtros e marcação dos itens (antes em <script> dentro de quality/checklist.blade.php).
// Só age quando a página do checklist está aberta.
if (document.getElementById('checklist-search') || document.querySelector('.checklist-entry')) {
const search=document.getElementById('checklist-search'),rows=[...document.querySelectorAll('.checklist-entry')],
labels={PENDING:['A conferir','secondary'],OK:['Conforme','success'],NA:['Não se aplica','dark'],ISSUE:['Apontamento','danger']};
let filter='ALL';
const sections=[...document.querySelectorAll('.qc-section')];
const refresh=()=>{
  const term=(search?.value||'').toLowerCase();
  rows.forEach(row=>{row.classList.toggle('d-none',(filter!=='ALL'&&row.dataset.status!==filter)||!row.dataset.search.includes(term))});
  // Seção sem nenhum item no filtro some; com filtro ou busca ativa, as seções com itens abrem sozinhas.
  sections.forEach(sec=>{
    const items=[...sec.querySelectorAll('.checklist-entry')];
    if(!items.length)return;
    const visible=items.some(r=>!r.classList.contains('d-none'));
    sec.classList.toggle('d-none',!visible);
    if(visible&&(filter!=='ALL'||term))sec.open=true;
  });
};
document.querySelectorAll('[data-qc-sections]').forEach(b=>b.addEventListener('click',()=>{const open=b.dataset.qcSections==='open';sections.forEach(sec=>{sec.open=open;});}));
const set=(id,status)=>{
  const select=document.getElementById('status-'+id);if(!select)return;
  const row=select.closest('.checklist-entry'),obs=document.getElementById('obs-'+id),[text,tone]=labels[status];
  select.value=status;row.dataset.status=status;
  row.querySelectorAll('.qc-choice').forEach(b=>{b.classList.toggle('active',b.dataset.value===status);b.setAttribute('aria-pressed',b.dataset.value===status?'true':'false');});
  const sec=row.closest('.qc-section');
  if(sec){const items=[...sec.querySelectorAll('.checklist-entry')],done=items.filter(r=>r.dataset.status!=='PENDING').length,d=sec.querySelector('[data-qc-sec-done]'),bar=sec.querySelector('[data-qc-sec-bar]');if(d)d.textContent=done;if(bar)bar.style.setProperty('--pct',Math.round(done/items.length*100));}
  const badge=row.querySelector('.status-label');badge.className='badge text-bg-'+tone+' status-label';badge.textContent=text;
  obs?.classList.toggle('d-none',status!=='ISSUE');
  const checked=rows.filter(r=>r.dataset.status!=='PENDING').length;
  const c=document.getElementById('qc-checked'),p=document.getElementById('qc-progress');
  if(c)c.textContent=checked;if(p)p.style.width=Math.round(checked/rows.length*100)+'%';
};
search?.addEventListener('input',refresh);
document.querySelectorAll('.checklist-filter').forEach(b=>b.addEventListener('click',()=>{filter=b.dataset.filter;document.querySelectorAll('.checklist-filter').forEach(x=>x.classList.toggle('active',x===b));refresh()}));
document.querySelectorAll('.qc-choice').forEach(b=>b.addEventListener('click',()=>set(b.dataset.entry,b.dataset.value)));
document.querySelectorAll('.qc-bulk').forEach(b=>b.addEventListener('click',()=>document.querySelectorAll('#'+b.dataset.section+' .checklist-entry').forEach(row=>set(row.dataset.entry,b.dataset.value))));
}
