<script setup>
import { computed } from 'vue';

const props = defineProps({ status: { type: String, required: true } });

const styles = computed(() => ({
    queued: 'bg-slate-100 text-slate-600 ring-slate-200',
    processing: 'bg-amber-50 text-amber-700 ring-amber-200',
    succeeded: 'bg-emerald-50 text-emerald-700 ring-emerald-200',
    failed: 'bg-rose-50 text-rose-700 ring-rose-200',
}[props.status] ?? 'bg-slate-100 text-slate-600 ring-slate-200'));

const label = computed(() => ({
    queued: 'Queued',
    processing: 'Processing',
    succeeded: 'Succeeded',
    failed: 'Failed',
}[props.status] ?? props.status));

const pulsing = computed(() => ['queued', 'processing'].includes(props.status));
</script>

<template>
    <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold ring-1 ring-inset" :class="styles">
        <span class="size-1.5 rounded-full bg-current" :class="pulsing ? 'animate-pulse' : ''" />
        {{ label }}
    </span>
</template>
