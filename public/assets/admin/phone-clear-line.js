(function(global){
  'use strict';
  const blocks=new Set(['p','div','li','td','th','h1','h2','h3','h4','h5','h6','blockquote','pre','section','article','table','tr','tbody','thead','tfoot','ul','ol']);
  const cells=new Set(['td','th','tr','table','tbody','thead','tfoot']);
  const contains=(text,tokens)=>tokens.some(token=>String(text||'').includes(token));
  const blank=text=>/^[\s\u00a0]*$/.test(text);
  function container(root,tokens,isRoot){
    const groups=[{nodes:[],br:null,remove:false}];let index=0,affected=contains(root.textContent,tokens);
    function walk(node){
      if(node.nodeType===1 && blocks.has(node.localName)){
        container(node,tokens,false);groups[++index]={nodes:[],br:null,remove:false};return;
      }
      if(node.nodeType===1 && node.localName==='br'){
        groups[index].br=node;groups[++index]={nodes:[],br:null,remove:false};return;
      }
      if(node.hasChildNodes()){Array.from(node.childNodes).forEach(walk);return;}
      groups[index].nodes.push(node);let flag=contains(node.nodeValue,tokens);
      for(let parent=node;parent && parent!==root;parent=parent.parentNode){
        if(parent.nodeType===1)Array.from(parent.attributes).forEach(attr=>{flag=flag||contains(attr.value,tokens);});
      }
      groups[index].remove=groups[index].remove||flag;affected=affected||flag;
    }
    Array.from(root.childNodes).forEach(walk);if(!affected)return;
    groups.forEach((group,i)=>{
      if(group.remove)group.nodes.forEach(node=>{
        let parent=node.parentNode;if(!parent)return;parent.removeChild(node);
        while(parent!==root && !parent.hasChildNodes()){
          const next=parent.parentNode;if(!next)break;next.removeChild(parent);parent=next;
        }
      });
      if(group.br && (group.remove || !groups.slice(i+1).some(next=>!next.remove)))group.br.remove();
    });
    if(!isRoot && !cells.has(root.localName) && blank(root.textContent) && !root.querySelector('img,table'))root.remove();
  }
  function prepare(source,values){
    let text=String(source||'');if(!text.includes('.cl}'))return text;
    const empty=[],aliases=[];
    ['user.phone','user.mobile'].forEach(key=>['{{','{'].forEach(open=>{
      const close='}'.repeat(open.length),token=open+key+close,other=open.length===1?'{{'+key+'}}':'{'+key+'}';
      if(!Object.prototype.hasOwnProperty.call(values,token)&&!Object.prototype.hasOwnProperty.call(values,other))return;
      const value=String(values[token]??values[other]??''),modifier=open+key+'.cl'+close;
      if(blank(value))empty.push(modifier);else aliases.push([modifier,Object.prototype.hasOwnProperty.call(values,token)?token:other]);
    }));
    aliases.sort((a,b)=>b[0].length-a[0].length).forEach(([from,to])=>{text=text.replaceAll(from,to);});
    if(!contains(text,empty))return text;
    if(!/<[a-z][a-z0-9]*\b/i.test(text)){
      const parts=text.split(/(\r\n|\r|\n)/),kept=[];for(let i=0;i<parts.length;i+=2)if(!contains(parts[i],empty))kept.push(i);
      return kept.map((i,at)=>parts[i]+(at<kept.length-1?(parts[i+1]??'\n'):'')).join('');
    }
    const root=document.createElement('div');root.innerHTML=text;container(root,empty,true);return root.innerHTML;
  }
  global.WenzelPhoneClearLine={prepare};
})(window);
