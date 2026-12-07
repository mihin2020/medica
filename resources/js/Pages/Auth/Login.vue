<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import AuthLayout from '@/Layouts/AuthLayout.vue';
import Icon from '@/Components/Icon.vue';

defineProps({ status: { type: String, default: null } });

const form = useForm({ username: '', password: '', remember: false });
const submit = () => form.post('/connexion', { onFinish: () => form.reset('password') });
</script>

<template>
    <AuthLayout title="Connexion">
        <form class="stack" @submit.prevent="submit">
            <div>
                <h2 class="title">Connexion</h2>
                <p class="lead">Saisissez vos identifiants pour accéder à la plateforme.</p>
            </div>

            <div v-if="status" class="notice notice-success">{{ status }}</div>

            <div class="field" :class="{ 'has-error': form.errors.username }">
                <label for="username" class="label">E-mail ou identifiant</label>
                <input id="username" v-model="form.username" type="text" class="input" placeholder="ex. k.sawadogo@medicafaso.bf" autocomplete="username" autofocus required>
                <p v-if="form.errors.username" class="error" role="alert">{{ form.errors.username }}</p>
            </div>

            <div class="field" :class="{ 'has-error': form.errors.password }">
                <label for="password" class="label">Mot de passe</label>
                <input id="password" v-model="form.password" type="password" class="input" placeholder="••••••••" autocomplete="current-password" required>
                <p v-if="form.errors.password" class="error">{{ form.errors.password }}</p>
            </div>

            <div class="row" style="justify-content: space-between">
                <label class="checkbox"><input v-model="form.remember" type="checkbox"> Rester connecté</label>
                <Link href="/mot-de-passe-oublie" class="strong">Mot de passe oublié ?</Link>
            </div>

            <button type="submit" class="btn btn-primary btn-block submit" :disabled="form.processing">
                {{ form.processing ? 'Connexion…' : 'Se connecter' }}
            </button>

            <p class="xs muted" style="margin: 0; font-size: 13px">
                Votre rôle (utilisateur, technicien, responsable ou administrateur) détermine les fonctions auxquelles vous avez accès.
            </p>

            <div class="notice notice-neutral">
                <Icon name="qr" />
                <span>Une panne sur un appareil ? Scannez le <strong>QR code collé dessus</strong> pour la signaler sans vous connecter. <Link href="/" class="link">Scanner un QR code</Link></span>
            </div>
        </form>
    </AuthLayout>
</template>

<style scoped>
.title { margin: 0; font-size: 26px; font-weight: 700; color: var(--ink); }
.lead { margin: 8px 0 0; color: var(--muted); font-size: 15px; }
.submit { min-height: 48px; font-size: 15px; }
</style>
