import test from 'node:test'
import assert from 'node:assert/strict'
import axios from 'axios'
import {isLoading,setupAxiosInterceptors} from '../../resources/js/Composables/useLoadingOverlay.js'

const tick=()=>new Promise(resolve=>setImmediate(resolve))
function clientWithPendingRequests(){
 const pending=[]
 const client=axios.create({adapter:config=>new Promise((resolve,reject)=>pending.push({
  resolve:()=>resolve({data:{version:1},status:200,statusText:'OK',headers:{},config}),
  reject:()=>reject(Object.assign(new Error('Offline'),{config})),
 }))})
 setupAxiosInterceptors(client)
 return {client,pending}
}

test('background polling never activates the global overlay, including failed polls',async()=>{
 const {client,pending}=clientWithPendingRequests()
 for(const fails of [false,true]){
  const request=client.get('/order-intake/submissions/1',{background:true})
  const result=request.catch(()=>null)
  await tick()
  assert.equal(isLoading.value,false)
  fails?pending.at(-1).reject():pending.at(-1).resolve()
  await result
  assert.equal(isLoading.value,false)
 }
})

test('background completion cannot hide an ongoing foreground operation',async()=>{
 const {client,pending}=clientWithPendingRequests()
 const save=client.put('/order-intake/drafts/1',{version:1})
 await tick()
 assert.equal(isLoading.value,true)
 const poll=client.get('/order-intake/drafts/1',{background:true})
 await tick()
 pending[1].resolve();await poll
 assert.equal(isLoading.value,true)
 pending[0].resolve();await save
 assert.equal(isLoading.value,false)
})

test('foreground loading ends while a background request remains pending',async()=>{
 const {client,pending}=clientWithPendingRequests()
 const poll=client.get('/order-intake/drafts/1',{background:true})
 await tick()
 const save=client.put('/order-intake/drafts/1',{version:1}).catch(()=>null)
 await tick()
 assert.equal(isLoading.value,true)
 pending[1].reject();await save
 assert.equal(isLoading.value,false)
 pending[0].resolve();await poll
 assert.equal(isLoading.value,false)
})
