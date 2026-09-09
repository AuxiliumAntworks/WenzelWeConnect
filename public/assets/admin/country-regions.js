(function(){
      function bind(select){
        if(!select || select.dataset.regionBound === "1") return;
        select.dataset.regionBound = "1";
        var form=select.closest("form");
        var country=form ? form.querySelector('[name="'+(select.dataset.countryField||"country_code")+'"]') : null;
        function sync(){
          var cc=country ? String(country.value||"").toUpperCase() : "";
          var selected=select.options[select.selectedIndex] || null;
          var selectedValid=!selected || !selected.value || selected.getAttribute("data-country")===cc;
          Array.prototype.forEach.call(select.options,function(opt,index){
            if(index===0){ opt.hidden=false; opt.disabled=false; return; }
            var show=opt.getAttribute("data-country")===cc;
            opt.hidden=!show; opt.disabled=!show;
          });
          if(!selectedValid){ select.value=""; }
          var available=Array.prototype.some.call(select.options,function(opt,index){return index>0 && !opt.disabled;});
          select.disabled=!available;
          if(!available){ select.value=""; }
        }
        if(country){ country.addEventListener("change",sync); country.addEventListener("input",sync); }
        sync();
      }
      function init(){document.querySelectorAll("[data-region-select]").forEach(bind);}
      if(document.readyState==="loading"){document.addEventListener("DOMContentLoaded",init);}else{init();}
    })();
