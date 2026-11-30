<template>
    <AppPage :title="`Integrazione #${submission.id}`">
        <template #back><AppAction :as="Link" :href="route('order-intake.index',{tab:'submissions'})"><font-awesome-icon :icon="['fas','arrow-left']" aria-hidden="true" />Integrazioni</AppAction></template>
        <template #actions><AppAction v-if="current" :as="Link" :href="route('order.edit',submission.order_id)">Ordine {{ current.legacy_code || `#${submission.order_id}` }}</AppAction></template>
        <p v-if="submission.status!=='pending'" class="alert alert-success">Integrazione gestita. Le decisioni rimangono consultabili.</p>
        <p v-if="updated" class="alert alert-warning" role="status">Sono arrivate nuove informazioni. Le tue scelte non sono state modificate.<AppAction @click="reload">Rileggi confronto</AppAction></p>
        <p v-if="!current" class="alert alert-warning">Ordine non disponibile: puoi rifiutare le proposte senza modificarlo.</p>
        <div class="grid min-w-0 items-start gap-4 xl:grid-cols-[minmax(0,2fr)_minmax(18rem,1fr)]">
            <form class="min-w-0 space-y-4" @submit.prevent="save(false)">
                <div v-if="Object.keys(form.errors).length" ref="errorSummary" role="alert" tabindex="-1" class="alert alert-error"><ul><li v-for="(message,key) in form.errors" :key="key">{{ message }}</li></ul></div>
                <p v-if="stale" class="alert alert-warning">La proposta parte da una versione precedente. Confronta ogni variazione con i valori correnti prima di confermare.</p>
                <article v-for="group in submission.groups" :key="group.id" class="space-y-3 rounded-xl border border-base-300 p-3">
                    <div class="flex flex-wrap items-center justify-between gap-2"><h2 class="font-semibold">{{ group.changes.length>1?'Variazioni collegate · decisione indivisibile':'Variazione proposta' }}</h2><span v-if="group.status!=='pending'" class="badge badge-neutral">{{ group.status==='accepted'?'Accettata':'Rifiutata' }}</span></div>
                    <section v-for="change in effectiveChanges(group)" :key="change.id" class="space-y-2">
                        <h3 class="font-semibold">{{ operationLabel(change.operation) }}<template v-if="rowLabel(change)"> · {{ rowLabel(change) }}</template></h3>
                        <p v-if="change.evidence?.text" class="text-sm">«{{ change.evidence.text }}»</p>
                        <dl v-for="(value,key) in change.values" :key="key" class="grid grid-cols-1 gap-1 text-sm sm:grid-cols-3 sm:gap-3">
                            <dt class="font-medium">{{ fieldLabel(key) }}</dt><dd>Corrente: {{ valueLabel(key,currentValue(change,key),references) }}<span v-if="stale" class="block">Alla base: {{ valueLabel(key,change.base?.[key],references) }}</span></dd><dd>Proposto: {{ valueLabel(key,value,references) }}</dd>
                        </dl>
                        <p v-if="removes(change,group)" class="rounded-lg bg-warning p-2 text-sm text-warning-content">La conferma eliminerà questa riga. Riduzione a zero e rimozione costituiscono un’unica decisione.</p>
                        <div v-if="form.decisions[group.id]?.decision==='correct' && !change.operation.startsWith('remove_') && change.operation!=='confirm_current'">
                            <Fields v-model="form.decisions[group.id].values[change.id]" :fields="correctionFields(change)" :references="references" :prefix="`correction-${change.id}`" :disabled="form.processing" />
                        </div>
                    </section>
                    <label v-if="group.status==='pending'" class="form-control"><span class="label">Decisione sul gruppo</span><select v-model="form.decisions[group.id].decision" class="select select-bordered" :disabled="form.processing" @change="prepare(group)"><option value="pending">Lascia pendente</option><option value="accept">Accetta</option><option value="correct" :disabled="group.changes.every(c=>c.operation.startsWith('remove_') || c.operation==='confirm_current')">Correggi e accetta</option><option value="reject">Rifiuta</option></select></label>
                </article>
                <template v-if="submission.status==='pending'">
                    <p class="font-semibold" aria-live="polite">{{ summary.accept }} variazioni da applicare · {{ summary.reject }} rifiutate · {{ summary.pending }} ancora pendenti</p>
                    <label v-if="stale" class="flex items-start gap-2 text-sm"><input v-model="form.reconciled" type="checkbox" class="checkbox checkbox-warning" /><span>Ho confrontato la proposta con l’ordine corrente e riconciliato le variazioni selezionate.</span></label>
                    <div class="flex flex-wrap justify-between gap-3"><AppAction variant="success" class="btn-outline" :disabled="form.processing || !form.isDirty" @click="save(true)">Salva review</AppAction><AppAction type="submit" variant="success" :disabled="form.processing || (!summary.accept && !summary.reject)">Conferma decisioni</AppAction></div>
                </template>
            </form>
            <Sources :sources="submission.sources" class="order-first xl:order-last" />
        </div>
    </AppPage>
</template>
<script setup>
import {computed,ref,nextTick} from 'vue'
import {Link,useForm,router} from '@inertiajs/vue3'
import AppPage from '@/Components/UI/AppPage.vue'
import AppAction from '@/Components/UI/AppAction.vue'
import Fields from './Fields.vue'
import Sources from './Sources.vue'
import {headerFields,itemFields,holderFields,fieldLabel,valueLabel} from './fields'
import {useIntakeUpdates} from './useIntakeUpdates'
const props=defineProps({submission:Object,current:Object,references:Object,latestSubmissionId:Number})
const decisions=()=>Object.fromEntries(props.submission.groups.filter(g=>g.status==='pending').map(g=>[g.id,props.submission.review?.[g.id] || {decision:'pending',values:{}}]))
const form=useForm({version:props.submission.version,current_order_version:props.current?.version||'',decisions:decisions(),reconciled:false,save_only:false})
const errorSummary=ref(null)
const updated=useIntakeUpdates(route('order-intake.submissions.show',props.submission.id),()=>({version:props.submission.version,orderVersion:props.current?.version??null,latestSubmissionId:props.latestSubmissionId}))
const stale=computed(()=>props.current && props.current.version!==props.submission.base_version)
const summary=computed(()=>{const s={accept:0,reject:0,pending:0};for(const g of props.submission.groups.filter(g=>g.status==='pending')){const d=form.decisions[g.id]?.decision||'pending';s[d==='reject'?'reject':d==='pending'?'pending':'accept']+=g.changes.length}return s})
const operationLabel=op=>({update_order:'Aggiorna ordine',add_item:'Aggiungi materiale',update_item:'Aggiorna materiale',remove_item:'Rimuovi materiale',add_holder:'Aggiungi contenitori',update_holder:'Aggiorna contenitori',remove_holder:'Rimuovi contenitori',confirm_current:'Conferma dati'}[op]||op)
function row(change){return change.operation==='update_order'?props.current:(change.operation.includes('holder')?props.current?.holders:props.current?.items)?.find(r=>Number(r.id)===Number(change.target?.order_item_id||change.target?.order_holder_id))}
const rowLabel=change=>row(change)?.description || (change.target?.order_item_id?`Riga #${change.target.order_item_id}`:'')
const currentValue=(change,key)=>row(change)?.[key]
const effectiveChanges=g=>g.decision?.changes || g.changes
const removes=(change,g)=>{const values=form.decisions[g.id]?.decision==='correct'?form.decisions[g.id].values[change.id]:change.values;return change.operation.startsWith('remove_')||(change.operation==='update_item'&&values?.holder_quantity===0)}
function correctionFields(c){const fields=c.operation==='update_order'?headerFields:c.operation.includes('holder')?holderFields:itemFields;return c.operation.startsWith('add_')?fields:fields.filter(f=>Object.hasOwn(c.values,f[0]))}
function prepare(group){if(form.decisions[group.id].decision==='correct')for(const c of group.changes)form.decisions[group.id].values[c.id]??=JSON.parse(JSON.stringify(c.values))}
function reload(){if(!form.isDirty || window.confirm('Rileggere il confronto aggiornato? Le scelte non salvate verranno abbandonate.'))router.visit(route('order-intake.submissions.show',props.submission.id),{preserveState:false})}
function save(only){if(form.processing)return;form.save_only=only;form.put(route('order-intake.submissions.decide',props.submission.id),{preserveScroll:true,onError:async()=>{await nextTick();errorSummary.value?.focus()},onSuccess:()=>{form.defaults({version:props.submission.version,current_order_version:props.current?.version||'',decisions:decisions(),reconciled:false,save_only:false});form.reset();updated.value=false}})}
</script>
