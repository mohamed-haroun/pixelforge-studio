<script setup>
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';

const page = usePage();
const user = computed(() => page.props.auth.user);
const flash = computed(() => page.props.flash ?? {});

const nav = computed(() => [
    { name: 'Create', href: '/', active: page.url === '/', icon: 'spark' },
    { name: 'Billing', href: '/billing', active: page.url.startsWith('/billing'), icon: 'wallet' },
    ...(user.value?.is_admin
        ? [{ name: 'Operator report', href: '/admin/report', active: page.url.startsWith('/admin'), icon: 'chart' }]
        : []),
]);

const initials = computed(() =>
    (user.value?.name ?? '?')
        .split(' ')
        .map((part) => part[0])
        .join('')
        .slice(0, 2)
        .toUpperCase(),
);
</script>

<template>
    <div class="min-h-screen lg:grid lg:grid-cols-[248px_minmax(0,1fr)]">
        <aside class="hidden border-r border-slate-200/80 bg-white/70 backdrop-blur lg:sticky lg:top-0 lg:flex lg:h-screen lg:flex-col">
            <Link href="/" class="flex items-center gap-2.5 px-6 py-6">
                <span class="grid size-9 place-items-center rounded-xl bg-ink-900 text-[13px] font-bold tracking-tight text-white">PF</span>
                <span>
                    <span class="block text-sm font-semibold tracking-tight text-ink-900">Pixelforge</span>
                    <span class="block text-[11px] font-medium uppercase tracking-[0.18em] text-ink-500">Studio</span>
                </span>
            </Link>

            <nav class="flex-1 space-y-1 overflow-y-auto px-3 pb-3">
                <Link
                    v-for="item in nav"
                    :key="item.href"
                    :href="item.href"
                    class="group flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium transition"
                    :class="item.active ? 'bg-ink-900 text-white shadow-sm' : 'text-ink-700 hover:bg-slate-100'"
                >
                    <svg v-if="item.icon === 'spark'" class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                        <path d="M12 3v4m0 10v4M3 12h4m10 0h4M5.6 5.6l2.8 2.8m7.2 7.2 2.8 2.8m0-12.8-2.8 2.8m-7.2 7.2-2.8 2.8" stroke-linecap="round" />
                    </svg>
                    <svg v-else-if="item.icon === 'wallet'" class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                        <rect x="3" y="6" width="18" height="13" rx="3" />
                        <path d="M3 10h18M16 14.5h2" stroke-linecap="round" />
                    </svg>
                    <svg v-else class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                        <path d="M4 19V5m0 14h16M8 16V9m4 7V6m4 10v-4" stroke-linecap="round" />
                    </svg>
                    {{ item.name }}
                </Link>
            </nav>

            <div class="m-3 mt-auto rounded-2xl border border-slate-200 bg-white p-4">
                <p class="stat-label">Credit balance</p>
                <p class="mt-1 text-xl font-semibold tabular-nums tracking-tight text-ink-900">{{ user?.balance }}</p>
                <Link href="/billing" class="mt-3 flex w-full items-center justify-center rounded-xl bg-brand-600 px-3 py-2 text-xs font-semibold text-white transition hover:bg-brand-700">
                    Top up credit
                </Link>
            </div>
        </aside>

        <div class="min-w-0">
            <header class="sticky top-0 z-20 border-b border-slate-200/80 bg-paper-50/85 backdrop-blur">
                <div class="flex items-center justify-between gap-3 px-4 py-3 sm:px-8">
                    <Link href="/" class="flex items-center gap-2 lg:hidden">
                        <span class="grid size-8 place-items-center rounded-lg bg-ink-900 text-xs font-bold text-white">PF</span>
                        <span class="text-sm font-semibold tracking-tight">Pixelforge</span>
                    </Link>

                    <nav class="hidden items-center gap-1 lg:flex">
                        <span class="text-sm font-medium text-ink-500">Generate</span>
                        <span class="mx-2 text-slate-300">/</span>
                        <span class="text-sm font-semibold text-ink-900">
                            {{ nav.find((item) => item.active)?.name ?? 'Workspace' }}
                        </span>
                    </nav>

                    <div class="flex items-center gap-2 sm:gap-3">
                        <span class="chip lg:hidden">{{ user?.balance }}</span>
                        <div class="flex items-center gap-2 rounded-full border border-slate-200 bg-white py-1 pl-1 pr-3">
                            <span class="grid size-7 place-items-center rounded-full bg-ink-900 text-[11px] font-bold text-white">{{ initials }}</span>
                            <span class="hidden text-xs font-semibold text-ink-700 sm:block">{{ user?.name }}</span>
                        </div>
                        <Link href="/logout" method="post" as="button" class="text-xs font-semibold text-ink-500 transition hover:text-ink-900">
                            Log out
                        </Link>
                    </div>
                </div>

                <nav class="flex gap-1 overflow-x-auto border-t border-slate-200/70 px-4 py-2 lg:hidden">
                    <Link
                        v-for="item in nav"
                        :key="item.href"
                        :href="item.href"
                        class="whitespace-nowrap rounded-lg px-3 py-1.5 text-xs font-semibold"
                        :class="item.active ? 'bg-ink-900 text-white' : 'text-ink-700 hover:bg-slate-100'"
                    >
                        {{ item.name }}
                    </Link>
                </nav>
            </header>

            <div v-if="flash.success || flash.error" class="px-4 pt-4 sm:px-8">
                <div v-if="flash.success" class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800">
                    {{ flash.success }}
                </div>
                <div v-if="flash.error" class="mt-2 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-medium text-rose-800">
                    {{ flash.error }}
                </div>
            </div>

            <main class="px-4 py-6 sm:px-8 sm:py-8">
                <slot />
            </main>

            <footer class="px-4 pb-10 text-xs text-ink-500 sm:px-8">
                Built with Laravel, Vue and Inertia for the PromptEdit senior product engineer assessment.
            </footer>
        </div>
    </div>
</template>
