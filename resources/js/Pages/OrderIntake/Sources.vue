<template>
    <details class="rounded-xl border border-base-300 p-3" :open="open" @toggle="open=$event.target.open">
        <summary class="cursor-pointer py-1 font-semibold">Fonti e contesto ({{ sources.length }})</summary>
        <div v-for="(source,i) in sources" :key="i" class="mt-3 space-y-1 break-words text-sm">
            <p class="font-medium">{{ source.source_reference }}</p>
            <p v-if="source.source_received_at">Ricevuto il {{ sourceDate(source.source_received_at) }}</p>
            <blockquote v-for="(entry,j) in source.evidence || []" :key="j" class="border-l border-base-300 pl-3">{{ entry.text || entry.reference }}</blockquote>
        </div>
        <p v-if="!sources.length" class="text-sm">Nessuna fonte disponibile.</p>
    </details>
</template>
<script setup>
import {ref} from 'vue'
defineProps({sources:{type:Array,default:()=>[]}})
const sourceDate=value=>{const date=new Date(value);return Number.isNaN(date.getTime())?'Data non disponibile':new Intl.DateTimeFormat('it-IT',{dateStyle:'short',timeStyle:'short',timeZone:'Europe/Rome'}).format(date)}
const open=ref(typeof window!=='undefined' && window.matchMedia('(min-width: 1280px)').matches)
</script>
