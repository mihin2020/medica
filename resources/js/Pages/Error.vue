<script setup>
import { computed } from 'vue';
import { Head, Link } from '@inertiajs/vue3';

const props = defineProps({ status: Number });
const content = computed(() => ({
    403: ['Accès refusé', 'Votre rôle ne donne pas accès à cette page.'],
    404: ['Page introuvable', 'Ce lien n’existe pas ou n’est plus valide (un QR code régénéré, par exemple).'],
    419: ['Page expirée', 'Votre session a expiré. Rechargez la page et recommencez.'],
    429: ['Trop de tentatives', 'Patientez une minute avant de réessayer.'],
    500: ['Erreur du serveur', 'Un problème est survenu. L’équipe technique a été informée.'],
    503: ['Maintenance en cours', 'La plateforme revient dans quelques instants.'],
}[props.status] ?? ['Erreur', 'Une erreur est survenue.']));
</script>

<template>
    <Head :title="content[0]" />
    <div class="err">
        <div class="card" style="max-width: 460px; text-align: center">
            <p class="code">{{ status }}</p>
            <h1 class="h1">{{ content[0] }}</h1>
            <p class="subtitle">{{ content[1] }}</p>
            <Link href="/" class="btn btn-primary" style="margin-top: 20px">Retour à l’accueil</Link>
        </div>
    </div>
</template>

<style scoped>
.err { min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 16px; background: var(--bg); }
.code { margin: 0 0 8px; font-size: 14px; font-weight: 700; color: var(--primary); letter-spacing: .1em; }
</style>
