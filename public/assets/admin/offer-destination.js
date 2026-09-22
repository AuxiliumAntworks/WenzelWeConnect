(function(){
  function esc(v){return String(v||"").replace(/[&<>"]/g,function(c){return {"&":"&amp;","<":"&lt;",">":"&gt;","\"":"&quot;"}[c]||c;});}
  function setField(prefix,name,value){
    var el=document.querySelector('[name="'+prefix+'_'+name+'"]');
    if(el){
      el.value=value||"";
      el.dispatchEvent(new Event("input",{bubbles:true}));
      el.dispatchEvent(new Event("change",{bubbles:true}));
    }
  }
  function initCard(card){
    var input=card.querySelector(".js-destination-address-search"), results=card.querySelector(".js-destination-address-results"), prefix=card.getAttribute("data-destination-prefix")||"", customerId=card.getAttribute("data-offer-customer-id")||"0", timer=null, controller=null;
    if(!input||!results||!prefix){return;}
    function close(){results.innerHTML="";results.classList.remove("is-open");}
    function render(items){
      results.innerHTML="";
      results.classList.add("is-open");
      if(!items||!items.length){
        var empty=document.createElement("div");
        empty.className="w-live-result-empty";
        empty.textContent="Keine passende Adresse gefunden";
        results.appendChild(empty);
        return;
      }
      items.forEach(function(item){
        var b=document.createElement("button");
        b.type="button";
        b.className="w-lead-live-result";
        b.innerHTML="<strong>"+esc(item.display||item.name||"Adresse")+"</strong>"+(item.subline?"<br><span class=\"w-small w-muted\">"+esc(item.subline)+"</span>":"");
        b.addEventListener("click",function(){
          setField(prefix,"label",item.label||item.type_label||"");
          setField(prefix,"name",item.name||item.customer_name||"");
          setField(prefix,"street",item.street||"");
          setField(prefix,"zip",item.zip||"");
          setField(prefix,"city",item.city||"");
          setField(prefix,"country",item.country||"AT");
          input.value=item.display||item.name||"";
          close();
        });
        results.appendChild(b);
      });
    }
    function search(){
      var q=input.value.trim();
      if(controller){controller.abort();}
      controller=new AbortController();
      var url="/system/customer-addresses/search?customer_id="+encodeURIComponent(customerId)+"&q="+encodeURIComponent(q);
      fetch(url,{credentials:"same-origin",headers:{"Accept":"application/json"},signal:controller.signal})
        .then(function(r){return r.json();})
        .then(function(data){render(data&&data.items?data.items:[]);})
        .catch(function(err){
          if(err&&err.name==="AbortError"){return;}
          results.innerHTML="<div class=\"w-live-result-empty\">Adresssuche konnte nicht geladen werden.</div>";
          results.classList.add("is-open");
        });
    }
    input.addEventListener("input",function(){clearTimeout(timer);timer=setTimeout(search,180);});
    input.addEventListener("focus",function(){if(input.value.trim().length||customerId!=="0"){search();}});
    document.addEventListener("click",function(ev){if(!card.contains(ev.target)){close();}});
  }
  document.querySelectorAll(".w-destination-address-card").forEach(initCard);
})();
