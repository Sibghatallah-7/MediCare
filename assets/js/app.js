document.addEventListener('DOMContentLoaded',()=>{
 const root=document.documentElement;
 const themeToggle=document.getElementById('themeToggle');
 if(themeToggle){
  const storageKey=root.dataset.themeKey||'medicare.theme.guest';
  const applyTheme=(enabled,save)=>{
   if(enabled)root.dataset.theme='glassy-v2';
   else root.removeAttribute('data-theme');
   themeToggle.setAttribute('aria-pressed',String(enabled));
   themeToggle.title=enabled?'Restore the original MediCare theme':'Activate Glassy Dashboard V2';
   themeToggle.setAttribute('aria-label',enabled?'Deactivate Glassy Dashboard V2 theme':'Activate Glassy Dashboard V2 theme');
   if(save){
    try{localStorage.setItem(storageKey,enabled?'glassy-v2':'original');}
    catch(error){console.error('Could not save the selected theme preference.',error);}
   }
  };
  applyTheme(root.dataset.theme==='glassy-v2',false);
  themeToggle.addEventListener('click',()=>applyTheme(root.dataset.theme!=='glassy-v2',true));
 }
 const sidebar=document.getElementById('sidebar');
 let backdrop=document.querySelector('.sidebar-backdrop');
 if(sidebar && !backdrop){
  backdrop=document.createElement('button');
  backdrop.type='button';
  backdrop.className='sidebar-backdrop';
  backdrop.setAttribute('aria-label','Close navigation');
  document.body.appendChild(backdrop);
 }
 const setSidebar=(open)=>{
  sidebar?.classList.toggle('open',open);
  backdrop?.classList.toggle('show',open);
  document.body.classList.toggle('nav-open',open);
 };
 document.getElementById('sidebarToggle')?.addEventListener('click',()=>setSidebar(!sidebar?.classList.contains('open')));
 backdrop?.addEventListener('click',()=>setSidebar(false));
 window.addEventListener('keydown',e=>{if(e.key==='Escape')setSidebar(false)});
 sidebar?.querySelectorAll('a').forEach(link=>link.addEventListener('click',()=>{if(window.innerWidth<992)setSidebar(false)}));
 const canvas=document.getElementById('revenueChart');
 if(canvas && window.Chart && window.dashboardChartLabels){
  const labels=window.dashboardChartLabels;
  const values=window.dashboardChartValues||[];
  const hasData=window.dashboardChartHasData===true;
  const emptyState=document.getElementById('revenueChartEmpty');
  canvas.classList.toggle('d-none',!hasData);
  if(emptyState)emptyState.hidden=hasData;
  const currency=window.dashboardChartCurrency||'PKR';
  const formatRevenue=(value,decimals=2)=>currency+' '+Number(value).toLocaleString(undefined,{minimumFractionDigits:decimals,maximumFractionDigits:decimals});
  const revenueChart=new Chart(canvas,{
    type:'line',
    data:{
     labels,
     datasets:[{
      label:'Revenue',
      data:values,
      borderColor:'#2563eb',
      backgroundColor(context){
       const chart=context.chart;
       const area=chart.chartArea;
       if(!area)return'rgba(37,99,235,.10)';
       const gradient=chart.ctx.createLinearGradient(0,area.top,0,area.bottom);
       gradient.addColorStop(0,'rgba(37,99,235,.16)');
       gradient.addColorStop(1,'rgba(37,99,235,.01)');
       return gradient;
      },
      fill:true,
      tension:.4,
      borderWidth:2.5,
      pointRadius:4,
      pointHoverRadius:7,
      pointHitRadius:10,
      pointBackgroundColor:'#2563eb',
      pointBorderColor:'#fff',
      pointBorderWidth:2,
      pointHoverBorderWidth:2
     }]
    },
    options:{
     responsive:true,
     maintainAspectRatio:true,
     interaction:{mode:'nearest',intersect:true},
     plugins:{
      legend:{display:false},
      tooltip:{
       backgroundColor:'#16233a',
       titleFont:{weight:'700'},
       bodyFont:{weight:'600'},
       displayColors:false,
       padding:10,
       cornerRadius:8,
       callbacks:{label:context=>'Revenue: '+formatRevenue(context.parsed.y)}
      }
     },
     scales:{
      y:{
       beginAtZero:true,
       border:{display:false},
       grid:{color:'#eef2f7'},
       ticks:{color:'#8491a5',font:{size:11},callback:value=>formatRevenue(value,0)}
      },
      x:{
       border:{display:false},
       grid:{display:false},
       ticks:{color:'#8491a5',font:{size:11},maxRotation:0,autoSkip:true}
      }
     },
     onHover(event,activeElements){canvas.style.cursor=activeElements.length?'pointer':'default';},
     animation:{duration:600}
    }
   });
  document.getElementById('revenueRange').addEventListener('change',async event=>{
   const selector=event.currentTarget;
   selector.disabled=true;
   try{
    const query=new URLSearchParams({revenue_chart:'1',range:selector.value});
    const response=await fetch(window.location.pathname+'?'+query.toString(),{headers:{Accept:'application/json'},cache:'no-store'});
    const data=await response.json();
    if(!response.ok)throw new Error(data.error||'Unable to load revenue data.');
    revenueChart.data.labels=data.labels;
    revenueChart.data.datasets[0].data=data.values;
    canvas.classList.toggle('d-none',!data.hasData);
    emptyState.hidden=data.hasData;
    emptyState.textContent='No completed sales revenue to display for this period.';
    revenueChart.update();
   }catch(error){
    canvas.classList.add('d-none');
    emptyState.hidden=false;
    emptyState.textContent='Unable to load revenue data. Please try again.';
   }finally{
    selector.disabled=false;
   }
  });
 }
 document.querySelectorAll('[data-confirm]').forEach(el=>el.addEventListener('click',e=>{if(!confirm(el.dataset.confirm))e.preventDefault();}));
});
