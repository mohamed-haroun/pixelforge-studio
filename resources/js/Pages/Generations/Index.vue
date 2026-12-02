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
        <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_360px]">
            <section class="card p-5 sm:p-6">
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <h1 class="text-lg font-semibold tracking-tight">Generate an image</h1>
                        <p class="mt-1 text-sm text-slate-500">You pay Pixelforge's cost plus a {{ options.markup }} markup.</p>
                    </div>
                    <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-600 tabular-nums">{{ balance }} credit</span>
                </div>

                <form class="mt-5 space-y-5" @submit.prevent="submit">
                    <div>
                        <label class="label" for="prompt">Prompt</label>
                        <textarea
                            id="prompt"
                            v-model="form.prompt"
                            rows="5"
                            maxlength="4000"
                            class="input resize-y"
                            placeholder="A lighthouse on a cliff at dawn, oil painting"
                            required
                        />
                        <div class="mt-1 flex items-center justify-between text-xs text-slate-400">
                            <span v-if="form.errors.prompt" class="font-medium text-rose-600">{{ form.errors.prompt }}</span>
                            <span v-else>Tip: add <code class="rounded bg-slate-100 px-1">[fail]</code>, <code class="rounded bg-slate-100 px-1">[slow]</code> or <code class="rounded bg-slate-100 px-1">[duplicate]</code> to test error handling.</span>
                            <span class="tabular-nums">{{ form.prompt.length }}/4000</span>
                        </div>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <span class="label">Size</span>
                            <div class="space-y-2">
                                <label
                                    v-for="size in options.sizes"
                                    :key="size.value"
                                    class="flex cursor-pointer items-center gap-2 rounded-xl border px-3 py-2 text-sm"
                                    :class="form.size === size.value ? 'border-slate-900 bg-slate-50 font-medium' : 'border-slate-200 hover:bg-slate-50'"
                                >
                                    <input v-model="form.size" type="radio" :value="size.value" class="sr-only" />
                                    <span class="size-3 rounded-full border" :class="form.size === size.value ? 'border-slate-900 bg-slate-900' : 'border-slate-300'" />
                                    {{ size.label }}
                                </label>
                            </div>
                        </div>

                        <div>
                            <span class="label">Quality</span>
                            <div class="space-y-2">
                                <label
                                    v-for="quality in options.qualities"
                                    :key="quality.value"
                                    class="flex cursor-pointer items-start gap-2 rounded-xl border px-3 py-2 text-sm"
                                    :class="form.quality === quality.value ? 'border-slate-900 bg-slate-50' : 'border-slate-200 hover:bg-slate-50'"
                                >
                                    <input v-model="form.quality" type="radio" :value="quality.value" class="sr-only" />
                                    <span class="mt-1 size-3 shrink-0 rounded-full border" :class="form.quality === quality.value ? 'border-slate-900 bg-slate-900' : 'border-slate-300'" />
                                    <span>
                                        <span class="font-medium">{{ quality.label }}</span>
                                        <span class="block text-xs text-slate-500">{{ quality.hint }}</span>
                                    </span>
                                </label>
                            </div>
                        </div>
                    </div>

                    <div>
                        <div class="flex items-center justify-between">
                            <span class="label mb-0">Reference images <span class="font-normal normal-case tracking-normal text-slate-400">(optional, up to 4 URLs)</span></span>
                        </div>

                        <ul v-if="referenceImages.length" class="mt-2 space-y-1">
                            <li v-for="(url, index) in referenceImages" :key="url + index" class="flex items-center justify-between gap-2 rounded-lg bg-slate-50 px-3 py-1.5 text-xs">
                                <span class="truncate text-slate-600">{{ url }}</span>
                                <button type="button" class="text-slate-400 hover:text-rose-600" @click="removeReference(index)">Remove</button>
                            </li>
                        </ul>

                        <div v-if="form.reference_images.length < 4" class="mt-2 flex gap-2">
                            <input v-model="referenceInput" class="input" placeholder="https://example.com/style.png" @keydown.enter.prevent="addReference" />
                            <button type="button" class="btn-ghost shrink-0" @click="addReference">Add</button>
                        </div>
                        <p v-if="form.errors['reference_images.0']" class="mt-1 text-xs text-rose-600">{{ form.errors['reference_images.0'] }}</p>
                    </div>

                    <div class="rounded-xl border border-slate-200 bg-slate-50 px-4 py-3">
                        <div class="flex flex-wrap items-end justify-between gap-3">
                            <div>
                                <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Estimated price</p>
                                <p class="mt-1 text-2xl font-semibold tabular-nums tracking-tight">
                                    {{ quote?.estimated_charge ?? '—' }}
                                    <span class="text-sm font-normal text-slate-500">up to {{ quote?.max_charge ?? '—' }}</span>
                                </p>
                                <p class="mt-1 text-xs text-slate-500">
                                    Provider cost {{ quote?.estimated_cost ?? '—' }} (worst case {{ quote?.max_cost ?? '—' }}) + {{ options.markup }}.
                                    Reasoning tokens are only known once it finishes, so the final price can be lower.
                                </p>
                            </div>
                            <button type="submit" class="btn-primary" :disabled="form.processing || !canAfford">
                                {{ form.processing ? 'Submitting…' : 'Generate' }}
                            </button>
                        </div>
                        <p v-if="!canAfford" class="mt-2 text-xs font-medium text-rose-600">
                            This can cost up to {{ quote?.max_charge }}, more than your {{ balance }} balance.
                            <Link href="/billing" class="underline">Top up</Link>.
                        </p>
                    </div>
                </form>
            </section>

            <aside class="space-y-3">
                <div class="flex items-center justify-between">
                    <h2 class="text-sm font-semibold uppercase tracking-wide text-slate-500">Your generations</h2>
                    <span v-if="rows.some((row) => !['succeeded', 'failed'].includes(row.status))" class="text-xs text-slate-400">Live</span>
                </div>

                <div v-if="!rows.length" class="card p-6 text-center text-sm text-slate-500">
                    Nothing yet. Your first generation will show up here with its live status and price.
                </div>

                <article v-for="row in rows" :key="row.id" class="card overflow-hidden">
                    <div class="flex gap-3 p-3">
                        <div class="size-16 shrink-0 overflow-hidden rounded-lg bg-slate-100">
                            <img v-if="row.image_url" :src="row.image_url" :alt="row.prompt" class="size-full object-cover" />
                            <div v-else class="grid size-full place-items-center text-[10px] font-medium text-slate-400">
                                {{ row.status === 'failed' ? 'No image' : 'Pending' }}
                            </div>
                        </div>

                        <div class="min-w-0 flex-1">
                            <div class="flex items-start justify-between gap-2">
                                <Link :href="`/generations/${row.id}`" class="line-clamp-2 text-sm font-medium hover:underline">{{ row.prompt }}</Link>
                            </div>
                            <div class="mt-1.5 flex flex-wrap items-center gap-2">
                                <StatusPill :status="row.status" />
                                <span class="text-xs text-slate-500">{{ qualityLabel(row.quality) }} · {{ row.size }}</span>
                            </div>
                            <div class="mt-1.5 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-slate-500 tabular-nums">
                                <span>Est. {{ row.estimated_charge }}</span>
                                <span v-if="row.charged !== null" class="font-semibold text-slate-900">Charged {{ row.charged }}</span>
                                <span v-else class="text-slate-400">not charged yet</span>
                            </div>
                            <p v-if="row.error_message" class="mt-1 line-clamp-2 text-xs text-rose-600">{{ row.error_message }}</p>
                        </div>
                    </div>

                    <div v-if="!['succeeded', 'failed'].includes(row.status)" class="flex justify-end border-t border-slate-100 px-3 py-1.5">
                        <button type="button" class="text-xs font-medium text-slate-500 hover:text-slate-900" @click="refreshRow(row)">Check status</button>
                    </div>
                </article>

                <Pagination :links="generations.links" />
            </aside>
        </div>
    </AppLayout>
</template>
