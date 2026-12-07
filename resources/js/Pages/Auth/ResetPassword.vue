<script setup>
import { useForm } from '@inertiajs/vue3';
import AuthLayout from '@/Layouts/AuthLayout.vue';

const props = defineProps({ token: String, email: String });
const form = useForm({ token: props.token, email: props.email, password: '', password_confirmation: '' });
</script>

<template>
    <AuthLayout title="Nouveau mot de passe">
        <form class="stack" @submit.prevent="form.post('/reinitialiser')">
            <div>
                <h2 class="h1">Nouveau mot de passe</h2>
                <p class="subtitle">Au moins 8 caractères, avec des lettres et des chiffres.</p>
            </div>
            <div class="field" :class="{ 'has-error': form.errors.email }">
                <label for="email" class="label">Adresse e-mail</label>
                <input id="email" v-model="form.email" type="email" class="input" required>
                <p v-if="form.errors.email" class="error">{{ form.errors.email }}</p>
            </div>
            <div class="field" :class="{ 'has-error': form.errors.password }">
                <label for="password" class="label">Nouveau mot de passe</label>
                <input id="password" v-model="form.password" type="password" class="input" autocomplete="new-password" required>
                <p v-if="form.errors.password" class="error">{{ form.errors.password }}</p>
            </div>
            <div class="field">
                <label for="password_confirmation" class="label">Confirmer le mot de passe</label>
                <input id="password_confirmation" v-model="form.password_confirmation" type="password" class="input" autocomplete="new-password" required>
            </div>
            <button type="submit" class="btn btn-primary btn-block" :disabled="form.processing">Enregistrer</button>
        </form>
    </AuthLayout>
</template>
