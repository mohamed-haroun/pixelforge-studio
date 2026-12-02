<script setup>
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';

const page = usePage();
const user = computed(() => page.props.auth.user);
const flash = computed(() => page.props.flash ?? {});

const nav = computed(() => [
    { name: 'Create', href: '/', active: page.url === '/' },
    { name: 'Billing', href: '/billing', active: page.url.startsWith('/billing') },
    ...(user.value?.is_admin ? [{ name: 'Operator report', href: '/admin/report', active: page.url.startsWith('/admin') }] : []),
]);
</script>

<template>
    <div class="min-h-full">
        <header class="border-b border-slate-200 bg-white">
            <div class="mx-auto flex max-w-6xl items-center justify-between gap-4 px-4 py-3 sm:px-6">
                <div class="flex items-center gap-6">
                    <Link href="/" class="flex items-center gap-2">
                        <span class="grid size-8 place-items-center rounded-lg bg-slate-900 text-sm font-bold text-white">PF</span>
                        <span class="text-sm font-semibold tracking-tight">Pixelforge Studio</span>
                    </Link>
                    <nav class="hidden items-center gap-1 sm:flex">
                        <Link
                            v-for="item in nav"
                            :key="item.href"
                            :href="item.href"
                            class="rounded-lg px-3 py-1.5 text-sm font-medium"
                            :class="item.active ? 'bg-slate-100 text-slate-900' : 'text-slate-600 hover:text-slate-900'"
                        >
                            {{ item.name }}
                        </Link>
                    </nav>
                </div>

                <div class="flex items-center gap-3">
                    <div class="hidden text-right sm:block">
                        <p class="text-[11px] font-semibold uppercase tracking-wide text-slate-400">Credit</p>
                        <p class="text-sm font-semibold tabular-nums">{{ user?.balance }}</p>
                    </div>
                    <Link href="/billing" class="btn-ghost text-xs">Top up</Link>
                    <div class="flex items-center gap-2 border-l border-slate-200 pl-3">
                        <span class="hidden text-sm text-slate-600 sm:block">{{ user?.name }}</span>
                        <Link href="/logout" method="post" as="button" class="text-xs font-medium text-slate-500 hover:text-slate-900">
                            Log out
                        </Link>
                    </div>
                </div>
            </div>
        </header>

        <div v-if="flash.success || flash.error" class="mx-auto mt-4 max-w-6xl px-4 sm:px-6">
            <div
                v-if="flash.success"
                class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800"
            >
                {{ flash.success }}
            </div>
            <div v-if="flash.error" class="mt-2 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">
                {{ flash.error }}
            </div>
        </div>

        <main class="mx-auto max-w-6xl px-4 py-6 sm:px-6">
            <slot />
        </main>

        <footer class="mx-auto max-w-6xl px-4 pb-10 text-xs text-slate-400 sm:px-6">
            Built with Laravel, Vue and Inertia for the PromptEdit senior product engineer assessment.
        </footer>
    </div>
</template>
