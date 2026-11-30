import test from 'node:test'
import assert from 'node:assert/strict'
import {readFile} from 'node:fs/promises'
import {orderDraftMissingFields,orderDraftRequiredFields} from '../../resources/js/utils/orderDraftRequirements.js'
const fixture=JSON.parse(await readFile(new URL('../Fixtures/order-draft-requirements.json',import.meta.url)))
for(const example of fixture.cases)test(example.name,()=>assert.deepEqual(orderDraftMissingFields(example.data,fixture.rules),example.missing))

test('checklist retains completed fields, including false and zero, without optional fields',()=>{
 const example=fixture.cases.find(c=>c.name==='zero weight and false flags are present values')
 const entries=orderDraftRequiredFields(example.data,fixture.rules)
 assert.equal(entries.find(e=>e.path==='is_urgent').complete,true)
 assert.equal(entries.find(e=>e.path==='items.0.weight_declared').complete,true)
 assert.equal(entries.find(e=>e.path==='items').complete,true)
 assert.ok(entries.every(e=>e.complete))
 assert.ok(!entries.some(e=>['notes','fixed_withdraw_at','items.0.adr'].includes(e.path)))
})
test('conditional checklist entries follow bulk, dangerous CER and ADR changes',()=>{
 const data=structuredClone(fixture.cases.find(c=>c.name==='zero weight and false flags are present values').data)
 data.items[0].adr=true
 let entries=orderDraftRequiredFields(data,fixture.rules)
 assert.equal(entries.find(e=>e.path==='items.0.adr').complete,false)
 data.items[0].is_adr_total=true
 assert.equal(orderDraftRequiredFields(data,fixture.rules).find(e=>e.path==='items.0.adr').complete,true)
 data.items[0].is_bulk=true
 entries=orderDraftRequiredFields(data,fixture.rules)
 assert.ok(!entries.some(e=>e.path==='items.0.holder_quantity'))
 assert.ok(entries.some(e=>e.path==='items.0.adr_hp'))
 data.items[0].adr=false
 assert.ok(!orderDraftRequiredFields(data,fixture.rules).some(e=>e.path==='items.0.adr'))
})
