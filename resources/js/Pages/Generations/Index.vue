<script setup>
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';
import StatusPill from '../../Components/StatusPill.vue';
import Pagination from '../../Components/Pagination.vue';
import { postJson } from '../../lib/http';

const props = defineProps({
    generations: { type: Object, required: true },
    balance: { type: String, required: true },
    balanceNano: { type: Number, required: true },
    options: { type: Object, required: true },
});

const rows = ref(props.generations.data.map((row) => ({ ...row })));
watch(
    () => props.generations.data,
    (data) => {
        rows.value = data.map((row) => ({ ...row }));
    },
);

const form = useForm({
    prompt: '',
    size: '1024x1024',
    quality: 'medium',
    reference_images: [],
});

const referenceInput = ref('');
const quote = ref(null);
const quoting = ref(false);
let quoteTimer = null;

const referenceImages = computed(() => form.reference_images.filter((url) => url.trim() !== ''));

async function refreshQuote() {
    quoting.value = true;

    try {
        quote.value = await postJson('/generations/quote', {
            prompt: form.prompt,
            size: form.size,
            quality: form.quality,
            reference_images: referenceImages.value,
        });
    } catch (error) {
        // Keep showing the previous quote rather than flashing an error.
    } finally {
        quoting.value = false;
    }
}

watch(
    [() => form.prompt, () => form.size, () => form.quality, () => referenceImages.value.length],
    () => {
        clearTimeout(quoteTimer);
        quoteTimer = setTimeout(refreshQuote, 300);
    },
    { immediate: true },
);

function addReference() {
    const url = referenceInput.value.trim();

    if (!url || form.reference_images.length >= 4) {
        return;
    }

    form.reference_images.push(url);
    referenceInput.value = '';
}

function removeReference(index) {
    form.reference_images.splice(index, 1);
}

function submit() {
    form.transform((data) => ({ ...data, reference_images: referenceImages.value })).post('/generations', {
        preserveScroll: true,
        onSuccess: () => {
            form.reset('prompt', 'reference_images');
            refreshQuote();
        },
    });
}

const canAfford = computed(() => !quote.value || quote.value.max_charge_nano <= props.balanceNano);

let pollTimer = null;

async function poll() {
    const ids = rows.value.filter((row) => !['succeeded', 'failed'].includes(row.status)).map((row) => row.id);

    if (!ids.length) {
        return;
    }

    try {
        const data = await postJson('/generations/status', { ids });

        for (const update of data.generations) {
            const row = rows.value.find((item) => item.id === update.id);

            if (!row) {
                continue;
            }

            const wasPending = !['succeeded', 'failed'].includes(row.status);
            Object.assign(row, {
                status: update.status,
                charged: update.charged,
                image_url: update.image_url,
                error_message: update.error_message,
            });

            if (wasPending && ['succeeded', 'failed'].includes(update.status)) {
                router.reload({ only: ['generations', 'balance', 'balanceNano'], preserveScroll: true });
            }
        }
    } catch (error) {
        // A failed poll is harmless: the next tick tries again.
    }
}

async function refreshRow(row) {
    try {
        const data = await postJson(`/generations/${row.id}/refresh`, {});
        Object.assign(row, data.generation);
        router.reload({ only: ['generations', 'balance', 'balanceNano'], preserveScroll: true });
    } catch (error) {
        // Ignore; the status poll will catch up.
    }
}

onMounted(() => {
    pollTimer = setInterval(poll, 4000);
});

onUnmounted(() => clearInterval(pollTimer));

const qualityLabel = (value) => props.options.qualities.find((quality) => quality.value === value)?.label ?? value;
</script>
<template>
    <Head title="Create" />

    <AppLayout>
        <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
            <div>
                <p class="text-[11px] font-semibold uppercase tracking-[0.16em] text-ink-500">Workspace</p>
                <h1 class="mt-1 text-2xl font-semibold tracking-tight text-ink-900 sm:text-3xl">Generate an image</h1>
                <p class="mt-1.5 max-w-xl text-sm text-ink-500">
                    Estimate the price before you commit, then see exactly what the provider charged when it lands.
                </p>
            </div>
            <div class="flex items-center gap-2">
                <span class="chip">Markup {{ options.markup }}</span>
                <span class="chip">{{ balance }} credit</span>
            </div>
        </div>

        <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_380px]">
            <section class="card overflow-hidden">
                <form @submit.prevent="submit">
                    <div class="border-b border-slate-100 p-5 sm:p-6">
                        <label class="label" for="prompt">Prompt</label>
                        <textarea
                            id="prompt"
                            v-model="form.prompt"
                            rows="5"
                            maxlength="4000"
                            class="input resize-y text-[15px] leading-relaxed"
                            placeholder="A lighthouse on a cliff at dawn, oil painting, soft light"
                            required
                        />
                        <div class="mt-2 flex items-start justify-between gap-3 text-xs">
                            <span v-if="form.errors.prompt" class="font-semibold text-rose-600">{{ form.errors.prompt }}</span>
                            <span v-else class="text-ink-500">
                                Add <code class="rounded bg-slate-100 px-1 font-medium">[fail]</code>,
                                <code class="rounded bg-slate-100 px-1 font-medium">[slow]</code> or
                                <code class="rounded bg-slate-100 px-1 font-medium">[duplicate]</code> to exercise error handling.
                            </span>
                            <span class="shrink-0 tabular-nums text-ink-500">{{ form.prompt.length }}/4000</span>
                        </div>
                    </div>

                    <div class="grid gap-6 border-b border-slate-100 p-5 sm:grid-cols-2 sm:p-6">
                        <div>
                            <span class="label">Aspect ratio</span>
                            <div class="grid grid-cols-3 gap-2">
                                <button
                                    v-for="size in options.sizes"
                                    :key="size.value"
                                    type="button"
                                    class="rounded-xl border px-2 py-3 text-center text-xs font-semibold transition"
                                    :class="form.size === size.value ? 'border-ink-900 bg-ink-900 text-white shadow-sm' : 'border-slate-200 bg-white text-ink-700 hover:border-slate-300'"
                                    @click="form.size = size.value"
                                >
                                    <span class="mx-auto mb-1.5 block rounded-md border"
                                          :class="form.size === size.value ? 'border-white/40' : 'border-slate-300'"
                                          :style="size.value === '1024x1024' ? 'width:18px;height:18px' : size.value === '1536x1024' ? 'width:26px;height:17px' : 'width:17px;height:26px'" />
                                    {{ size.label }}
                                </button>
                            </div>
                        </div>

                        <div>
                            <span class="label">Quality</span>
                            <div class="space-y-2">
                                <label
                                    v-for="quality in options.qualities"
                                    :key="quality.value"
                                    class="flex cursor-pointer items-center justify-between gap-3 rounded-xl border px-3.5 py-2.5 transition"
                                    :class="form.quality === quality.value ? 'border-ink-900 bg-slate-50' : 'border-slate-200 hover:border-slate-300'"
                                >
                                    <span>
                                        <span class="block text-sm font-semibold text-ink-900">{{ quality.label }}</span>
                                        <span class="block text-xs text-ink-500">{{ quality.hint }}</span>
                                    </span>
                                    <span class="grid size-4 shrink-0 place-items-center rounded-full border"
                                          :class="form.quality === quality.value ? 'border-ink-900 bg-ink-900' : 'border-slate-300'">
                                        <span v-if="form.quality === quality.value" class="size-1.5 rounded-full bg-white" />
                                    </span>
                                    <input v-model="form.quality" type="radio" :value="quality.value" class="sr-only" />
                                </label>
                            </div>
                        </div>
                    </div>

                    <div class="border-b border-slate-100 p-5 sm:p-6">
                        <div class="flex items-center justify-between">
                            <span class="label mb-0">Reference images</span>
                            <span class="text-xs text-ink-500">{{ referenceImages.length }}/4</span>
                        </div>

                        <ul v-if="referenceImages.length" class="mt-2 space-y-1.5">
                            <li v-for="(url, index) in referenceImages" :key="url + index" class="flex items-center justify-between gap-3 rounded-xl bg-slate-50 px-3 py-2 text-xs">
                                <span class="truncate text-ink-700">{{ url }}</span>
                                <button type="button" class="font-semibold text-ink-500 transition hover:text-rose-600" @click="removeReference(index)">Remove</button>
                            </li>
                        </ul>

                        <div v-if="form.reference_images.length < 4" class="mt-2 flex gap-2">
                            <input v-model="referenceInput" class="input" placeholder="https://example.com/style.png" @keydown.enter.prevent="addReference" />
                            <button type="button" class="btn-ghost shrink-0" @click="addReference">Add</button>
                        </div>
                        <p v-if="form.errors['reference_images.0']" class="mt-1.5 text-xs font-medium text-rose-600">{{ form.errors['reference_images.0'] }}</p>
                    </div>

                    <div class="flex flex-wrap items-end justify-between gap-4 bg-slate-50/70 p-5 sm:p-6">
                        <div>
                            <p class="stat-label">Estimated price</p>
                            <p class="mt-1 flex items-baseline gap-2">
                                <span class="text-3xl font-semibold tabular-nums tracking-tight text-ink-900">{{ quote?.estimated_charge ?? '—' }}</span>
                                <span class="text-sm text-ink-500">up to {{ quote?.max_charge ?? '—' }}</span>
                            </p>
                            <p class="mt-1.5 max-w-md text-xs leading-relaxed text-ink-500">
                                Provider cost {{ quote?.estimated_cost ?? '—' }} (worst case {{ quote?.max_cost ?? '—' }}) plus {{ options.markup }}.
                                Reasoning tokens are only known at the end, so the final charge is often lower.
                            </p>
                        </div>
                        <button type="submit" class="btn-brand min-w-[132px]" :disabled="form.processing || !canAfford">
                            {{ form.processing ? 'Submitting…' : 'Generate' }}
                        </button>
                    </div>
                </form>

                <p v-if="!canAfford" class="border-t border-rose-100 bg-rose-50 px-5 py-3 text-xs font-semibold text-rose-700 sm:px-6">
                    This can cost up to {{ quote?.max_charge }}, more than your {{ balance }} balance.
                    <Link href="/billing" class="underline">Top up</Link>.
                </p>
            </section>

            <aside class="min-w-0">
                <div class="mb-3 flex items-center justify-between">
                    <h2 class="text-[11px] font-semibold uppercase tracking-[0.16em] text-ink-500">Recent generations</h2>
                    <span v-if="rows.some((row) => !['succeeded', 'failed'].includes(row.status))"
                          class="inline-flex items-center gap-1.5 text-xs font-semibold text-brand-600">
                        <span class="size-1.5 animate-pulse rounded-full bg-brand-500" /> live
                    </span>
                </div>

                <div v-if="!rows.length" class="card p-8 text-center">
                    <div class="mx-auto grid size-11 place-items-center rounded-2xl bg-slate-100 text-ink-500">
                        <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6">
                            <rect x="3" y="4" width="18" height="16" rx="3" />
                            <path d="m4 16 5-5 4 4 3-3 4 4" stroke-linecap="round" stroke-linejoin="round" />
                        </svg>
                    </div>
                    <p class="mt-3 text-sm font-semibold text-ink-900">Nothing here yet</p>
                    <p class="mt-1 text-xs text-ink-500">Your first generation appears here with its live status and price.</p>
                </div>

                <div class="space-y-3">
                    <article v-for="row in rows" :key="row.id" class="card overflow-hidden transition hover:border-slate-300">
                        <div class="flex gap-3 p-3">
                            <div class="size-[68px] shrink-0 overflow-hidden rounded-xl bg-slate-100 ring-1 ring-slate-200/70">
                                <img v-if="row.image_url" :src="row.image_url" :alt="row.prompt" class="size-full object-cover" />
                                <div v-else class="grid size-full place-items-center text-[10px] font-semibold uppercase tracking-wide text-ink-500">
                                    {{ row.status === 'failed' ? 'Failed' : 'Queued' }}
                                </div>
                            </div>

                            <div class="min-w-0 flex-1">
                                <Link :href="`/generations/${row.id}`" class="line-clamp-2 text-sm font-semibold leading-snug text-ink-900 hover:underline">
                                    {{ row.prompt }}
                                </Link>
                                <div class="mt-2 flex flex-wrap items-center gap-2">
                                    <StatusPill :status="row.status" />
                                    <span class="text-[11px] font-medium text-ink-500">{{ qualityLabel(row.quality) }} · {{ row.size }}</span>
                                </div>
                                <div class="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1 text-[11px] tabular-nums">
                                    <span class="text-ink-500">Est. {{ row.estimated_charge }}</span>
                                    <span v-if="row.charged !== null" class="font-semibold text-ink-900">Charged {{ row.charged }}</span>
                                    <span v-else class="text-ink-500">not charged yet</span>
                                </div>
                                <p v-if="row.error_message" class="mt-1.5 line-clamp-2 text-[11px] font-medium text-rose-600">{{ row.error_message }}</p>
                            </div>
                        </div>

                        <div v-if="!['succeeded', 'failed'].includes(row.status)" class="flex justify-end border-t border-slate-100 px-3 py-1.5">
                            <button type="button" class="text-[11px] font-semibold text-ink-500 transition hover:text-ink-900" @click="refreshRow(row)">Check status</button>
                        </div>
                    </article>
                </div>

                <Pagination :links="generations.links" />
            </aside>
        </div>
    </AppLayout>
</template>
