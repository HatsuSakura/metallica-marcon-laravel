import test from 'node:test'
import assert from 'node:assert/strict'
import {createSSRApp,h} from 'vue'
import {renderToString} from '@vue/server-renderer'
import {loadVueComponent} from './support/loadVueComponent.mjs'
const Checklist=await loadVueComponent(new URL('../../resources/js/Components/Forms/RequiredFieldsChecklist.vue',import.meta.url))
const render=async entries=>renderToString(createSSRApp(Checklist,{targetId:'draft-form',groups:[{key:'header',label:'Dati ordine',entries}]}).component('font-awesome-icon',{render:()=>h('span')}))
test('checklist announces progress and links to fields without editable manual checkboxes',async()=>{
 const html=await render([{key:'customer',path:'customer_id',label:'Cliente',complete:true},{key:'site',path:'site_id',label:'Sede di carico',complete:false}])
 assert.match(html,/1 di 2 completati/)
 assert.match(html,/data-checklist-path="customer_id" data-checklist-complete="true"/)
 assert.match(html,/data-checklist-path="site_id" data-checklist-complete="false"/)
 assert.match(html,/text-success/)
 assert.match(html,/Da completare: Sede di carico. Vai al campo./)
 assert.doesNotMatch(html,/<input/)
 assert.match(html,/href="#draft-form"/)
})
test('completed checklist remains available for navigating back to a supplied field',async()=>{
 const html=await render([{key:'weight',path:'items.0.weight_declared',label:'Peso stimato (kg)',complete:true}])
 assert.match(html,/1 di 1 completati/)
 assert.match(html,/Completato: Peso stimato \(kg\). Vai al campo./)
})
