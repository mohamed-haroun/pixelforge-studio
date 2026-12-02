<script setup>
import { computed } from 'vue';

const props = defineProps({ status: { type: String, required: true } });

const styles = computed(() => ({
    queued: 'bg-slate-100 text-ink-700',
    processing: 'bg-amber-50 text-amber-700',
    succeeded: 'bg-emerald-50 text-emerald-700',
    failed: 'bg-rose-50 text-rose-700',
}[props.status] ?? 'bg-slate-100 text-ink-700'));

const label = computed(() => ({
    queued: 'Queued',
    processing: 'Processing',
    succeeded: 'Succeeded',
    failed: 'Failed',
}[props.status] ?? props.status));

const pulsing = computed(() => ['queued', 'processing'].includes(props.status));
</script>

<template>
    <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-[11px] font-semibold" :class="styles">
        <span class="size-1.5 rounded-full bg-current" :class="pulsing ? 'animate-pulse' : ''" />
        {{ label }}
    </span>
</template>
