/** Mandatory address completion for the authenticated student WEB workspace. */
export async function mountAddress(root,{get,post,onComplete,onExit,change=false}){
 const esc=v=>String(v??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
 const [districts,previous]=await Promise.all([get('/gsm/districts'),get('/auth/address')]);
 const current=previous.address||null;
 const formatOptions=(rows,placeholder)=>'<option value="">'+esc(placeholder)+'</option>'+rows.map(x=>`<option value="${Number(x.id)}">${esc(x.name)}</option>`).join('');
 root.innerHTML=`<div class="vx-address-block"><div class="vx-address-card"><img src="./assets/approved/vertexexam-official-logo.png" width="180" alt="Vertex Exam"><h1>${change?'Address Change Request':'अपना पता पूरा करें'}</h1><p>${change?'Address बदलने के लिए Admin approval जरूरी है। तब तक पुराना verified address प्रभावी रहेगा।':'Student Dashboard, Mock Tests और Practice का उपयोग शुरू करने से पहले अपना Address भरना अनिवार्य है। अधूरा होने पर हर Login पर यही Window खुलेगी।'}</p>${change&&current?`<div class="vx-address-current"><strong>मौजूदा Address (Approval तक लागू रहेगा)</strong><span>${esc(current.area==='haryana_village'?'Haryana · Village':current.area==='haryana_urban'?'Haryana · City':'Other State')} ${esc(current.city||current.other_state||'')}</span></div>`:''}${change&&previous.change_pending?'<div class="vx-address-pending" role="status">आपका पहले भेजा गया Address Change Request Admin review में है। नया request अभी नहीं भेज सकते।</div>':''}<form id="address-form" class="vx-address-form"><label>State / Area Type *<select name="area" id="addrArea" required><option value="haryana_village">Haryana — Village</option><option value="haryana_urban">Haryana — City / Town / Sector</option><option value="other">Other State</option></select></label><div id="addrHaryana" class="vx-address-grid"><label>District *<input id="searchDistrict" type="search" placeholder="Search District" aria-label="Filter District list"><select name="district_id" id="addrDistrict" required>${formatOptions(districts,'जिला चुनें')}</select></label><label id="addrBlockWrap">Block *<input type="search" id="searchBlock" placeholder="Search Block" aria-label="Filter Block list"><select name="block_id" id="addrBlock" required disabled><option value="">पहले जिला चुनें</option></select></label><label id="addrVillageWrap">Village / Panchayat Group *<input type="search" id="searchVillage" placeholder="Search Village" aria-label="Filter Village list"><select name="village_group_id" id="addrVillage" required disabled><option value="">पहले Block चुनें</option></select></label><label id="addrCityWrap" hidden>City / Town *<input name="city" type="text" maxlength="160" placeholder="City / Town" disabled></label><label id="addrSectorWrap" hidden>Sector / Colony / Ward <input name="sector" type="text" maxlength="160" placeholder="If applicable" disabled></label></div><div id="addrOther" class="vx-address-grid" hidden><label>State Name *<input name="other_state" maxlength="120" placeholder="State name" disabled></label><label>District Name *<input name="other_district" maxlength="120" placeholder="District name" disabled></label></div>${change?'<label>Address बदलने का कारण *<textarea name="reason" required minlength="5" maxlength="500" placeholder="पता बदलने का कारण लिखें"></textarea></label>':''}<div class="vx-address-actions"><button type="submit" class="vx-address-save">${change?'Request Admin Approval':'Save Address & Continue'}</button><button type="button" id="addressExit" class="vx-address-exit">${change?'Back to Profile':'Logout'}</button></div><div id="addressNote" role="status" aria-live="polite"></div></form><small>गलत गाँव चुनने से Sponsored Premium नहीं मिलेगा। GSM Premium के लिए verification और सक्रिय गाँव की coverage जरूरी है।</small></div></div>`;
 const $=id=>root.querySelector('#'+id);
 let blocks=[],villages=[],blockFetch=0,villageFetch=0;
 const updateOptions=(sel,items,label)=>{
   const chosen=sel.value;
   sel.innerHTML=formatOptions(items,label);
   if(items.some(row=>String(row.id)===chosen))sel.value=chosen;
   sel.disabled=items.length===0;
 };
 $('addrArea').value=current?.area||'haryana_village';
 function areaChange(){const v=$('addrArea').value;const rural=v==='haryana_village',urban=v==='haryana_urban',other=v==='other';$('addrHaryana').hidden=other;$('addrOther').hidden=!other;
  $('addrDistrict').disabled=other;$('addrDistrict').required=!other;
  for(const id of ['addrBlockWrap','addrVillageWrap'])$(id).hidden=!rural;
  $('addrCityWrap').hidden=!urban;$('addrSectorWrap').hidden=!urban;
  $('addrBlock').required=rural;$('addrBlock').disabled=!rural||blocks.length===0;
  $('addrVillage').required=rural;$('addrVillage').disabled=!rural||villages.length===0;
  for(const name of ['city','other_state','other_district']){const field=root.querySelector(`[name="${name}"]`);field.disabled=name==='city'?!urban:!other;field.required=name==='city'?urban:other;}
  root.querySelector('[name=sector]').disabled=!urban;
 }
 $('addrArea').addEventListener('change',areaChange);
 const refreshBlock=async()=>{
  const request=++blockFetch;villageFetch++;
  blocks=[];villages=[];updateOptions($('addrBlock'),blocks,'ब्लॉक चुनें');updateOptions($('addrVillage'),villages,'गाँव चुनें');
  const selectedDistrict=$('addrDistrict').value;if(!selectedDistrict)return;
  const fetched=await get('/gsm/blocks?district_id='+encodeURIComponent(selectedDistrict));
  if(request!==blockFetch||$('addrDistrict').value!==selectedDistrict)return;
  blocks=Array.isArray(fetched)?fetched:[];updateOptions($('addrBlock'),blocks,'ब्लॉक चुनें');
 };
 const refreshVillage=async()=>{
  const request=++villageFetch;villages=[];updateOptions($('addrVillage'),villages,'गाँव चुनें');
  const selectedBlock=$('addrBlock').value;if(!selectedBlock)return;
  const fetched=await get('/gsm/villages?block_id='+encodeURIComponent(selectedBlock));
  if(request!==villageFetch||$('addrBlock').value!==selectedBlock)return;
  villages=Array.isArray(fetched)?fetched:[];updateOptions($('addrVillage'),villages,'गाँव चुनें');
 };
 $('addrDistrict').addEventListener('change',()=>{
  $('searchBlock').value='';$('searchVillage').value='';
  refreshBlock().catch(e=>$('addressNote').textContent=e.message);
 });
 $('addrBlock').addEventListener('change',()=>{
  $('searchVillage').value='';
  refreshVillage().catch(e=>$('addressNote').textContent=e.message);
 });
 for(const [input,select,items] of [['searchDistrict','addrDistrict',()=>districts],['searchBlock','addrBlock',()=>blocks],['searchVillage','addrVillage',()=>villages]]){
  $(input).addEventListener('input',()=>{
   const sel=$(select),old=sel.value;
   const q=$(input).value.trim().toLocaleLowerCase();
   updateOptions(sel,items().filter(x=>x.name.toLocaleLowerCase().includes(q)),'Search results');
   if([...sel.options].some(x=>x.value===old))sel.value=old;
   if(sel.value!==old)sel.dispatchEvent(new Event('change',{bubbles:true}));
  });
 }
 if(current){$('addrDistrict').value=current.district_id||'';if(current.district_id){await refreshBlock();$('addrBlock').value=current.block_id||'';if(current.block_id){await refreshVillage();$('addrVillage').value=current.village_group_id||'';}}for(const key of ['city','sector','other_state','other_district']){const input=root.querySelector(`[name="${key}"]`);if(input)input.value=current[key]||'';}}
 areaChange();
 if(change&&previous.change_pending){
    const save=root.querySelector('.vx-address-save');save.disabled=true;save.textContent='Request Pending Admin Approval';
    $('addressNote').textContent='Your current address stays active until the pending request is reviewed.';
 }
 $('addressExit').addEventListener('click',onExit);
 $('address-form').addEventListener('submit',async event=>{event.preventDefault();const btn=root.querySelector('.vx-address-save');btn.disabled=true;try{const values=Object.fromEntries(new FormData(event.target));const area=values.area;const body={area};if(area==='haryana_village'){body.district_id=Number(values.district_id);body.block_id=Number(values.block_id);body.village_group_id=Number(values.village_group_id);if(!body.village_group_id)throw Error('Village चुनें।');}
 else if(area==='haryana_urban'){body.district_id=Number(values.district_id);body.city=values.city;body.sector=values.sector||'';}
 else {body.other_state=values.other_state;body.other_district=values.other_district;}
 if(change){if(previous.change_pending)throw Error('Admin review is already pending.');body.reason=values.reason;}const result=await post('/auth/address',body);$('addressNote').textContent=change?'Address change request pending Admin approval.':'Address saved. Opening Student Dashboard…';await onComplete(result);
 }catch(err){$('addressNote').textContent=err.message||'Address could not be saved.';}finally{btn.disabled=false;}});
}
