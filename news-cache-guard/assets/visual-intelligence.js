/* Local charts; all observations originate from the administrator-only endpoint. */
(() => {
  'use strict';
  const $ = id => document.getElementById(id);
  const cfg = window.NCGVisual;
  if (!cfg) return;
  const root = document.querySelector('.nrg-app');
  if (!root) return;
  const pref = 'ncg-visual-' + cfg.scope + '-';
  function get(k, fallback) { try { return JSON.parse(localStorage.getItem(pref+k)) ?? fallback; } catch (_) { return fallback; } }
  function save(k, value) { try { localStorage.setItem(pref+k, JSON.stringify(value)); } catch (_) {} }
  const theme = $('ncgv-theme');
  if (theme) {
    const value = get('theme','system');
    theme.value = ['system','light','dark'].includes(value) ? value : 'system';
    root.dataset.ncgvTheme = theme.value;
    theme.addEventListener('change', () => { root.dataset.ncgvTheme = theme.value; save('theme',theme.value); });
  }
  if (!$('ncgv-console')) return;
  const ns = 'http://www.w3.org/2000/svg';
  const el = (tag,cls,text) => { const n=document.createElement(tag); if(cls)n.className=cls; if(text!==undefined)n.textContent=text; return n; };
  const svg = (tag,attrs) => {const n=document.createElementNS(ns,tag); for(const [k,v] of Object.entries(attrs||{}))n.setAttribute(k,String(v));return n;};
  // Local Lucide icon geometry, ISC license; see assets/LUCIDE-LICENSE.txt.
  const icons = {
    activity:[['path',{d:'M22 12h-4l-3 9L9 3l-3 9H2'}]],
    shield:[['path',{d:'M20 13c0 5-3.5 7.5-7.7 9a1 1 0 0 1-.7 0C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.3-2.8a1 1 0 0 1 1.4 0C14.5 3.8 17 5 19 5a1 1 0 0 1 1 1z'}]],
    zap:[['path',{d:'m13 2-9 12h7l-1 8 10-12h-7l1-8z'}]],
    layers:[['path',{d:'m12 2 10 5-10 5L2 7zM2 12l10 5 10-5M2 17l10 5 10-5'}]]
  };
  function icon(name) {
    const node=svg('svg',{viewBox:'0 0 24 24',width:19,height:19,fill:'none',stroke:'currentColor','stroke-width':1.7,'stroke-linecap':'round','stroke-linejoin':'round','aria-hidden':'true'});
    for(const [tag,attrs] of icons[name]||icons.activity)node.append(svg(tag,attrs));return node;
  }
  const defs=[
    {id:'traffic',title:'Guard-observed requests',unit:'requests',key:'origin_requests',kind:'daily',icon:'activity',note:'Requests reaching the Guard layer, not total website traffic'},
    {id:'security',title:'Rate-limit decisions',unit:'events',key:'blocked_429',kind:'daily',icon:'shield',note:'Recorded HTTP 429 decisions'},
    {id:'denied',title:'Forbidden decisions',unit:'events',key:'blocked_403',kind:'daily',icon:'shield',note:'Recorded HTTP 403 decisions'},
    {id:'scanner',title:'Scanner rejections',unit:'events',key:'scanner_rejected',kind:'daily',icon:'shield',note:'Guard-recorded scanner rejection events'},
    {id:'dryrun',title:'Dry-run decisions',unit:'events',key:'would_block',kind:'daily',icon:'shield',note:'Would block, not actual blocks'},
    {id:'xmlrpc',title:'XML-RPC rejections',unit:'events',key:'xmlrpc_rejected',kind:'daily',icon:'shield',note:'Recorded XML-RPC rejections'},
    {id:'notfound',title:'Origin 404s observed',unit:'events',key:'origin_404',kind:'daily',icon:'activity',note:'Recorded by Guard'},
    {id:'protected',title:'Protected origin requests',unit:'requests',key:'protected_origins',kind:'daily',icon:'shield',note:'Recorded protected-origin traffic'},
    {id:'regeneration',title:'Fresh regeneration permissions',unit:'events',key:'fresh_regeneration_permission',kind:'daily',icon:'zap',note:'Permissions recorded by the plugin; not completed purges or HITs'},
    {id:'slots',title:'Snapshot slots',unit:'slots',key:'snapshot_slots',max:256,icon:'layers',note:'Occupied private JSON slots, not archive size'},
    {id:'snapshotbytes',title:'Plugin snapshot storage',unit:'MiB',key:'snapshot_bytes',scale:1048576,icon:'layers',note:'Bytes occupied by private JSON records only'},
    {id:'articles',title:'Approved public articles',unit:'articles',key:'public_articles',max:50,icon:'zap',note:'Current valid public bundle only'},
    {id:'lease',title:'Public lease remaining',unit:'s',key:'public_lease_seconds',max:120,icon:'zap',note:'Readable lease; unavailable when revoked or expired'},
    {id:'worker',title:'Metrics collection delay',unit:'s',key:'cron_delay_seconds',icon:'activity',note:'Delay of the plugin’s next metrics collection event'},
    {id:'bot',title:'Bot protection module',unit:'',key:'bot_enabled',binary:true,icon:'shield',note:'Module switch only; see Bot Protection for enforcement mode'},
    {id:'workermodule',title:'Worker Guard module',unit:'',key:'worker_enabled',binary:true,icon:'activity',note:'Configured module switch, not proof that a job ran'},
    {id:'pending',title:'Regeneration pending',unit:'',key:'snapshot_pending',binary:true,icon:'zap',note:'Plugin snapshot generation status'}
  ];
  const groups=[
    ['Origin protection & security',['traffic','security','denied','scanner','dryrun','xmlrpc','notfound','protected']],
    ['Content acceleration & cache actions',['regeneration','slots','snapshotbytes','articles','lease','pending']],
    ['Plugin modules & collection',['bot','workermodule','worker']]
  ];
  const defaultHidden=['xmlrpc','notfound','protected'];
  let hidden = get('hidden',defaultHidden);
  if (!Array.isArray(hidden)) hidden=[];
  hidden=hidden.filter(k=>defs.some(d=>d.id===k));
  const options=$('ncgv-widget-options');
  let payload=null, inFlight=false, lastFetch=0, interval=null;
  for (const d of defs) {
    const l=el('label'); const input=el('input');input.type='checkbox';input.checked=!hidden.includes(d.id);
    input.addEventListener('change',()=>{hidden=input.checked?hidden.filter(x=>x!==d.id):[...hidden,d.id];save('hidden',hidden);if(payload)render();});
    l.append(input,document.createTextNode(' '+d.title));options.append(l);
  }
  $('ncgv-period').addEventListener('change',()=>{if(payload)render();});
  const valid = n => typeof n==='number'&&Number.isFinite(n)&&n>=0;
  const fmt = (n,unit) => valid(n)?new Intl.NumberFormat(undefined,{maximumFractionDigits:unit==='ms'?2:1}).format(n)+(unit?' '+unit:''):'Unavailable';
  function delta(a,b,key,daily) {
    const x=a?.values?.[key],y=b?.values?.[key];
    if(!valid(x)||!valid(y)||y<x||b.time<=a.time||b.time-a.time>1800)return null;
    if(daily&&new Date(a.time*1000).toISOString().slice(0,10)!==new Date(b.time*1000).toISOString().slice(0,10))return null;
    return y-x;
  }
  function series(d,rows) {
    return rows.map((r,i)=>{
      let v=r.values[d.key];
      if(d.kind) v=i?delta(rows[i-1],r,d.key,d.kind==='daily'):null;
      return {t:r.time,v:valid(v)?v/(d.scale||1):null};
    });
  }
  function chart(points,d,start,end) {
    const node=svg('svg',{viewBox:'0 0 310 106',role:'img','aria-label':d.title+' recorded history',class:'ncgv-chart'});
    const values=points.filter(p=>p.v!==null);
    const max=d.max|| (d.binary?1:Math.max(1,...values.map(p=>p.v)));
    const left=31,right=306,top=6,bottom=82;
    for(let i=0;i<=2;i++){
      const y=top+(bottom-top)*i/2;
      node.append(svg('line',{x1:left,x2:right,y1:y,y2:y,class:'ncgv-gridline'}));
      const txt=svg('text',{x:2,y:y+3,class:'ncgv-axis'});txt.textContent=Intl.NumberFormat(undefined,{notation:'compact',maximumFractionDigits:1}).format(max*(1-i/2));node.append(txt);
    }
    const x=t=>left+(right-left)*(t-start)/Math.max(1,end-start),y=v=>bottom-(bottom-top)*v/max;
    let path='',previous=null;
    for(const p of points){
      if(p.v===null){previous=null;continue;}
      path+=(previous&&p.t-previous.t<=1800?' L':' M')+x(p.t).toFixed(1)+' '+y(p.v).toFixed(1);
      if(values.length<=100||p===values[values.length-1]){
        const dot=svg('circle',{cx:x(p.t),cy:y(p.v),r:2,class:'ncgv-point'});
        const title=svg('title');title.textContent=new Date(p.t*1000).toLocaleString()+': '+fmt(p.v,d.unit);dot.append(title);node.append(dot);
      }
      previous=p;
    }
    if(path)node.append(svg('path',{d:path,fill:'none',class:'ncgv-line'}));
    for(const [t,xx,anchor] of [[start,left,'start'],[end,right,'end']]){
      const text=svg('text',{x:xx,y:100,'text-anchor':anchor,class:'ncgv-axis'});text.textContent=new Date(t*1000).toLocaleString(undefined,{month:'short',day:'numeric',hour:'2-digit',minute:'2-digit'});node.append(text);
    }
    return node;
  }
  function render() {
    const data=payload, end=data.time, duration=Number($('ncgv-period').value),start=end-duration;
    const history=Array.isArray(data.history)?data.history:[];
    const rows=history.filter(r=>r.time>=start&&r.time<=end);
    const grid=$('ncgv-grid');grid.replaceChildren();
    $('ncgv-status').textContent=!data.enabled?'History collection off':data.stale?'Samples stale or not yet collected':'History collection active';
    $('ncgv-status').dataset.state=data.enabled&&!data.stale?'ok':'warn';
    const latest=history[history.length-1];
    $('ncgv-status').title=latest?'Last recorded sample: '+new Date(latest.time*1000).toLocaleString():'No historical sample';
    for(const [group,ids] of groups){
      const selected=ids.map(id=>defs.find(d=>d.id===id)).filter(d=>d&&!hidden.includes(d.id));
      if(!selected.length)continue;
      const section=el('section','ncgv-group');
      section.append(el('h3','ncgv-group-title',group));
      const cards=el('div','ncgv-card-grid');section.append(cards);grid.append(section);
      for(const d of selected){
      const card=el('article','ncgv-card');
      const header=el('div','ncgv-card-head');header.append(icon(d.icon),el('h3','',d.title));card.append(header);
      const points=series(d,rows),observed=points.filter(p=>p.v!==null);
      const current=data.current[d.key];
      const live=!d.kind;
      const last=points[points.length-1];
      const value=live||d.kind==='daily'?(valid(current)?current/(d.scale||1):null):(last?.v??null);
      card.append(el('strong','ncgv-value',d.binary?(value===1?(d.id==='pending'?'Pending':'Enabled'):value===0?(d.id==='pending'?'Applied':'Disabled'):'Unavailable'):fmt(value,d.unit)));
      card.append(el('small','ncgv-note',d.kind==='daily'?'Current UTC-day count · chart shows interval deltas':d.note));
      if(d.kind==='daily')card.append(el('small','ncgv-note',d.note));
      if(d.max&&valid(value)){
        const meter=el('div','ncgv-meter');meter.setAttribute('role','progressbar');meter.setAttribute('aria-label',d.title);meter.setAttribute('aria-valuemin','0');meter.setAttribute('aria-valuemax',String(d.max));meter.setAttribute('aria-valuenow',String(value));
        const fill=el('span');fill.style.width=Math.min(100,100*value/d.max)+'%';meter.append(fill);card.append(meter);
      }
      if(observed.length) card.append(chart(points,d,start,end));
      else card.append(el('div','ncgv-empty','No measured history for this range'));
      if(observed.length>=2){
        const a=observed[0].v,b=observed[observed.length-1].v;
        card.append(el('small','ncgv-compare','First → last observed: '+fmt(a,d.unit)+' → '+fmt(b,d.unit)));
      }
      if(d.id==='slots'&&valid(value)&&value>=230)card.append(el('small','ncgv-warning','Snapshot slots approaching capacity'));
      if(d.id==='worker'&&valid(value)&&value>1800)card.append(el('small','ncgv-warning','Sampling schedule overdue'));
      cards.append(card);
      }
    }
    const timeline=$('ncgv-timeline');timeline.replaceChildren(el('h3','','Plugin modules, integrations & recent changes'));
    const c=data.current;
    const states=[['bot_enabled','Bot protection module'],['worker_enabled','Worker Guard module'],['editorial_enabled','Editorial module'],['post_history_enabled','Post History module'],['reports_enabled','Reporting module'],['media_uploads_enabled','Upload policy module'],['category_creation_enabled','Category policy module'],['featured_alt_enabled','Featured image alt policy'],['snapshot_enabled','Snapshot engine enabled'],['public_configured','Public producer configured'],['snapshot_pending','Generation pending'],['object_cache','Persistent object cache available to Guard'],['lite_speed','LiteSpeed integration detected'],['breeze','Breeze integration detected'],['edge_configured','Plugin Cloudflare adapter configured'],['edge_purge_ok','Last plugin edge purge successful']];
    const list=el('div','ncgv-services');
    for(const [key,label] of states){
      const row=el('div','ncgv-service');row.append(el('span','',label),el('strong','',c[key]===1?'Yes':c[key]===0?'No':'Unavailable'));list.append(row);
    }
    timeline.append(list);
    const changes=[];
    for(let i=1;i<history.length;i++)for(const [key,label] of states){
      const a=history[i-1].values[key],b=history[i].values[key];
      if(valid(a)&&valid(b)&&a!==b)changes.push({time:history[i].time,label:label+' → '+(b===1?'Yes':'No')});
    }
    const eventList=el('ol','ncgv-events');
    changes.slice(-8).reverse().forEach(e=>eventList.append(el('li','',new Date(e.time*1000).toLocaleString()+' · '+e.label)));
    if(!changes.length)eventList.append(el('li','','No recorded service transitions'));
    timeline.append(eventList,el('small','ncgv-note','Sampled plugin state changes, not complete request or publishing audit. Existing publishing timeline remains below.'));
  }
  async function refresh(force=false){
    if(document.hidden||inFlight||Date.now()-lastFetch< (force?5000:60000))return;
    inFlight=true;lastFetch=Date.now();const button=$('ncgv-refresh');button.disabled=true;
    const abort=new AbortController();const timeout=setTimeout(()=>abort.abort(),10000);
    try{
      const r=await fetch(cfg.url,{credentials:'same-origin',headers:{'X-WP-Nonce':cfg.nonce},cache:'no-store',signal:abort.signal});
      if(!r.ok)throw Error('HTTP '+r.status);
      const d=await r.json();
      if(!Array.isArray(d.history)||!d.current||!valid(d.time))throw Error('invalid metrics');
      payload=d;render();
    }catch(_){
      $('ncgv-status').textContent=payload?'Refresh failed · showing previous readings':'Metrics unavailable · refresh or sign in again';
      $('ncgv-status').dataset.state='warn';
    }finally{clearTimeout(timeout);inFlight=false;button.disabled=false;}
  }
  $('ncgv-refresh').addEventListener('click',()=>refresh(true));
  const auto=$('ncgv-auto');auto.checked=get('auto',false)===true;
  function schedule(){if(interval!==null)clearInterval(interval);interval=null;if(auto.checked&&!document.hidden)interval=setInterval(()=>refresh(),60000);}
  auto.addEventListener('change',()=>{save('auto',auto.checked);schedule();});
  document.addEventListener('visibilitychange',()=>{schedule();if(auto.checked&&!document.hidden)refresh();});
  refresh(true);schedule();
})();
