<script setup>
import { Head, Link } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';

defineProps({
    days: { type: Number, required: true },
    rows: { type: Array, required: true },
    users: { type: Array, required: true },
    totals: { type: Object, required: true },
    providerError: { type: String, default: null },
    webhookLog: { type: Array, required: true },
    webhookStats: { type: Object, required: true },
});
</script>

<template>
    <Head title="Operator report" />

    <AppLayout>
        <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
            <div>
                <p class="text-[11px] font-semibold uppercase tracking-[0.16em] text-ink-500">Operator</p>
                <h1 class="mt-1 text-2xl font-semibold tracking-tight text-ink-900 sm:text-3xl">Cost reconciliation</h1>
                <p class="mt-1.5 max-w-2xl text-sm text-ink-500">
                    What customers were charged, what Pixelforge actually cost us, and what Pixelforge says it billed, over the last {{ days }} days.
                </p>
            </div>
            <Link href="/" class="btn-ghost">Back to studio</Link>
        </div>

        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <div class="stat">
                <p class="stat-label">Charged</p>
                <p class="stat-value">{{ totals.charged }}</p>
            </div>
            <div class="stat">
                <p class="stat-label">Provider cost</p>
                <p class="stat-value">{{ totals.provider_cost }}</p>
            </div>
            <div class="stat">
                <p class="stat-label">Margin</p>
                <p class="stat-value text-emerald-700">{{ totals.profit }}</p>
            </div>
            <div class="stat">
                <p class="stat-label">Pixelforge billed us</p>
                <p class="stat-value">{{ totals.pixelforge_reported ?? '—' }}</p>
                <p v-if="totals.matches === true" class="mt-1 text-xs font-semibold text-emerald-700">Reconciled</p>
                <p v-else-if="totals.matches === false" class="mt-1 text-xs font-semibold text-rose-600">Difference {{ totals.difference }}</p>
                <p v-else class="mt-1 text-xs text-ink-500">Usage unavailable</p>
            </div>
        </div>

        <p v-if="providerError" class="mt-3 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-xs font-medium text-amber-800">
            Pixelforge usage could not be read: {{ providerError }}
        </p>

        <section class="card mt-6 overflow-hidden">
            <header class="flex items-center justify-between border-b border-slate-100 px-5 py-4">
                <h2 class="text-sm font-semibold text-ink-900">Per day</h2>
                <span class="text-xs text-ink-500">{{ rows.length }} day(s) with activity</span>
            </header>

            <div class="overflow-x-auto">
                <table class="w-full min-w-[720px] text-sm">
                    <thead>
                        <tr class="text-left text-[11px] uppercase tracking-[0.14em] text-ink-500">
                            <th class="px-5 py-2.5 font-semibold">Date</th>
                            <th class="px-3 py-2.5 text-right font-semibold">Generations</th>
                            <th class="px-3 py-2.5 text-right font-semibold">Charged</th>
                            <th class="px-3 py-2.5 text-right font-semibold">Provider cost</th>
                            <th class="px-3 py-2.5 text-right font-semibold">Margin</th>
                            <th class="px-3 py-2.5 text-right font-semibold">Pixelforge says</th>
                            <th class="px-5 py-2.5 text-right font-semibold">Check</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="row in rows" :key="row.date" class="border-t border-slate-100">
                            <td class="px-5 py-2.5 font-medium text-ink-900">{{ row.date }}</td>
                            <td class="px-3 py-2.5 text-right tabular-nums">{{ row.generations }}</td>
                            <td class="px-3 py-2.5 text-right tabular-nums">{{ row.charged }}</td>
                            <td class="px-3 py-2.5 text-right tabular-nums">{{ row.provider_cost }}</td>
                            <td class="px-3 py-2.5 text-right tabular-nums font-semibold text-emerald-700">{{ row.profit }}</td>
                            <td class="px-3 py-2.5 text-right tabular-nums">{{ row.pixelforge_reported ?? '—' }}</td>
                            <td class="px-5 py-2.5 text-right">
                                <span v-if="row.matches === true" class="inline-flex rounded-full bg-emerald-50 px-2.5 py-1 text-[11px] font-semibold text-emerald-700">Match</span>
                                <span v-else-if="row.matches === false" class="inline-flex rounded-full bg-rose-50 px-2.5 py-1 text-[11px] font-semibold text-rose-700">{{ row.difference }}</span>
                                <span v-else class="text-xs text-ink-500">—</span>
                            </td>
                        </tr>
                        <tr v-if="!rows.length">
                            <td colspan="7" class="px-5 py-8 text-center text-sm text-ink-500">No generations in this window yet.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <div class="mt-6 grid gap-6 lg:grid-cols-2">
            <section class="card overflow-hidden">
                <header class="border-b border-slate-100 px-5 py-4">
                    <h2 class="text-sm font-semibold text-ink-900">By customer</h2>
                </header>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="text-left text-[11px] uppercase tracking-[0.14em] text-ink-500">
                                <th class="px-5 py-2.5 font-semibold">Customer</th>
                                <th class="px-3 py-2.5 text-right font-semibold">Images</th>
                                <th class="px-3 py-2.5 text-right font-semibold">Charged</th>
                                <th class="px-5 py-2.5 text-right font-semibold">Margin</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="row in users" :key="row.email" class="border-t border-slate-100">
                                <td class="px-5 py-2.5">
                                    <span class="block font-medium text-ink-900">{{ row.user }}</span>
                                    <span class="block text-xs text-ink-500">{{ row.email }}</span>
                                </td>
                                <td class="px-3 py-2.5 text-right tabular-nums">{{ row.generations }}</td>
                                <td class="px-3 py-2.5 text-right tabular-nums">{{ row.charged }}</td>
                                <td class="px-5 py-2.5 text-right tabular-nums font-semibold text-emerald-700">{{ row.profit }}</td>
                            </tr>
                            <tr v-if="!users.length">
                                <td colspan="4" class="px-5 py-8 text-center text-sm text-ink-500">No activity yet.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="card overflow-hidden">
                <header class="flex items-center justify-between border-b border-slate-100 px-5 py-4">
                    <h2 class="text-sm font-semibold text-ink-900">Webhook deliveries</h2>
                    <span class="text-xs text-ink-500">
                        {{ webhookStats.applied }} applied · {{ webhookStats.pending }} pending · {{ webhookStats.received }} total
                    </span>
                </header>
                <ul class="divide-y divide-slate-100">
                    <li v-for="event in webhookLog" :key="event.event_id" class="flex items-center justify-between gap-3 px-5 py-2.5 text-xs">
                        <span class="min-w-0">
                            <span class="block truncate font-medium text-ink-900">{{ event.type }}</span>
                            <span class="block truncate text-ink-500">{{ event.event_id }}</span>
                        </span>
                        <span class="flex shrink-0 items-center gap-2">
                            <span class="text-ink-500">attempt {{ event.attempt }}</span>
                            <span class="rounded-full px-2 py-0.5 font-semibold"
                                  :class="event.applied ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-700'">
                                {{ event.applied ? 'applied' : 'ignored' }}
                            </span>
                        </span>
                    </li>
                    <li v-if="!webhookLog.length" class="px-5 py-8 text-center text-sm text-ink-500">No webhook events yet.</li>
                </ul>
            </section>
        </div>
    </AppLayout>
</template>
