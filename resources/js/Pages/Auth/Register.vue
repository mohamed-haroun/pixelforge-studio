<script setup>
import { Head, useForm } from '@inertiajs/vue3';

const form = useForm({ name: '', email: '', password: '', password_confirmation: '' });

function submit() {
    form.post('/register', { onFinish: () => form.reset('password', 'password_confirmation') });
}
</script>

<template>
    <Head title="Create account" />

    <div class="mx-auto flex min-h-screen max-w-md flex-col justify-center px-4">
        <div class="mb-8 flex items-center gap-2">
            <span class="grid size-9 place-items-center rounded-lg bg-slate-900 text-sm font-bold text-white">PF</span>
            <span class="text-sm font-semibold tracking-tight">Pixelforge Studio</span>
        </div>

        <div class="card p-6">
            <h1 class="text-xl font-semibold tracking-tight">Create your account</h1>
            <p class="mt-1 text-sm text-slate-500">You start with $2.00 of credit to try things out.</p>

            <form class="mt-6 space-y-4" @submit.prevent="submit">
                <div>
                    <label class="label" for="name">Name</label>
                    <input id="name" v-model="form.name" class="input" required />
                    <p v-if="form.errors.name" class="mt-1 text-xs text-rose-600">{{ form.errors.name }}</p>
                </div>
                <div>
                    <label class="label" for="email">Email</label>
                    <input id="email" v-model="form.email" type="email" class="input" required />
                    <p v-if="form.errors.email" class="mt-1 text-xs text-rose-600">{{ form.errors.email }}</p>
                </div>
                <div>
                    <label class="label" for="password">Password</label>
                    <input id="password" v-model="form.password" type="password" class="input" required />
                    <p v-if="form.errors.password" class="mt-1 text-xs text-rose-600">{{ form.errors.password }}</p>
                </div>
                <div>
                    <label class="label" for="password_confirmation">Confirm password</label>
                    <input id="password_confirmation" v-model="form.password_confirmation" type="password" class="input" required />
                </div>

                <button type="submit" class="btn-primary w-full" :disabled="form.processing">Create account</button>
            </form>

            <p class="mt-4 text-sm text-slate-500">
                Already have an account?
                <a href="/login" class="font-semibold text-slate-900 hover:underline">Log in</a>
            </p>
        </div>
    </div>
</template>
