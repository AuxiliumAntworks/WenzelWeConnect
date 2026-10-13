(function(){
 const frame=document.querySelector('#test-editor'),output=document.querySelector('#test-result');
 const check=(ok,message)=>{if(!ok)throw new Error(message);};
 const until=async(fn)=>{for(let n=0;n<100;n++){if(fn())return;await new Promise(r=>setTimeout(r,50));}throw new Error('Zeitüberschreitung');};
 document.querySelector('#copy-test-image').onclick=async()=>{try{const blob=await(await fetch('/test-image.png')).blob();await navigator.clipboard.write([new ClipboardItem({'image/png':blob})]);output.textContent='Testbild ist in der Zwischenablage.';}catch(e){output.textContent='FEHLER: '+e.message;}};
 document.querySelector('#run-news-tests').onclick=async()=>{
  output.textContent='Prüfung läuft …';
  try{
   await until(()=>frame.contentDocument.querySelector('.jodit-wysiwyg'));
   const win=frame.contentWindow,doc=frame.contentDocument,editor=doc.querySelector('.jodit-wysiwyg');
   const blob=await(await fetch('/test-image.png')).blob();
   // Malformed embedded bytes must show a recoverable error, not abort the paste handler.
   const bad=new win.DataTransfer();bad.setData('text/html','<img src="data:image/png;base64,%%%%">');
   editor.dispatchEvent(new win.ClipboardEvent('paste',{bubbles:true,cancelable:true,clipboardData:bad}));
   await until(()=>editor.textContent.includes('erneut kopieren'));
   editor.querySelector('[data-news-upload-pending]').remove();
   editor.focus();const range=doc.createRange();range.selectNodeContents(editor);range.collapse(false);win.getSelection().removeAllRanges();win.getSelection().addRange(range);
   const dt=new win.DataTransfer();dt.items.add(new win.File([blob],'screenshot.png',{type:'image/png'}));
   editor.dispatchEvent(new win.ClipboardEvent('paste',{bubbles:true,cancelable:true,clipboardData:dt}));
   await until(()=>editor.querySelector('img[data-news-image-id]')&&!editor.querySelector('[data-news-upload-pending]'));
   await until(()=>editor.querySelector('img').naturalWidth>0);
   const first=editor.querySelector('img').dataset.newsImageId;
   const dt2=new win.DataTransfer();const base64=await new Promise(resolve=>{const r=new FileReader();r.onload=()=>resolve(r.result);r.readAsDataURL(blob);});
   dt2.setData('text/html','<p>Vorher <strong>fett</strong></p><img src="'+base64+'"><p>Nachher</p>');dt2.setData('text/plain','Vorher fett Nachher');
   editor.dispatchEvent(new win.ClipboardEvent('paste',{bubbles:true,cancelable:true,clipboardData:dt2}));
   await until(()=>editor.querySelectorAll('img[data-news-image-id]').length===2&&!editor.querySelector('[data-news-upload-pending]'));
   check(editor.innerHTML.indexOf('Vorher')<editor.innerHTML.indexOf('Nachher'),'Gemischter Inhalt');
   check(editor.querySelector('strong'),'Formatierung fehlt');
   doc.querySelector('#news-title').value='Browserprüfung: Bilder, Umlaute und ein langer Titel für die News-Spalte';doc.querySelector('#news-status').value='published';
   doc.querySelector('form[data-news-editor]').requestSubmit();
   await until(()=>frame.contentWindow.location.search.includes('saved=1'));
   await until(()=>frame.contentDocument.querySelector('.jodit-wysiwyg img'));
   check(frame.contentDocument.querySelectorAll('.jodit-wysiwyg img[data-news-image-id]').length===2,'Speichern/Neuladen: Bildanzahl');
   check(frame.contentDocument.querySelector('img[data-news-image-id="'+first+'"]'),'Erstes Bild verloren');
   output.textContent='OK – Bild-Paste, gemischter Text/Bild-Paste, Formatierung, echter Upload, Speichern und Wiederladen bestanden. News-ID: '+new URL(frame.contentWindow.location.href).searchParams.get('id');
  }catch(e){output.textContent='FEHLER: '+e.message;}
 };
}());
