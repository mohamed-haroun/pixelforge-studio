<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';

const form = useForm({ email: '', password: '', remember: true });

function submit() {
    form.post('/login', { onFinish: () => form.reset('password') });
}
</script>

<template>
    <Head title="Log in" />

    <div class="grid min-h-screen lg:grid-cols-[1.05fr_1fr]">
        <section class="relative hidden overflow-hidden bg-ink-950 p-12 text-white lg:flex lg:flex-col lg:justify-between">
            <div class="pointer-events-none absolute inset-0 opacity-70"
                 style="background-image: radial-gradient(600px 300px at 20% 10%, rgba(99,102,241,.55), transparent 65%), radial-gradient(700px 400px at 85% 80%, rgba(14,165,233,.35), transparent 60%)" />

            <div class="relative">
                <div class="flex items-center gap-2.5">
                    <span class="grid size-9 place-items-center rounded-xl bg-white/10 text-[13px] font-bold ring-1 ring-white/20">PF</span>
                    <span class="text-sm font-semibold tracking-tight">Pixelforge Studio</span>
                </div>

                <h1 class="mt-16 max-w-md text-4xl font-semibold leading-[1.1] tracking-tight">
                    Every image, with the exact cost it took to make.
                </h1>
                <p class="mt-4 max-w-sm text-sm leading-relaxed text-white/70">
                    Estimate before you generate, see the real provider cost when it lands, and reconcile the two on one screen.
                </p>
            </div>

            <dl class="relative grid max-w-md grid-cols-3 gap-4 border-t border-white/10 pt-6 text-sm">
                <div>
                    <dt class="text-[11px] font-semibold uppercase tracking-[0.16em] text-white/50">Estimate</dt>
                    <dd class="mt-1 font-semibold">Upfront</dd>
                </div>
                <div>
                    <dt class="text-[11px] font-semibold uppercase tracking-[0.16em] text-white/50">Charge</dt>
                    <dd class="mt-1 font-semibold">Actual only</dd>
                </div>
                <div>
                    <dt class="text-[11px] font-semibold uppercase tracking-[0.16em] text-white/50">Failures</dt>
                    <dd class="mt-1 font-semibold">Free</dd>
                </div>
            </dl>
        </section>

        <section class="flex items-center justify-center px-5 py-12 sm:px-10">
            <div class="w-full max-w-sm">
                <div class="mb-8 flex items-center gap-2.5 lg:hidden">
                    <span class="grid size-9 place-items-center rounded-xl bg-ink-900 text-[13px] font-bold text-white">PF</span>
                    <span class="text-sm font-semibold tracking-tight">Pixelforge Studio</span>
                </div>

                <h2 class="text-2xl font-semibold tracking-tight text-ink-900">Welcome back</h2>
                <p class="mt-1.5 text-sm text-ink-500">Sign in to generate images and track what they cost.</p>

                <form class="mt-8 space-y-4" @submit.prevent="submit">
                    <div>
                        <label class="label" for="email">Email</label>
                        <input id="email" v-model="form.email" type="email" class="input" autocomplete="email" placeholder="you@studio.com" required />
                        <p v-if="form.errors.email" class="mt-1.5 text-xs font-medium text-rose-600">{{ form.errors.email }}</p>
                    </div>

                    <div>
                        <label class="label" for="password">Password</label>
                        <input id="password" v-model="form.password" type="password" class="input" autocomplete="current-password" placeholder="••••••••" required />
                        <p v-if="form.errors.password" class="mt-1.5 text-xs font-medium text-rose-600">{{ form.errors.password }}</p>
                    </div>

                    <button type="submit" class="btn-primary w-full" :disabled="form.processing">
                        {{ form.processing ? 'Signing in…' : 'Log in' }}
                    </button>
                </form>

                <p class="mt-5 text-sm text-ink-500">
                    No account?
                    <Link href="/register" class="font-semibold text-ink-900 hover:underline">Create one</Link>
                </p>

                <div class="mt-8 rounded-2xl border border-slate-200 bg-white/70 px-4 py-3.5 text-xs leading-relaxed text-ink-500">
                    <p class="font-semibold text-ink-700">Reviewing this assessment?</p>
                    <p class="mt-1">
                        Use <code class="rounded bg-slate-100 px-1.5 py-0.5 font-medium text-ink-700">demo@pixelforge.test</code> /
                        <code class="rounded bg-slate-100 px-1.5 py-0.5 font-medium text-ink-700">password</code>.
                        Operator report: <code class="rounded bg-slate-100 px-1.5 py-0.5 font-medium text-ink-700">admin@pixelforge.test</code> /
                        <code class="rounded bg-slate-100 px-1.5 py-0.5 font-medium text-ink-700">password</code>.
                    </p>
                </div>
            </div>
        </section>
    </div>
</template>
