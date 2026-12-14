document.addEventListener('DOMContentLoaded',()=>{
 const nav=document.getElementById('publicNav');
 const navToggle=document.querySelector('.public-nav-toggle');
 if(nav&&navToggle){
  const closeNav=()=>{
   nav.classList.remove('is-open');
   navToggle.setAttribute('aria-expanded','false');
   navToggle.setAttribute('aria-label','Open navigation');
   navToggle.innerHTML='<i class="fa-solid fa-bars"></i>';
  };
  navToggle.addEventListener('click',()=>{
   const open=navToggle.getAttribute('aria-expanded')!=='true';
   nav.classList.toggle('is-open',open);
   navToggle.setAttribute('aria-expanded',String(open));
   navToggle.setAttribute('aria-label',open?'Close navigation':'Open navigation');
   navToggle.innerHTML='<i class="fa-solid '+(open?'fa-xmark':'fa-bars')+'"></i>';
  });
  nav.querySelectorAll('a').forEach(link=>link.addEventListener('click',closeNav));
  window.addEventListener('resize',()=>{if(window.innerWidth>900)closeNav()});
  window.addEventListener('keydown',event=>{if(event.key==='Escape')closeNav()});
 }
 document.querySelectorAll('[data-password-toggle]').forEach(toggle=>{
  const input=document.getElementById(toggle.dataset.passwordToggle);
  if(!input)return;
  toggle.addEventListener('click',()=>{
   const show=input.type==='password';
   input.type=show?'text':'password';
   toggle.setAttribute('aria-label',show?'Hide password':'Show password');
   toggle.innerHTML='<i class="fa-regular '+(show?'fa-eye-slash':'fa-eye')+'"></i>';
  });
 });
});
