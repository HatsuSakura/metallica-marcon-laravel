<template>
    <div class="grid min-w-0 grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3">
        <label v-for="[key,label,type] in visibleFields" :key="key" class="form-control min-w-0" :for="type==='date'?`dp-input-${prefix}-${key}`:`${prefix}-${key}`">
            <span class="label">{{ label }}</span>
            <SearchableSelect v-if="references[type]" :input-id="`${prefix}-${key}`" :model-value="modelValue[key]" :options="options(type).map(row=>({value:row.id,label:row.company_name || (row.code?`${row.code} · ${row.description}`:row.name)}))" :disabled="disabled" placeholder="Cerca e seleziona · non indicato" @update:model-value="set(key,$event??'',type)" />
            <select v-else-if="type==='boolean'" :id="`${prefix}-${key}`" class="select select-bordered" :value="modelValue[key] ?? ''" :disabled="disabled" @change="set(key,$event.target.value,type)">
                <option value="">Non indicato</option><option value="true">Sì</option><option value="false">No</option>
            </select>
            <AppDateTimePicker v-else-if="type==='date'" :uid="`${prefix}-${key}`" :model-value="modelValue[key]" :disabled="disabled" @update:model-value="set(key,$event,'date')" />
            <input v-else :id="`${prefix}-${key}`" class="input input-bordered" :type="['number','integer'].includes(type)?'number':'text'" :min="['number','integer'].includes(type)?0:undefined" :step="type==='integer'?1:type==='number'?'any':undefined" :value="modelValue[key] ?? ''" :disabled="disabled" @input="set(key,$event.target.value,type)" />
            <span v-if="errors[key]" class="mt-1 text-sm text-error">{{ errors[key] }}</span>
        </label>
    </div>
</template>
<script setup>
import {computed} from 'vue'
import SearchableSelect from '@/Components/UI/SearchableSelect.vue'
import {formatServerDateTime} from '@/utils/serverDateTime'
import AppDateTimePicker from '@/Components/UI/AppDateTimePicker.vue'
const props=defineProps({modelValue:{type:Object,required:true},fields:Array,references:{type:Object,default:()=>({})},prefix:{type:String,required:true},disabled:Boolean,errors:{type:Object,default:()=>({})},customerId:[Number,String]})
const visibleFields=computed(()=>props.fields.filter(([key])=>{
 const row=props.modelValue
 if(['custom_l_cm','custom_w_cm','custom_h_cm'].includes(key) && Number(row.holder_id)!==1 && row[key]==null)return false
 if(['holder_id','holder_quantity'].includes(key) && row.is_bulk===true)return false
 if(key==='adr_hp' && !row.adr && !props.references.cer_codes?.find(c=>Number(c.id)===Number(row.cer_code_id))?.is_dangerous && !row[key])return false
 if(['adr_un_code','adr_lot_code','adr_volume','is_adr_total','has_adr_total_exemption','has_adr_partial_exemption'].includes(key) && !row.adr && !row[key])return false
 return true
}))
const emit=defineEmits(['update:modelValue'])
function set(key,v,type){let value=v===''?null:type==='boolean'?v==='true':['number','integer'].includes(type)||props.references[type]?Number(v):type==='date'?formatServerDateTime(v):v;emit('update:modelValue',{...props.modelValue,[key]:value})}
function options(type){return type==='sites'&&props.customerId?props.references.sites.filter(s=>Number(s.customer_id)===Number(props.customerId)):props.references[type]||[]}
</script>
