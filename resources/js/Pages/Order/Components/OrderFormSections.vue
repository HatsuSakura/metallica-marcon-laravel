<template>

        <div class="accordion-custom">


          <AccordionRow
            id="0"
            title="Dati ordine"
            :initialOpen=true
            @register="$emit('register',$event)" @unregister="$emit('unregister',$event)"
          >
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">

              <div class="flex min-w-0 items-center gap-2">
                <label for="dp-input-requested_at" class="shrink-0 text-sm font-semibold">Richiesta</label>
                <VueDatePicker class="min-w-0 flex-1" style="max-width: 14rem" uid="requested_at" name="requested_at" :aria-labels="{input:'Data richiesta'}" v-model="requestedAt" :disabled="readOnly" :class="requiredClass('requested_at')" format="dd/MM/yyyy, HH:mm"></VueDatePicker>
              </div>

              <div class="flex items-center ">
                <label class="text-sm font-semibold" for="is_urgent">Urgenza  &nbsp;</label>
                <input v-model="form.is_urgent" id="is_urgent" name="is_urgent" type="checkbox" class="toggle" />
              </div>

              <div class="flex items-center ">
                <span class="text-sm font-semibold">Commerciale: &nbsp;</span> {{ site ? (site.customer?.seller?.name || 'Non assegnato') : 'Da verificare'}}
              </div>

              <div class="flex items-center ">
                <span class="text-sm font-semibold">Logistica: &nbsp;</span> {{ user?.name }} {{ user?.surname }}
              </div>

            </div>
          </AccordionRow>

          <AccordionRow id="1" title="Cliente e sede" :initial-open="true" @register="$emit('register',$event)" @unregister="$emit('unregister',$event)"><slot name="site-picker" /><OrderSiteSummary v-if="site" :site="site" /><p v-else class="text-sm">Seleziona cliente e sede per consultarne i dati.</p></AccordionRow>

          <AccordionRow
            id="2"
            title="Informazioni per il ritiro"
            :initialOpen=true
            @register="$emit('register',$event)" @unregister="$emit('unregister',$event)"
          >
            <div>
                <div class="font-medium">Mezzi di sollevamento:</div>
                <SiteMezziDiSollevamento v-if="site" :site="site" />
            </div>

              <hr class="my-4"/>

              <div class="space-y-1"><h3 class="text-sm font-semibold">Note della sede</h3><p class="whitespace-pre-line break-words text-sm">{{ siteNotesText }}</p></div>
              <div class="mt-4">
                <div class="font-medium">Referenti Interni:</div>
                <SiteInternalContacts v-if="site" :contacts="site.internal_contacts || []" />
              </div>

              <div class="mt-4">

                <div class="font-medium">Verifica Data/Orari:</div>

                <div class="mt-2 grid grid-cols-1 gap-3 md:grid-cols-2">
                  <div class="min-w-0">
                    <label for="dp-input-expected_withdraw_at" class="label">Data presunta ritiro</label>
                    <VueDatePicker
                      uid="expected_withdraw_at" name="expected_withdraw_at"
                      v-model="expectedWithdrawAt" :class="requiredClass('expected_withdraw_at')"
                      format="dd/MM/yyyy, HH:mm"
                      auto-apply
                      :enableTimePicker="true"
                      :disabled="readOnly || hasFixedWithdrawAt"
                      @update:model-value="$emit('expected-changed')">
                    </VueDatePicker>
                    <div class="input-error" v-if="errors.expected_withdraw_at">
                      {{ errors.expected_withdraw_at }}
                    </div>
                  </div>

                  <div class="min-w-0">
                    <label for="orariApertura" class="label">Orari sede in data: </label>
                    <output id="orariApertura" class="block min-h-12 rounded-lg border border-base-300 px-3 py-2 text-sm">{{ orariApertura }}</output>
                  </div>
                </div>

                <div class="mt-4 grid min-w-0 grid-cols-1 items-start gap-3 md:grid-cols-2">
                    <div class="space-y-1"><label for="fixed_withdraw_toggle" class="flex min-h-12 w-fit items-center gap-2 text-sm font-semibold"><input id="fixed_withdraw_toggle" :checked="hasFixedWithdrawAt" type="checkbox" class="toggle toggle-primary" @change="$emit('toggle-fixed',$event.target.checked)" />Data fissa</label><p class="text-sm">Se attiva, la data presunta coincide con la data fissa.</p></div>
                    <div class="min-w-0"><label for="dp-input-fixed_withdraw_at" class="label">Data e ora fisse</label>
                    <VueDatePicker
                      uid="fixed_withdraw_at" name="fixed_withdraw_at"
                      v-model="fixedWithdrawAt" :class="requiredClass('fixed_withdraw_at')"
                      format="dd/MM/yyyy, HH:mm"
                      auto-apply
                      :enableTimePicker="true"
                      :disabled="readOnly || !hasFixedWithdrawAt"
                      @update:model-value="$emit('fixed-changed')"
                    /></div>
                </div>
                <div class="mt-1">
                  <div class="input-error" v-if="errors.fixed_withdraw_at">
                    {{ errors.fixed_withdraw_at }}
                  </div>
                </div>

              </div>
          </AccordionRow>


          <AccordionRow
            id="3"
            title="Note Ordine"
            :initialOpen=true
            @register="$emit('register',$event)" @unregister="$emit('unregister',$event)"
          >

          <div class="grid grid-cols-1 gap-3">
            <div class="min-w-0">
              <label for="order-notes" class="label">Annotazioni aggiuntive per il ritiro</label>
              <textarea
                v-model="form.notes" id="order-notes" name="notes" :aria-invalid="!!errors.notes"
                class="textarea textarea-bordered w-full"
                rows="4"
                placeholder="Inserisci eventuali note operative per l'ordine"
              />
              <div class="input-error" v-if="errors.notes">
                {{ errors.notes }}
              </div>
            </div>


          </div>

          </AccordionRow>

          <AccordionRow
            id="4"
            :title="materialTitle"
            :initialOpen=true
            @register="$emit('register',$event)" @unregister="$emit('unregister',$event)"
          >
            <p v-if="partial && missingFields.includes('items')" class="text-sm text-error">Aggiungi almeno un materiale o una consegna di contenitori.</p>
            <div v-for="group in groupedItems" :key="group.key" class="mb-4 border border-base-300 rounded-box">
              <div class="px-3 py-2 bg-base-200 rounded-box flex flex-wrap items-center gap-2">
                <div class="badge" :class="group.isUnassigned ? 'badge-warning' : 'badge-primary'">
                  {{ group.isUnassigned ? 'CER non selezionato' : `CER ${group.cerCode}` }}
                </div>
                <div class="font-medium">{{ group.groupLabel }}</div>
                <div class="text-xs opacity-70">({{ group.items.length }} item)</div>
              </div>

              <div class="p-2">
                <ItemRow
                  v-for="row in group.items"
                  :key="row.item.id ?? row.index"
                  v-model:item="form.items[row.index]"
                  :index="row.index"
                  :items="form.items"
                  :cerList="cerList"
                  :holders="holders"
                  :warehouses="warehouses"
                  :partial="partial" :read-only="readOnly" :missing-fields="rowMissing(row.index)"
                  @remove="$emit('remove-item',row.index)"
                />
              </div>
            </div>
              <button type="button" @click="$emit('add-item')" data-form-field="items" class="btn btn-primary btn-outline">
                <font-awesome-icon :icon="['fas', 'plus']" class="text-2xl"/>
                Aggiungi materiale / CER
              </button>

          </AccordionRow>


          <AccordionRow
            id="5"
            title="Contenitori da Ritirare/Consegnare"
            :initialOpen=true
            @register="$emit('register',$event)" @unregister="$emit('unregister',$event)"
          >

            <HolderRow
              v-for="(holder, index) in form.holders"
              :key="holder.holder_id ?? index"
              :index="index"
              :holder="holder"
              :holders="holders" :partial="partial" :missing-fields="holderMissing(index)"
              @change-holder-id="$emit('change-holder-id',$event)"
              @remove="$emit('remove-holder',index)"
            />

            <button type="button" @click="$emit('add-holder')" data-form-field="holders" class="btn btn-primary btn-outline">
              <font-awesome-icon :icon="['fas', 'plus']" class="text-2xl"/>
              Aggiungi contenitore
            </button>


          </AccordionRow>

        </div>

</template>
<script setup>
import {computed} from 'vue'
import VueDatePicker from '@/Components/UI/AppDateTimePicker.vue'
import OrderSiteSummary from '@/Components/Site/OrderSiteSummary.vue'
import SiteInternalContacts from '@/Components/SiteInternalContacts.vue'
import ItemRow from './ItemRow.vue'
import HolderRow from './HolderRow.vue'
import AccordionRow from './AccordionRow.vue'
import SiteMezziDiSollevamento from './SiteMezziDiSollevamento.vue'
import {groupOrderItems} from '@/utils/orderItemGroups'
const props=defineProps({form:{type:Object,required:true},errors:Object,site:Object,user:Object,cerList:{type:Array,default:()=>[]},holders:{type:Array,default:()=>[]},warehouses:{type:Array,default:()=>[]},hasFixedWithdrawAt:Boolean,orariApertura:String,partial:Boolean,readOnly:Boolean,missingFields:{type:Array,default:()=>[]}})
const errors=computed(()=>props.errors || props.form.errors || {})
const requestedAt=defineModel('requestedAt')
const expectedWithdrawAt=defineModel('expectedWithdrawAt')
const fixedWithdrawAt=defineModel('fixedWithdrawAt')
defineEmits(['register','unregister','expected-changed','fixed-changed','toggle-fixed','add-item','remove-item','add-holder','remove-holder','change-holder-id'])
const groupedItems=computed(()=>groupOrderItems(props.form.items,props.cerList))
const totalItemsWeight=computed(()=>props.form.items.reduce((sum,row)=>sum+(Number(row.weight_declared)||0),0))
const materialTitle=computed(()=>props.form.items.some(row=>row.weight_declared==null || row.weight_declared==='')?'Materiali · Peso da completare':`Materiali · ${totalItemsWeight.value} kg (${totalItemsWeight.value/1000} t)`)
const siteNotesText=computed(()=>props.site ? (props.site.notes?.trim() || 'Nessuna nota particolare per questa sede') : 'Seleziona una sede per consultare le note.')
const requiredClass=field=>props.partial && props.missingFields.includes(field)?'order-required-missing':''
const rowMissing=index=>props.missingFields.filter(f=>f.startsWith(`items.${index}.`)).map(f=>f.slice(`items.${index}.`.length))
const holderMissing=index=>props.missingFields.filter(f=>f.startsWith(`holders.${index}.`)).map(f=>f.slice(`holders.${index}.`.length))
</script>
<style>
.order-required-missing.input, .order-required-missing.select, .order-required-missing.toggle,
.order-required-missing .vs__dropdown-toggle, .order-required-missing .dp__input {
    border-color: oklch(var(--er)); outline: 1px solid oklch(var(--er)); outline-offset: 0;
}
</style>
