import fs from 'node:fs/promises'
const debugOrigin=process.env.CHROME_DEBUG_ORIGIN||'http://127.0.0.1:9338'
const appOrigin=process.env.INTAKE_UI_ORIGIN||'http://127.0.0.1:8873'
const out=process.env.INTAKE_EVIDENCE_DIR||'/tmp/mm-intake-ui'
await fs.mkdir(out,{recursive:true})
let submitted=null
const target=(await(await fetch(debugOrigin+'/json/list')).json()).find(x=>x.type==='page')
const socket=new WebSocket(target.webSocketDebuggerUrl);await new Promise(r=>socket.addEventListener('open',r,{once:true}))
let id=0;const pending=new Map();const errors=[]
socket.addEventListener('message',e=>{const m=JSON.parse(e.data);if(m.id){const p=pending.get(m.id);pending.delete(m.id);m.error?p?.reject(m.error):p?.resolve(m.result)}else if(m.method==='Fetch.requestPaused'){submitted=JSON.parse(m.params.request.postData);send('Fetch.fulfillRequest',{requestId:m.params.requestId,responseCode:200,responseHeaders:[{name:'Content-Type',value:'application/json'},{name:'X-Inertia',value:'true'}],body:Buffer.from(JSON.stringify({...fixture,props:{...fixture.props,errors:{'items.0.cer_code_id':'Completa il CER prima di creare l’ordine.'}}})).toString('base64')}).catch(e=>errors.push(String(e)))}else if(m.method==='Runtime.exceptionThrown') errors.push(m.params.exceptionDetails.text+': '+m.params.exceptionDetails.exception?.description)})
const send=(method,params={})=>new Promise((resolve,reject)=>{const n=++id;pending.set(n,{resolve,reject});socket.send(JSON.stringify({id:n,method,params}))})
const evaluate=async expression=>(await send('Runtime.evaluate',{expression,returnByValue:true,awaitPromise:true})).result.value
await send('Runtime.enable');await send('Page.enable')
const results=[]
for(const page of ['Index','Draft','Submission','Create','Edit'])for(const [width,height,theme] of [[375,812,'lighttheme'],[768,1024,'darktheme'],[1440,1000,'lighttheme']]){
 await send('Emulation.setDeviceMetricsOverride',{width,height,deviceScaleFactor:1,mobile:width<500})
 await send('Emulation.setEmulatedMedia',{features:[{name:'prefers-reduced-motion',value:'reduce'}]})
 await send('Page.navigate',{url:`${appOrigin}/?page=${page}`});await new Promise(r=>setTimeout(r,500))
 await evaluate(`document.documentElement.dataset.theme='${theme}'`)
 const state=await evaluate(`({title:document.querySelector('h1')?.textContent,overflow:document.documentElement.scrollWidth>innerWidth,errors:window.errors,controls:document.querySelectorAll('input,select,button').length,unlabelled:[...document.querySelectorAll('input[id],select[id]')].filter(e=>!document.querySelector('label[for="'+e.id+'"]')&&!e.getAttribute('aria-label')).map(e=>e.id)})`)
 const screenshot=await send('Page.captureScreenshot',{format:'png',captureBeyondViewport:false});await fs.writeFile(`${out}/${page}-${width}.png`,Buffer.from(screenshot.data,'base64'))
 results.push({page,width,theme,...state})
}
let fixture=null
const draftChecks={}
await send('Page.navigate',{url:appOrigin+'/?page=Draft'});await new Promise(r=>setTimeout(r,500))
draftChecks.initial=await evaluate(`({urgent:document.querySelector('#is_urgent')?.checked,bulkRequired:document.querySelector('[name="items.0.is_bulk"]')?.classList.contains('order-required-missing'),bulkChecked:document.querySelector('[name="items.0.is_bulk"]')?.checked,weightRequired:document.querySelector('[name="items.0.weight_declared"]')?.classList.contains('order-required-missing'),adrRequired:document.querySelector('[name="items.0.adr"]')?.classList.contains('order-required-missing'),notesRequired:document.querySelector('[name="notes"]')?.classList.contains('order-required-missing'),fixedRequired:document.querySelector('[name="fixed_withdraw_at"]')?.closest('.order-required-missing')!==null})`)
draftChecks.checklistInitial=await evaluate(`({counter:document.querySelector('[data-checklist-counter]')?.textContent,optionalListed:['notes','fixed_withdraw_at','items.0.adr'].some(path=>[...document.querySelectorAll('[data-checklist-path]')].some(el=>el.dataset.checklistPath===path)),urgentComplete:document.querySelector('[data-checklist-path="is_urgent"]')?.dataset.checklistComplete})`)
await evaluate(`(()=>{const details=document.querySelector('[data-checklist-counter]').closest('details');if(!details.open)details.querySelector('summary').click();[...document.querySelectorAll('button')].find(x=>x.textContent.includes('Chiudi tutti')||x.textContent.includes('Chiudi tutto')).click();document.querySelector('[data-checklist-path="items.0.weight_declared"]').click()})()`)
await new Promise(r=>setTimeout(r,100))
draftChecks.checklistJump=await evaluate(`({focus:document.activeElement?.name,section:document.querySelector('#order-section-heading-4')?.getAttribute('aria-expanded'),otherSection:document.querySelector('#order-section-heading-0')?.getAttribute('aria-expanded'),highlight:!!document.querySelector('.form-field-highlight'),animation:document.querySelector('.form-field-highlight')?getComputedStyle(document.querySelector('.form-field-highlight')).animationName:null,top:document.activeElement?.getBoundingClientRect().top,height:innerHeight})`)
await evaluate(`(()=>{const x=document.querySelector('[name="items.0.weight_declared"]');x.value='0';x.dispatchEvent(new Event('input',{bubbles:true}))})()`);await new Promise(r=>setTimeout(r,100))
draftChecks.checklistCompletion=await evaluate(`({counter:document.querySelector('[data-checklist-counter]')?.textContent,weightComplete:document.querySelector('[data-checklist-path="items.0.weight_declared"]')?.dataset.checklistComplete,weightError:document.querySelector('[name="items.0.weight_declared"]')?.classList.contains('order-required-missing')})`)
await evaluate(`document.querySelector('[data-checklist-path="requested_at"]').click()`);await new Promise(r=>setTimeout(r,100))
draftChecks.checklistDate=await evaluate(`({focus:document.activeElement?.name,section:document.querySelector('#order-section-heading-0')?.getAttribute('aria-expanded')})`)
await evaluate(`document.querySelector('[data-checklist-path="customer_id"]').click()`);await new Promise(r=>setTimeout(r,100))
draftChecks.checklistCustomer=await evaluate(`({focus:document.activeElement?.id,tag:document.activeElement?.tagName})`)
await evaluate(`document.activeElement.dispatchEvent(new KeyboardEvent('keydown',{key:'Escape',bubbles:true}));document.querySelector('[data-checklist-path="is_urgent"]').click()`);await new Promise(r=>setTimeout(r,100))
draftChecks.checklistUrgency=await evaluate(`({focus:document.activeElement?.name,checked:document.querySelector('#is_urgent')?.checked})`)
await send('Emulation.setEmulatedMedia',{features:[{name:'prefers-reduced-motion',value:'no-preference'}]})
await evaluate(`document.querySelector('[data-checklist-path="items.0.weight_declared"]').click()`);await new Promise(r=>setTimeout(r,1100))
draftChecks.checklistMotion=await evaluate(`({focus:document.activeElement?.name,highlight:!!document.querySelector('.form-field-highlight'),animation:document.querySelector('.form-field-highlight')?getComputedStyle(document.querySelector('.form-field-highlight')).animationName:null})`)
const checklistScreenshot=await send('Page.captureScreenshot',{format:'png'});await fs.writeFile(out+'/Draft-checklist-1440.png',Buffer.from(checklistScreenshot.data,'base64'))
await new Promise(r=>setTimeout(r,2300))
draftChecks.checklistCleanup=await evaluate(`({highlight:!!document.querySelector('.form-field-highlight'),value:document.querySelector('[name="items.0.weight_declared"]')?.value})`)
await send('Emulation.setEmulatedMedia',{features:[{name:'prefers-reduced-motion',value:'reduce'}]})
await evaluate(`[...document.querySelectorAll('button')].find(x=>x.textContent.includes('Aggiungi materiale / CER')).click()`);await new Promise(r=>setTimeout(r,100))
await evaluate(`document.querySelector('[name="items.1.is_bulk"]')?.focus()`);await new Promise(r=>setTimeout(r,100))
draftChecks.afterAdd=await evaluate(`({quantity:document.querySelector('[name="items.1.holder_quantity"]')?.value,quantityRequired:document.querySelector('[name="items.1.holder_quantity"]')?.classList.contains('order-required-missing'),warehouse:document.querySelector('[name="items.1.warehouse_id"]')?.value})`)
await send('Page.navigate',{url:appOrigin+'/?page=Draft&scenario=adr'});await new Promise(r=>setTimeout(r,500))
draftChecks.adr=await evaluate(`({hpRequired:document.querySelector('[name="items.0.adr_hp"]')?.classList.contains('order-required-missing'),hpEnabled:!document.querySelector('[name="items.0.adr_hp"]')?.disabled,unRequired:document.querySelector('[name="items.0.adr_un_code"]')?.classList.contains('order-required-missing'),modeGroupRequired:document.querySelector('[name="items.0.is_adr_total"]')?.closest('fieldset')?.classList.contains('border-error'),individualFlagRequired:document.querySelector('[name="items.0.is_adr_total"]')?.classList.contains('order-required-missing')})`)
await evaluate(`document.querySelector('.order-material').scrollIntoView({block:'start'})`)
const adrScreenshot=await send('Page.captureScreenshot',{format:'png'});await fs.writeFile(out+'/Draft-adr-1440.png',Buffer.from(adrScreenshot.data,'base64'))
await evaluate(`(()=>{[...document.querySelectorAll('button')].find(x=>x.textContent.includes('Chiudi tutti')||x.textContent.includes('Chiudi tutto')).click();document.querySelector('[data-checklist-path="items.0.adr"]').click()})()`);await new Promise(r=>setTimeout(r,100))
draftChecks.checklistAdr=await evaluate(`({focus:document.activeElement?.name,groupHighlight:document.querySelector('[data-form-field="items.0.adr"]')?.classList.contains('form-field-highlight'),checked:document.querySelector('[name="items.0.is_adr_total"]')?.checked})`)
await evaluate(`document.querySelector('[name="items.0.is_adr_total"]').click()`);await new Promise(r=>setTimeout(r,100))
draftChecks.adrAfterSelection=await evaluate(`({checked:document.querySelector('[name="items.0.is_adr_total"]')?.checked,modeGroupRequired:document.querySelector('[name="items.0.is_adr_total"]')?.closest('fieldset')?.classList.contains('border-error')})`)
await send('Page.navigate',{url:appOrigin+'/?page=Submission'});await new Promise(r=>setTimeout(r,500))
const before=await evaluate(`({saveReview:[...document.querySelectorAll('button')].find(x=>x.textContent.includes('Salva review'))?.disabled,confirm:[...document.querySelectorAll('button')].find(x=>x.textContent.includes('Conferma decisioni'))?.disabled})`)
await evaluate(`(()=>{const s=document.querySelector('select');s.value='correct';s.dispatchEvent(new Event('change',{bubbles:true}))})()`)
await new Promise(r=>setTimeout(r,100))
await evaluate(`(()=>{const x=document.querySelector('input[type="number"]');if(x){x.value='1';x.dispatchEvent(new Event('input',{bubbles:true}))}})()`)
await new Promise(r=>setTimeout(r,100))
const after=await evaluate(`({warning:document.body.textContent.includes('La conferma eliminerà questa riga'),confirm:[...document.querySelectorAll('button')].find(x=>x.textContent.includes('Conferma decisioni'))?.disabled,summary:document.querySelector('[aria-live]')?.textContent,errors:window.errors})`)
await send('Page.navigate',{url:appOrigin+'/?page=Draft'});await new Promise(r=>setTimeout(r,500))
fixture=await evaluate('window.intakeFixturePage')
const saveInitially=await evaluate("[...document.querySelectorAll('button')].find(x=>x.textContent.includes('Salva bozza'))?.disabled")
await evaluate("(()=>{const x=document.querySelector('[id$=description]');x.value='Scarti confermati al telefono';x.dispatchEvent(new Event('input',{bubbles:true}))})()")
await new Promise(r=>setTimeout(r,100))
const saveAfterEdit=await evaluate("[...document.querySelectorAll('button')].find(x=>x.textContent.includes('Salva bozza'))?.disabled")
await send('Fetch.enable',{patterns:[{urlPattern:'*order-intake.drafts.save*',requestStage:'Request'}]})
await evaluate("[...document.querySelectorAll('button')].find(x=>x.textContent.includes('Crea ordine')).click()")
await new Promise(r=>setTimeout(r,500))
const validation=await evaluate("({shown:document.body.textContent.includes('Completa il CER prima di creare'),value:document.querySelector('[id$=description]')?.value,focusRole:document.activeElement?.getAttribute('role'),errors:window.errors})")
const draftInteraction={saveInitially,saveAfterEdit,submitted,validation}
const result={results,interaction:{before,after},draftInteraction,draftChecks,errors}
await fs.writeFile(out+'/results.json',JSON.stringify(result,null,2))
console.log(JSON.stringify(result,null,2));await send('Fetch.disable');socket.close()
if(!draftChecks.adr.hpRequired||!draftChecks.adr.hpEnabled||!draftChecks.adr.unRequired||!draftChecks.adr.modeGroupRequired||draftChecks.adr.individualFlagRequired||!draftChecks.adrAfterSelection.checked||draftChecks.adrAfterSelection.modeGroupRequired)process.exitCode=1
if(draftChecks.checklistInitial.optionalListed||draftChecks.checklistInitial.urgentComplete!=='true'||draftChecks.checklistJump.focus!=='items.0.weight_declared'||draftChecks.checklistJump.section!=='true'||draftChecks.checklistJump.otherSection!=='false'||!draftChecks.checklistJump.highlight||draftChecks.checklistJump.animation!=='none'||draftChecks.checklistCompletion.weightComplete!=='true'||draftChecks.checklistCompletion.weightError||draftChecks.checklistDate.focus!=='requested_at'||draftChecks.checklistCustomer.focus!=='draft-customer'||draftChecks.checklistUrgency.checked!==false||!draftChecks.checklistAdr.groupHighlight||draftChecks.checklistAdr.checked||draftChecks.checklistCleanup.highlight||draftChecks.checklistCleanup.value!=='0'||draftChecks.checklistMotion.animation!=='form-field-locator')process.exitCode=1
if(draftChecks.initial.urgent!==false||draftChecks.initial.bulkRequired||draftChecks.initial.bulkChecked!==false||!draftChecks.initial.weightRequired||draftChecks.initial.adrRequired||draftChecks.initial.notesRequired||draftChecks.initial.fixedRequired||draftChecks.afterAdd.quantity!==''||!draftChecks.afterAdd.quantityRequired)process.exitCode=1
if(errors.length||results.some(r=>r.overflow||r.errors?.length)||!saveInitially||saveAfterEdit||!submitted?.data?.items?.length||!validation.shown||validation.value!=='Scarti confermati al telefono')process.exitCode=1
