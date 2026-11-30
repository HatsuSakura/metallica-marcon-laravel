<template>
    <AppPage :title="`Bozza #${draft.id}`">
        <template #back><AppAction :as="Link" :href="route('order-intake.index',{tab:'drafts'})"><font-awesome-icon :icon="['fas','arrow-left']" aria-hidden="true" />Bozze</AppAction></template>
        <template #actions><AppAction v-if="draft.order_id" :as="Link" :href="route('order.edit',draft.order_id)">Apri ordine #{{ draft.order_id }}</AppAction><SectionVisibilityActions :disabled="form.processing" @open-all="openAll" @close-all="closeAll" /></template>
        <p v-if="draft.order_id" class="alert alert-success">Bozza promossa. I dati correnti si trovano nell’ordine.</p>
        <div v-if="updated" class="alert alert-warning" role="status">Sono arrivate nuove informazioni. Le tue modifiche non sono state sovrascritte.<AppAction @click="reload">Rileggi dati</AppAction></div>
        <div class="grid min-w-0 items-start gap-4 xl:grid-cols-[minmax(0,3fr)_minmax(16rem,1fr)]">
            <form id="draft-order-form" ref="formElement" class="min-w-0 space-y-4" @submit.prevent="save(false)">
                <div v-if="Object.keys(form.errors).length" ref="errorSummary" role="alert" tabindex="-1" class="alert alert-error"><ul><li v-for="(message,key) in form.errors" :key="key">{{ message }}</li></ul></div>
                <p v-if="!draft.order_id" class="text-sm" aria-live="polite">{{ missing.length ? `${missing.length} dati obbligatori da completare, evidenziati in rosso.` : 'Dati obbligatori completati. Puoi creare l’ordine dopo averli verificati.' }} Puoi salvare la bozza incompleta.</p>
                <fieldset :disabled="form.processing || !!draft.order_id" class="min-w-0">
                    <OrderFormSections :form="form.content" :errors="editorErrors" :site="site" :user="user" :cer-list="references.cer_codes" :holders="references.holders" :warehouses="references.warehouses"
                        v-model:requested-at="requestedAtPicker" v-model:expected-withdraw-at="expectedAtPicker" v-model:fixed-withdraw-at="fixedAtPicker"
                        :has-fixed-withdraw-at="fixedEnabled" :orari-apertura="openingHours" partial :read-only="!!draft.order_id" :missing-fields="missing"
                        @toggle-fixed="toggleFixed" @register="registerSection" @unregister="unregisterSection"
                        @add-item="add('items')" @remove-item="form.content.items.splice($event,1)" @add-holder="add('holders')" @remove-holder="form.content.holders.splice($event,1)" @change-holder-id="changeHolder">
                        <template #site-picker>
                            <div class="mb-4 grid min-w-0 grid-cols-1 gap-3 md:grid-cols-2">
                                <label class="form-control min-w-0" for="draft-customer"><span class="label">Cliente</span><SearchableSelect data-form-field="customer_id" input-id="draft-customer" v-model="form.content.customer_id" :disabled="!!draft.order_id || form.processing" :options="references.customers.map(c=>({value:c.id,label:c.company_name}))" :class="requiredClass('customer_id')" :aria-invalid="missing.includes('customer_id')" /></label>
                                <label class="form-control min-w-0" for="draft-site"><span class="label">Sede di carico</span><SearchableSelect data-form-field="site_id" input-id="draft-site" v-model="form.content.site_id" :disabled="!!draft.order_id || form.processing || !form.content.customer_id" :options="siteOptions" :class="requiredClass('site_id')" :aria-invalid="missing.includes('site_id')" /></label>
                            </div>
                            <p v-if="siteLoading" class="text-sm" role="status">Caricamento dati della sede…</p><p v-if="siteError" class="text-sm text-error" role="alert">{{ siteError }}</p>
                        </template>
                    </OrderFormSections>
                    <div v-if="!draft.order_id" class="mt-4 flex flex-wrap justify-between gap-3"><AppAction type="submit" variant="success" class="btn-outline" :disabled="!form.isDirty || form.processing">Salva bozza</AppAction><AppAction variant="success" :disabled="form.processing" @click="save(true)"><font-awesome-icon :icon="['fas','check']" aria-hidden="true" />Crea ordine</AppAction></div>
                </fieldset>
            </form>
            <aside class="order-first min-w-0 space-y-4 xl:sticky xl:top-20 xl:order-last xl:max-h-[calc(100dvh-6rem)] xl:overflow-y-auto xl:p-1" aria-label="Supporto alla compilazione">
                <Sources :sources="draft.sources" />
                <RequiredFieldsChecklist v-if="requirements && !draft.order_id" :groups="checklistGroups" target-id="draft-order-form" @navigate="focusField" />
            </aside>
        </div>
    </AppPage>
</template>
<script setup>
import {ref,computed,watch,onBeforeUnmount,nextTick} from 'vue'
import {Link,useForm,router,usePage} from '@inertiajs/vue3'
import axios from 'axios'
import AppPage from '@/Components/UI/AppPage.vue'
import AppAction from '@/Components/UI/AppAction.vue'
import SearchableSelect from '@/Components/UI/SearchableSelect.vue'
import SectionVisibilityActions from '@/Components/UI/SectionVisibilityActions.vue'
import OrderFormSections from '@/Pages/Order/Components/OrderFormSections.vue'
import {useDisclosureSections} from '@/Composables/useDisclosureSections'
import {orderDraftRequiredFields} from '@/utils/orderDraftRequirements'
import {useFormFieldNavigation} from '@/Composables/useFormFieldNavigation'
import RequiredFieldsChecklist from '@/Components/Forms/RequiredFieldsChecklist.vue'
import {fieldLabel} from './fields'
import {parseServerDateTime,formatServerDateTime} from '@/utils/serverDateTime'
import {siteOpeningHours} from '@/utils/siteOpeningHours'
import Sources from './Sources.vue'
import {useIntakeUpdates} from './useIntakeUpdates'
const props=defineProps({draft:Object,references:Object,requirements:Object,selectedSite:Object})
const initial=()=>{const content=JSON.parse(JSON.stringify(props.draft.payload));return {...content,is_urgent:content.is_urgent??false,items:content.items.map(row=>({...row,is_bulk:row.is_bulk??false}))}}
const form=useForm({version:props.draft.version,content:initial()})
const errorSummary=ref(null)
const formElement=ref(null)
const {focusField}=useFormFieldNavigation(formElement)
const user=computed(()=>usePage().props.user)
const {registerSection,unregisterSection,openAll,closeAll}=useDisclosureSections()
const site=ref(props.selectedSite||null),siteLoading=ref(false),siteError=ref('')
const fixedEnabled=ref(!!form.content.fixed_withdraw_at)
const requiredEntries=computed(()=>{
 const entries=orderDraftRequiredFields(form.content,props.requirements)
 if(fixedEnabled.value && !entries.some(entry=>entry.path==='fixed_withdraw_at'))entries.push({path:'fixed_withdraw_at',complete:!!form.content.fixed_withdraw_at})
 return entries
})
const missing=computed(()=>requiredEntries.value.filter(entry=>!entry.complete).map(entry=>entry.path))
const checklistGroups=computed(()=>{
 const labels={requested_at:'Data richiesta',expected_withdraw_at:'Data presunta ritiro',fixed_withdraw_at:'Data e ora fisse',weight_declared:'Peso stimato (kg)',custom_l_cm:'Larghezza (cm)',custom_w_cm:'Profondità (cm)',custom_h_cm:'Altezza (cm)',filled_holders_count:'Pieni da ritirare',empty_holders_count:'Vuoti richiesti',total_holders_count:'Totale da consegnare'}
 const groups=new Map()
 for(const entry of requiredEntries.value){
  const [kind,index,field]=entry.path.split('.')
  const row=field?form.content[kind]?.[Number(index)]:null
  const key=row?`${kind}:${row.client_row_ref || row.id || index}`:'header'
  if(!groups.has(key)){
   const description=kind==='items'?row?.description:referencesHolder(row?.holder_id)
   const label=row?`${kind==='items'?'Materiale':'Contenitore'} ${Number(index)+1}${description?' · '+description.slice(0,80):''}`:'Dati ordine'
   groups.set(key,{key,label,entries:[]})
  }
  let label=entry.path==='items'?'Almeno un materiale o una consegna':field==='adr'?'Modalità ADR':labels[field||kind]||fieldLabel(field||kind)
  if(entry.complete && (kind==='is_urgent' || field==='is_bulk')){const value=field?row[field]:form.content[kind];label+=` · ${[true,1,'1'].includes(value)?'Sì':'No'}`}
  const targetPath=entry.path==='items' && !form.content.items.length && form.content.holders.length?'holders':entry.path
  groups.get(key).entries.push({...entry,key:`${key}:${field||kind}`,label,targetPath})
 }
 return [...groups.values()]
})
function referencesHolder(id){return props.references.holders.find(row=>Number(row.id)===Number(id))?.name}
const requiredClass=key=>!props.draft.order_id && missing.value.includes(key)?'order-required-missing':''
const editorErrors=computed(()=>Object.fromEntries(Object.entries(form.errors).map(([key,v])=>[key.replace(/^data\./,''),v])))
const siteOptions=computed(()=>props.references.sites.filter(s=>Number(s.customer_id)===Number(form.content.customer_id)).map(s=>({value:s.id,label:s.name})))
const openingHours=computed(()=>siteOpeningHours(site.value,form.content.expected_withdraw_at))
const datePicker=field=>computed({get:()=>parseServerDateTime(form.content[field]),set:value=>{form.content[field]=formatServerDateTime(value)}})
const requestedAtPicker=datePicker('requested_at')
const expectedAtPicker=datePicker('expected_withdraw_at')
const fixedAtPicker=computed({get:()=>parseServerDateTime(form.content.fixed_withdraw_at),set:value=>{form.content.fixed_withdraw_at=formatServerDateTime(value);if(value)form.content.expected_withdraw_at=form.content.fixed_withdraw_at}})
function toggleFixed(value){fixedEnabled.value=value;form.content.fixed_withdraw_at=value?(form.content.expected_withdraw_at||null):null}
let request,siteGeneration=0
watch(()=>form.content.customer_id,()=>{if(!props.references.sites.some(s=>Number(s.id)===Number(form.content.site_id)&&Number(s.customer_id)===Number(form.content.customer_id)))form.content.site_id=null})
watch(()=>form.content.site_id,async id=>{
 const generation=++siteGeneration;request?.abort();site.value=null;siteError.value='';siteLoading.value=!!id
 if(!id)return
 request=new AbortController()
 try{const response=await axios.get(route('order-intake.site-context',id),{background:true,signal:request.signal});if(generation===siteGeneration)site.value=response.data.site}
 catch(error){if(!axios.isCancel(error)&&generation===siteGeneration)siteError.value='Impossibile caricare i dati della sede. Selezionala nuovamente per riprovare.'}
 finally{if(generation===siteGeneration)siteLoading.value=false}
})
onBeforeUnmount(()=>{siteGeneration++;request?.abort()})
const updated=useIntakeUpdates(route('order-intake.drafts.show',props.draft.id),()=>({version:props.draft.version}))
function reload(){if(!form.isDirty || window.confirm('Rileggere i dati aggiornati? Le modifiche non salvate verranno abbandonate.'))router.visit(route('order-intake.drafts.show',props.draft.id),{preserveState:false})}
function add(key){form.content[key].push({client_row_ref:crypto.randomUUID(),...(key==='items'?{is_bulk:false,adr:null}: {})})}
function changeHolder({index,newId}){form.content.holders[index].holder_id=newId}
function save(promote){
 if(form.processing)return
 if(promote && fixedEnabled.value && !form.content.fixed_withdraw_at){form.setError('fixed_withdraw_at','Completa la data fissa o disattiva l’opzione.');nextTick(()=>errorSummary.value?.focus());return}
 form.transform(input=>({version:input.version,data:input.content,promote})).put(route('order-intake.drafts.save',props.draft.id),{preserveScroll:true,onError:async()=>{openAll();await nextTick();errorSummary.value?.focus()},onSuccess:()=>{form.defaults({version:props.draft.version,content:initial()});form.reset();site.value=props.selectedSite||null;fixedEnabled.value=!!form.content.fixed_withdraw_at;updated.value=false}})
}
</script>
