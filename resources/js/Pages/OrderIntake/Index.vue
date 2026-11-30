<template>
    <AppPage title="Richieste da AI">
        <template #back><AppAction :as="Link" :href="route('dashboard')"><font-awesome-icon :icon="['fas','arrow-left']" aria-hidden="true" />Dashboard</AppAction></template>
        <div role="tablist" aria-label="Tipologia richieste" class="tabs tabs-lifted">
            <Link v-for="tab in tabs" :key="tab.id" :href="route('order-intake.index',{...filters,tab:tab.id,page:1})" role="tab" class="tab" :class="{'tab-active':active===tab.id}" :aria-selected="active===tab.id">{{ tab.label }} ({{ counts[tab.id] }})</Link>
        </div>
        <form class="flex flex-wrap items-end gap-3" @submit.prevent="filter">
            <label class="form-control flex-1"><span class="label">Filtra per cliente</span><input v-model="form.search" class="input input-bordered" type="search" /></label>
            <label class="form-control"><span class="label">Stato</span><select v-model="form.status" class="select select-bordered"><option value="pending">Da gestire</option><option value="handled">Gestite</option><option value="all">Tutte</option></select></label>
            <label class="form-control"><span class="label">Dal</span><input v-model="form.from" class="input input-bordered" type="date" /></label>
            <label class="form-control"><span class="label">Al</span><input v-model="form.to" class="input input-bordered" type="date" :min="form.from || undefined" /></label>
            <AppAction type="submit" variant="success" class="btn-outline">Filtra</AppAction>
            <AppAction variant="warning" class="btn-outline" @click="reset">Azzera</AppAction>
        </form>
        <p v-for="(error,key) in page.props.errors" :key="key" role="alert" class="text-sm text-error">{{ error }}</p>
        <p class="text-sm">{{ records.total }} richieste · {{ records.current_page }} / {{ records.last_page }}</p>
        <div v-if="records.data.length" class="divide-y divide-base-300 rounded-xl border border-base-300">
            <article v-for="record in records.data" :key="record.id" class="flex flex-wrap items-center justify-between gap-3 p-3">
                <div class="min-w-0 flex-1"><h2 class="break-words font-semibold">{{ record.customer || 'Cliente da identificare' }}</h2><p class="text-sm">{{ active==='drafts'?'Bozza':'Integrazione' }} #{{ record.id }}<template v-if="record.order_id"> · Ordine #{{ record.order_id }}</template> · {{ date(record.updated_at) }}</p></div>
                <span class="badge" :class="record.status!=='pending'?'badge-success':record.missing?'badge-warning':'badge-info'">{{ record.status!=='pending'?'Gestita':record.missing?`${record.missing} dati da completare`:active==='drafts'?'Pronta da verificare':'Da esaminare' }}</span>
                <AppAction :as="Link" :href="route(active==='drafts'?'order-intake.drafts.show':'order-intake.submissions.show',record.id)" variant="function" :aria-label="`Apri richiesta ${record.id}`">Apri</AppAction>
            </article>
        </div>
        <EmptyState v-else>Nessuna richiesta corrisponde ai filtri.</EmptyState>
        <Pagination :links="records.links" />
    </AppPage>
</template>
<script setup>
import {computed,reactive} from 'vue'
import {Link,router,usePage} from '@inertiajs/vue3'
import AppPage from '@/Components/UI/AppPage.vue'
import AppAction from '@/Components/UI/AppAction.vue'
import EmptyState from '@/Components/UI/EmptyState.vue'
import Pagination from '@/Components/UI/Pagination.vue'
const props=defineProps({records:Object,filters:Object,counts:Object})
const page=usePage();const tabs=[{id:'drafts',label:'Bozze'},{id:'submissions',label:'Integrazioni'}]
const active=computed(()=>props.filters.tab||'drafts')
const form=reactive({search:props.filters.search||'',status:props.filters.status||'pending',from:props.filters.from||'',to:props.filters.to||''})
const filter=()=>router.get(route('order-intake.index'),{...form,tab:active.value},{preserveState:true})
function reset(){Object.assign(form,{search:'',status:'pending',from:'',to:''});filter()}
const date=value=>new Date(value).toLocaleString('it-IT')
</script>
