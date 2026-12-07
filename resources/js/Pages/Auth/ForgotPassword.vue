<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import AuthLayout from '@/Layouts/AuthLayout.vue';

defineProps({ status: { type: String, default: null } });
const form = useForm({ email: '' });
</script>

<template>
    <AuthLayout title="Mot de passe oublié">
        <form class="stack" @submit.prevent="form.post('/mot-de-passe-oublie')">
            <div>
                <h2 class="h1">Mot de passe oublié</h2>
                <p class="subtitle">Indiquez l’adresse e-mail de votre compte : vous recevrez un lien pour choisir un nouveau mot de passe.</p>
            </div>
            <div v-if="status" class="notice notice-success">{{ status }}</div>
            <div class="field" :class="{ 'has-error': form.errors.email }">
                <label for="email" class="label">Adresse e-mail</label>
                <input id="email" v-model="form.email" type="email" class="input" autocomplete="email" required autofocus>
                <p v-if="form.errors.email" class="error">{{ form.errors.email }}</p>
            </div>
            <button type="submit" class="btn btn-primary btn-block" :disabled="form.processing">Envoyer le lien</button>
            <Link href="/connexion" class="strong">← Retour à la connexion</Link>
        </form>
    </AuthLayout>
</template>
