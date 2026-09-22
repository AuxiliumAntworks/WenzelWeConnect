(() => {
  const field = name => document.querySelector(`[name="${name}"]`);
  const fill = item => Object.entries({name:'name',street:'street',zip:'zip',city:'city',country:'country_code',lat:'latitude',lng:'longitude'}).forEach(([key,name]) => { if (item[key] && field(name)) field(name).value=item[key]; });
  document.querySelector('#intermodalTerminalGeocode')?.addEventListener('click', async () => {
    const q=['name','street','zip','city'].map(name => field(name)?.value.trim()).filter(Boolean).join(', ');
    const response=await fetch('/system/intermodal/geocode?'+new URLSearchParams({q,country:field('country_code')?.value||''}),{credentials:'same-origin'});
    const result=await response.json(); if(result.ok) fill(result);
  });
  document.querySelector('#intermodalTerminalSearchBtn')?.addEventListener('click', async () => {
    const box=document.querySelector('#intermodalTerminalSearchResults'); const q=document.querySelector('#intermodalTerminalSearch')?.value.trim()||''; if(q.length<3)return;
    const response=await fetch('/system/intermodal/place-search?'+new URLSearchParams({q,country:field('country_code')?.value||''}),{credentials:'same-origin'}); const result=await response.json(); box.replaceChildren();
    (result.results||[]).forEach(item => { const button=document.createElement('button');button.type='button';button.className='uk-button uk-button-default uk-button-small uk-margin-small-top';button.textContent=item.label||item.name||item.city||'Treffer';button.addEventListener('click',()=>fill(item));box.append(button); });
  });
})();
