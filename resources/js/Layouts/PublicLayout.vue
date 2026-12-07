<script setup>
import { Head, Link } from '@inertiajs/vue3';
import Icon from '@/Components/Icon.vue';
import Flash from '@/Components/Flash.vue';

defineProps({
    title: { type: String, default: null },
    wide: { type: Boolean, default: false }, // page d'accueil : mise en page sur deux colonnes
    showLogin: { type: Boolean, default: false },
});
</script>

<template>
    <Head :title="title" />
    <div class="public">
        <header class="public-head">
            <div class="public-head-in" :class="{ wide }">
                <Link href="/" class="brand">
                    <div class="brand-logo"><Icon name="wrench" :size="18" /></div>
                    <div>
                        <div class="brand-name">MEDICA FASO</div>
                        <div class="brand-sub">Maintenance biomédicale</div>
                    </div>
                </Link>
                <Link v-if="showLogin" href="/connexion" class="head-login"><Icon name="login" :size="16" />Se connecter</Link>
            </div>
        </header>
        <main class="public-main" :class="{ wide }"><slot /></main>
        <footer class="public-foot" :class="{ wide }">
            En cas de risque pour un patient ou pour vous, débranchez l’équipement et prévenez immédiatement votre responsable.
        </footer>
    </div>
    <Flash />
</template>

<style scoped>
.public { min-height: 100vh; background: var(--bg); display: flex; flex-direction: column; align-items: center; }
.public-head { width: 100%; background: var(--nav); }
.public-head-in { max-width: 560px; margin: 0 auto; box-sizing: border-box; display: flex; align-items: center; justify-content: space-between; gap: 10px; padding: 12px 16px; }
.public-head-in.wide { max-width: 1120px; }
.brand { display: flex; align-items: center; gap: 10px; text-decoration: none; }
.brand-logo { width: 32px; height: 32px; border-radius: 8px; background: var(--primary); color: #fff; display: flex; align-items: center; justify-content: center; }
.brand-name { color: #fff; font-weight: 700; font-size: 14px; letter-spacing: .02em; }
.brand-sub { color: var(--nav-ink); font-size: 12px; }
.head-login { display: inline-flex; align-items: center; gap: 6px; min-height: 40px; padding: 0 14px; border-radius: 10px; border: 1px solid rgba(255, 255, 255, .22); color: #fff; font-size: 14px; font-weight: 600; text-decoration: none; }
.head-login:hover { background: rgba(255, 255, 255, .1); }
.head-login:focus-visible { outline: 3px solid rgba(255, 255, 255, .5); outline-offset: 2px; }
.public-main { width: 100%; max-width: 560px; box-sizing: border-box; padding: 20px 16px 32px; flex: 1; }
.public-main.wide { max-width: 1120px; padding-top: 32px; }
.public-foot { max-width: 560px; padding: 0 16px 24px; font-size: 12px; color: var(--muted-2); text-align: center; }
.public-foot.wide { max-width: 1120px; }
</style>
