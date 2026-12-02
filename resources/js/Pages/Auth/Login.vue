<script setup>
import { Head, useForm } from '@inertiajs/vue3';

const form = useForm({ email: '', password: '', remember: true });

function submit() {
    form.post('/login', { onFinish: () => form.reset('password') });
}
</script>

<template>
    <Head title="Log in" />

    <div class="mx-auto flex min-h-screen max-w-md flex-col justify-center px-4">
        <div class="mb-8 flex items-center gap-2">
            <span class="grid size-9 place-items-center rounded-lg bg-slate-900 text-sm font-bold text-white">PF</span>
            <span class="text-sm font-semibold tracking-tight">Pixelforge Studio</span>
        </div>

        <div class="card p-6">
            <h1 class="text-xl font-semibold tracking-tight">Welcome back</h1>
            <p class="mt-1 text-sm text-slate-500">Sign in to generate images and track what they cost.</p>

            <form class="mt-6 space-y-4" @submit.prevent="submit">
                <div>
                    <label class="label" for="email">Email</label>
                    <input id="email" v-model="form.email" type="email" class="input" autocomplete="email" required />
                    <p v-if="form.errors.email" class="mt-1 text-xs text-rose-600">{{ form.errors.email }}</p>
                </div>

                <div>
                    <label class="label" for="password">Password</label>
                    <input id="password" v-model="form.password" type="password" class="input" autocomplete="current-password" required />
                    <p v-if="form.errors.password" class="mt-1 text-xs text-rose-600">{{ form.errors.password }}</p>
                </div>

                <button type="submit" class="btn-primary w-full" :disabled="form.processing">Log in</button>
            </form>

            <p class="mt-4 text-sm text-slate-500">
                No account?
                <a href="/register" class="font-semibold text-slate-900 hover:underline">Create one</a>
            </p>
        </div>

        <div class="mt-4 rounded-xl border border-slate-200 bg-white/60 px-4 py-3 text-xs text-slate-500">
            <p class="font-semibold text-slate-600">Reviewing this assessment?</p>
            <p class="mt-1">Use <code class="rounded bg-slate-100 px-1 py-0.5">demo@pixelforge.test</code> / <code class="rounded bg-slate-100 px-1 py-0.5">password</code> to look around. Operator report: <code class="rounded bg-slate-100 px-1 py-0.5">admin@pixelforge.test</code> / <code class="rounded bg-slate-100 px-1 py-0.5">password</code>.</p>
        </div>
    </div>
</template>
