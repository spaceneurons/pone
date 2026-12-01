(() => {
 'use strict';
 const cms=window.PONE_CMS;if(!cms)return;
 const svg=document.querySelector('svg[data-page]');if(!svg)return;
 const own=(o,k)=>Object.prototype.hasOwnProperty.call(o||{},k);
 const s=cms.settings||{};
 function contact(v){
  if(s.phone){v=v.replace(/\+375\s*\(44\)\s*12-34-567|\+375441234567/g,s.phone);}
  if(s.email)v=v.replaceAll('pochta@mail.ru',s.email);
  if(s.address)v=v.replace(/Самовывоз:\s*ул\.?\s*Притыцкого\s*26/g,s.address);
  if(s.hours)v=v.replace(/Прием заказов с 09:00 до 23:00/g,s.hours);
  return v;
 }
 const seen=new WeakMap();
 function rewriteText(t){
  const parent=t.parentElement;if(!parent||parent.closest('script,style,textarea,input,[data-control="qty"],[data-control="plus"],[data-control="minus"]'))return;
  if(seen.get(t)===t.nodeValue)return;
  let v=t.nodeValue;const key=v.trim();const id=parent.getAttribute('data-edit-text');
  if(id&&own(cms.texts,id))v=cms.texts[id];
  else if(own(cms.ui,key)&&key)v=v.replace(key,cms.ui[key]);
  v=contact(v);
  if(v!==t.nodeValue)t.nodeValue=v;
  seen.set(t,v);
 }
 function rewriteElement(el){
  if(el.tagName?.toLowerCase()==='image'||el.tagName==='IMG'){
   for(const a of ['src','data-src','href','xlink:href']){
    const v=el.getAttribute(a);if(v&&own(cms.images,v)&&v!==cms.images[v])el.setAttribute(a,cms.images[v]);
   }
  }
  for(const a of ['placeholder','title','aria-label']){
   const v=el.getAttribute?.(a);if(v&&own(cms.ui,v)&&v!==cms.ui[v])el.setAttribute(a,cms.ui[v]);
  }
  if(el.tagName?.toLowerCase()==='a'){
   const href=el.getAttribute('href')||'';
   if(s.phone&&href.startsWith('tel:'))el.setAttribute('href','tel:'+s.phone.replace(/[^+0-9]/g,''));
   if(s.email&&href.startsWith('mailto:'))el.setAttribute('href','mailto:'+s.email);
  }
 }
 // Render existing desktop product slots from the same catalog used for checkout.
 for(const card of svg.querySelectorAll('[data-card]')){
  let id=card.dataset.card;if(svg.dataset.page==='product'&&id==='festive'){const requested=new URLSearchParams(location.search).get('id');if(cms.products[requested]?.kind==='Фудбоксы')id=requested;}
  const p=cms.products[id],old=cms.originalProducts[id];if(!p||!old)continue;
  for(const node of card.querySelectorAll('text:not([data-control])')){
   const value=node.textContent.trim();let replacement;
   if(value===old.name&&p.name!==old.name)replacement=p.name;
   else if(p.price!==old.price&&/^\d[\d\s,.]*\s+Br$/i.test(value))replacement=Number(p.price).toLocaleString('ru-RU')+' Br';
   else if(p.weight&&/^\d+(?:[.,]\d+)?\s*г$/i.test(value))replacement=p.weight;
   else if(p.description&&/^(Багет,|Хлеб с хлебом|Канапе с клубникой|Состав уточняйте)/.test(value))replacement=p.description;
   if(replacement!==undefined){const spans=[...node.querySelectorAll('tspan')];if(spans.length){spans[0].textContent=replacement;spans.slice(1).forEach(x=>x.textContent='');for(const x of spans)x.removeAttribute('data-edit-text');}else node.textContent=replacement;}
  }
 }
 function visit(root){
  if(root.nodeType===3){rewriteText(root);return;}
  if(root.nodeType!==1)return;rewriteElement(root);
  const walker=document.createTreeWalker(root,NodeFilter.SHOW_ELEMENT|NodeFilter.SHOW_TEXT);let n;while(n=walker.nextNode()){if(n.nodeType===3)rewriteText(n);else rewriteElement(n);}
 }
 visit(document.body);
 const observer=new MutationObserver(records=>{observer.disconnect();for(const r of records){if(r.type==='characterData')rewriteText(r.target);else if(r.type==='childList')for(const n of r.addedNodes)visit(n);else if(r.type==='attributes')rewriteElement(r.target);}observer.observe(document.body,{subtree:true,childList:true,characterData:true,attributes:true,attributeFilter:['src','data-src','href','placeholder']});});
 observer.observe(document.body,{subtree:true,childList:true,characterData:true,attributes:true,attributeFilter:['src','data-src','href','placeholder']});
 fetch('cms-api.php?action=visit',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({page:svg.dataset.page}),keepalive:true}).catch(()=>{});
})();
