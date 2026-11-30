<template>
    <details class="rounded-xl border border-base-300 bg-base-100 p-3" :open="open" @toggle="open=$event.target.open">
        <summary class="cursor-pointer space-y-1 py-1"><span class="font-semibold">Dati obbligatori</span><span class="block text-sm" role="status" aria-live="polite" aria-atomic="true" data-checklist-counter>{{ completed }} di {{ total }} completati</span></summary>
        <p class="mt-2 text-sm">Seleziona una voce per raggiungere il campo. Le spunte si aggiornano automaticamente.</p>
        <section v-for="group in groups" :key="group.key" class="mt-3 min-w-0">
            <h2 class="break-words text-sm font-semibold">{{ group.label }}</h2>
            <ul class="mt-1">
                <li v-for="entry in group.entries" :key="entry.key">
                    <a :href="`#${targetId}`" :data-checklist-path="entry.path" :data-checklist-complete="entry.complete" :aria-label="`${entry.complete?'Completato':'Da completare'}: ${entry.label}. Vai al campo.`" class="flex min-h-12 items-center gap-2 rounded-lg px-2 py-2 text-sm underline-offset-2 hover:bg-base-200 hover:underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-primary" @click.prevent="$emit('navigate',entry.targetPath||entry.path)">
                        <font-awesome-icon :icon="entry.complete?['fas','square-check']:['far','square']" class="h-5 w-5 shrink-0" :class="entry.complete?'text-success':'text-base-content'" aria-hidden="true" />
                        <span class="min-w-0 break-words">{{ entry.label }}</span>
                    </a>
                </li>
            </ul>
        </section>
    </details>
</template>
<script setup>
import {computed,ref} from 'vue'
const props=defineProps({groups:{type:Array,default:()=>[]},targetId:{type:String,required:true}})
defineEmits(['navigate'])
const open=ref(typeof window!=='undefined' && window.matchMedia('(min-width: 1280px)').matches)
const entries=computed(()=>props.groups.flatMap(group=>group.entries))
const total=computed(()=>entries.value.length)
const completed=computed(()=>entries.value.filter(entry=>entry.complete).length)
</script>
