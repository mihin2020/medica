<script setup>
import { Head } from '@inertiajs/vue3';
import Icon from '@/Components/Icon.vue';

defineProps({ title: { type: String, default: 'Connexion' } });

const features = [
    'Un dossier numérique pour chaque équipement',
    'Des hypothèses de panne justifiées, validées par le technicien',
    'Des alertes avant chaque échéance de maintenance préventive',
];
</script>

<template>
    <Head :title="title" />
    <div class="auth">
        <aside class="auth-panel">
            <div class="brand">
                <div class="brand-logo"><Icon name="wrench" :size="22" /></div>
                <div>
                    <div class="brand-name">MEDICA FASO</div>
                    <div class="brand-sub">Maintenance biomédicale</div>
                </div>
            </div>
            <div class="pitch">
                <h1>La mémoire technique de vos équipements, au même endroit.</h1>
                <p>Dossiers des équipements, signalement des pannes, aide au diagnostic et suivi des interventions.</p>
                <ul>
                    <li v-for="f in features" :key="f">
                        <span class="tick"><Icon name="check" :size="16" /></span><span>{{ f }}</span>
                    </li>
                </ul>
            </div>
            <p class="legal">Accès réservé aux personnes autorisées.</p>
        </aside>
        <main class="auth-main">
            <div class="auth-form"><slot /></div>
        </main>
    </div>
</template>

<style scoped>
.auth { min-height: 100vh; display: flex; flex-wrap: wrap; background: #fff; }
.auth-panel { flex: 1 1 420px; background: var(--nav); color: #fff; padding: 56px; box-sizing: border-box; display: flex; flex-direction: column; justify-content: space-between; gap: 40px; }
.brand { display: flex; align-items: center; gap: 12px; }
.brand-logo { width: 44px; height: 44px; border-radius: 10px; background: var(--primary); display: flex; align-items: center; justify-content: center; }
.brand-name { font-weight: 700; font-size: 18px; letter-spacing: .02em; }
.brand-sub { color: var(--nav-ink); font-size: 13px; }
.pitch { max-width: 460px; }
.pitch h1 { margin: 0 0 16px; font-size: 34px; line-height: 1.2; font-weight: 700; }
.pitch p { margin: 0 0 32px; color: var(--nav-ink); font-size: 16px; line-height: 1.6; }
.pitch ul { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 16px; }
.pitch li { display: flex; gap: 12px; align-items: flex-start; font-size: 15px; line-height: 1.5; }
.tick { width: 28px; height: 28px; border-radius: 8px; background: var(--nav-active); display: flex; align-items: center; justify-content: center; flex-shrink: 0; }
.legal { margin: 0; color: var(--nav-ink); font-size: 13px; }
.auth-main { flex: 1 1 420px; display: flex; align-items: center; justify-content: center; padding: 56px 24px; box-sizing: border-box; }
.auth-form { width: 100%; max-width: 400px; }
@media (max-width: 860px) {
    .auth-panel { padding: 28px 24px; gap: 20px; }
    .pitch h1 { font-size: 24px; }
    .pitch p, .pitch ul, .legal { display: none; }
    .auth-main { padding: 32px 20px; align-items: flex-start; }
}
</style>
