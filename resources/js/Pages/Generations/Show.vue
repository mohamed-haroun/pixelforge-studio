<script setup>
import { Head, Link, router } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';
import StatusPill from '../../Components/StatusPill.vue';

const props = defineProps({ generation: { type: Object, required: true } });

function refresh() {
    router.post(`/generations/${props.generation.id}/refresh`, {}, { preserveScroll: true });
}
</script>

<template>
    <Head :title="`Generation #${generation.id}`" />

    <AppLayout>
        <div class="mb-4 flex items-center justify-between">
            <Link href="/" class="text-sm font-medium text-slate-500 hover:text-slate-900">← Back to studio</Link>
            <button v-if="!['succeeded', 'failed'].includes(generation.status)" type="button" class="btn-ghost text-xs" @click="refresh">
                Check status
            </button>
        </div>

        <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_360px]">
            <section class="card overflow-hidden">
                <div class="aspect-square bg-slate-100">
                    <img v-if="generation.image_url" :src="generation.image_url" :alt="generation.prompt" class="size-full object-cover" />
                    <div v-else class="grid size-full place-items-center p-8 text-center">
                        <div>
                            <StatusPill :status="generation.status" />
                            <p class="mt-3 text-sm text-slate-500">
                                {{ generation.status === 'failed' ? 'This generation failed. It was not charged.' : 'The image will appear here as soon as Pixelforge finishes.' }}
                            </p>
                        </div>
                    </div>
                </div>

                <div class="space-y-3 p-5">
                    <p class="whitespace-pre-line text-sm leading-relaxed text-slate-700">{{ generation.prompt }}</p>
                    <p v-if="generation.image_expires_at" class="text-xs text-slate-400">
                        Pixelforge's image URL expires {{ new Date(generation.image_expires_at).toLocaleString() }}.
                    </p>
                </div>
            </section>

            <aside class="space-y-4">
                <div class="card p-5">
                    <div class="flex items-center justify-between">
                        <h1 class="text-sm font-semibold uppercase tracking-wide text-slate-500">What it cost</h1>
                        <StatusPill :status="generation.status" />
                    </div>

                    <dl class="mt-4 space-y-2 text-sm">
                        <div class="flex items-center justify-between">
                            <dt class="text-slate-500">Estimated price</dt>
                            <dd class="tabular-nums">{{ generation.estimated_charge }}</dd>
                        </div>
                        <div class="flex items-center justify-between">
                            <dt class="text-slate-500">Worst case</dt>
                            <dd class="tabular-nums">{{ generation.max_charge }}</dd>
                        </div>
                        <div class="flex items-center justify-between border-t border-slate-100 pt-2">
                            <dt class="text-slate-500">Pixelforge cost</dt>
                            <dd class="tabular-nums">{{ generation.provider_cost ?? '—' }}</dd>
                        </div>
                        <div class="flex items-center justify-between">
                            <dt class="text-slate-500">Markup</dt>
                            <dd class="tabular-nums">{{ generation.markup ?? '—' }}</dd>
                        </div>
                        <div class="flex items-center justify-between border-t border-slate-100 pt-2 text-base font-semibold">
                            <dt>Charged</dt>
                            <dd class="tabular-nums">{{ generation.charged ?? '—' }}</dd>
                        </div>
                    </dl>
                </div>

                <div v-if="generation.breakdown.length" class="card p-5">
                    <h2 class="text-sm font-semibold uppercase tracking-wide text-slate-500">Token breakdown</h2>
                    <table class="mt-3 w-full text-sm">
                        <thead>
                            <tr class="text-left text-xs uppercase tracking-wide text-slate-400">
                                <th class="pb-1 font-semibold">Type</th>
                                <th class="pb-1 text-right font-semibold">Tokens</th>
                                <th class="pb-1 text-right font-semibold">Rate</th>
                                <th class="pb-1 text-right font-semibold">Cost</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="line in generation.breakdown" :key="line.label" class="border-t border-slate-100">
                                <td class="py-1.5 text-slate-600">{{ line.label }}</td>
                                <td class="py-1.5 text-right tabular-nums">{{ line.tokens.toLocaleString() }}</td>
                                <td class="py-1.5 text-right tabular-nums text-slate-500">{{ line.rate }}</td>
                                <td class="py-1.5 text-right tabular-nums">{{ line.cost }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="card p-5 text-sm">
                    <h2 class="text-sm font-semibold uppercase tracking-wide text-slate-500">Details</h2>
                    <dl class="mt-3 space-y-2">
                        <div class="flex justify-between"><dt class="text-slate-500">Size</dt><dd>{{ generation.size }}</dd></div>
                        <div class="flex justify-between"><dt class="text-slate-500">Quality</dt><dd class="capitalize">{{ generation.quality }}</dd></div>
                        <div class="flex justify-between"><dt class="text-slate-500">Reference images</dt><dd>{{ generation.reference_images.length }}</dd></div>
                        <div class="flex justify-between"><dt class="text-slate-500">Created</dt><dd>{{ new Date(generation.created_at).toLocaleString() }}</dd></div>
                        <div v-if="generation.completed_at" class="flex justify-between"><dt class="text-slate-500">Finished</dt><dd>{{ new Date(generation.completed_at).toLocaleString() }}</dd></div>
                    </dl>
                    <p v-if="generation.error_message" class="mt-3 rounded-lg bg-rose-50 px-3 py-2 text-xs text-rose-700">{{ generation.error_message }}</p>
                </div>
            </aside>
        </div>
    </AppLayout>
</template>
