<script setup>
import { Head, useForm } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';
import Pagination from '../../Components/Pagination.vue';

const props = defineProps({
    balance: { type: String, required: true },
    entries: { type: Object, required: true },
    presets: { type: Array, required: true },
});

const form = useForm({ amount: props.presets[0] });

function buy() {
    form.post('/billing', { preserveScroll: true });
}
</script>

<template>
    <Head title="Billing" />

    <AppLayout>
        <div class="grid gap-6 lg:grid-cols-[360px_minmax(0,1fr)]">
            <section class="card p-5">
                <h1 class="text-[11px] font-semibold uppercase tracking-[0.16em] text-ink-500">Credit balance</h1>
                <p class="mt-2 text-3xl font-semibold tabular-nums tracking-tight">{{ balance }}</p>
                <p class="mt-1 text-sm text-ink-500">Credit is US dollars. Generations are charged when they finish.</p>

                <div class="mt-5">
                    <span class="label">Buy credits</span>
                    <div class="grid grid-cols-4 gap-2">
                        <button
                            v-for="preset in presets"
                            :key="preset"
                            type="button"
                            class="rounded-xl border px-2 py-2 text-sm font-semibold tabular-nums"
                            :class="form.amount === preset ? 'border-slate-900 bg-slate-900 text-white' : 'border-slate-200 hover:bg-slate-50'"
                            @click="form.amount = preset"
                        >
                            ${{ preset }}
                        </button>
                    </div>
                    <button class="btn-primary mt-3 w-full" :disabled="form.processing" @click="buy">
                        {{ form.processing ? 'Adding…' : `Add $${form.amount}` }}
                    </button>
                    <p class="mt-2 text-xs text-ink-500">Test mode: no real payment is taken.</p>
                </div>
            </section>

            <section class="card overflow-hidden">
                <div class="border-b border-slate-100 px-5 py-4">
                    <h2 class="text-[11px] font-semibold uppercase tracking-[0.16em] text-ink-500">Ledger</h2>
                    <p class="mt-1 text-xs text-ink-500">Every balance change is an append-only entry: reservations, releases, charges and top-ups.</p>
                </div>
                <table class="w-full text-sm">
                    <thead>
                        <tr class="text-left text-[11px] uppercase tracking-[0.14em] text-ink-500">
                            <th class="px-5 py-2 font-semibold">When</th>
                            <th class="px-5 py-2 font-semibold">Type</th>
                            <th class="px-5 py-2 font-semibold">Description</th>
                            <th class="px-5 py-2 text-right font-semibold">Amount</th>
                            <th class="px-5 py-2 text-right font-semibold">Balance</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="entry in entries.data" :key="entry.id" class="border-t border-slate-100">
                            <td class="whitespace-nowrap px-5 py-2 text-ink-500">{{ new Date(entry.created_at).toLocaleString() }}</td>
                            <td class="px-5 py-2">
                                <span class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-ink-700">{{ entry.type }}</span>
                            </td>
                            <td class="px-5 py-2 text-ink-700">{{ entry.description }}</td>
                            <td class="px-5 py-2 text-right tabular-nums" :class="entry.amount.startsWith('-') ? 'text-ink-900' : 'text-emerald-600'">{{ entry.amount }}</td>
                            <td class="px-5 py-2 text-right tabular-nums text-ink-500">{{ entry.balance_after }}</td>
                        </tr>
                        <tr v-if="!entries.data.length">
                            <td colspan="5" class="px-5 py-8 text-center text-sm text-ink-500">No movements yet.</td>
                        </tr>
                    </tbody>
                </table>
                <div class="px-5 py-3">
                    <Pagination :links="entries.links" />
                </div>
            </section>
        </div>
    </AppLayout>
</template>
