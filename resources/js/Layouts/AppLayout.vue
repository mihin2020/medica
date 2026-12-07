<script setup>
import { computed, ref, watch } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import Icon from '@/Components/Icon.vue';
import Flash from '@/Components/Flash.vue';

const props = defineProps({
    title: { type: String, default: null },
});

const page = usePage();
const user = computed(() => page.props.auth.user);
const can = computed(() => page.props.auth.can);
const counters = computed(() => page.props.counters ?? {});
const isStaff = computed(() => user.value.role !== 'user');

// Navigation filtrée selon la matrice des droits : on n'affiche jamais un lien interdit.
const nav = computed(() => [
    { label: 'Tableau de bord', icon: 'dashboard', href: '/tableau-de-bord', match: '/tableau-de-bord', show: can.value['dashboard.view'] },
    { label: 'Parc des équipements', icon: 'monitor', href: '/equipements', match: '/equipements', show: true },
    { label: 'Demandes', icon: 'inbox', href: '/demandes', match: '/demandes', show: true, badge: counters.value.requests },
    { label: 'Signaler une anomalie', icon: 'alert', href: '/signaler', match: '/signaler', show: can.value['requests.create'] },
    { label: 'Maintenance préventive', icon: 'calendar', href: '/preventif', match: '/preventif', show: isStaff.value },
    { label: 'Documents', icon: 'file', href: '/documents', match: '/documents', show: true },
    { label: 'Base de connaissances', icon: 'book', href: '/connaissances', match: '/connaissances', show: isStaff.value },
    { label: 'Pièces de rechange', icon: 'box', href: '/pieces', match: '/pieces', show: isStaff.value },
    { label: 'Assistant documentaire', icon: 'sparkles', href: '/assistant', match: '/assistant', show: can.value['assistant.use'] },
    { label: 'Configuration', icon: 'settings', href: '/configuration', match: '/configuration', show: can.value['settings.manage'] },
    { label: 'Administration', icon: 'users', href: '/administration', match: '/administration', show: can.value['users.manage'] },
].filter((i) => i.show));

const currentPath = computed(() => page.url.split('?')[0]);
const isActive = (item) => currentPath.value.startsWith(item.match)
    || (item.match === '/demandes' && currentPath.value.startsWith('/interventions'));

const q = ref('');
const search = () => {
    if (q.value.trim().length >= 2) router.get('/recherche', { q: q.value.trim() });
};

const mobileOpen = ref(false);
const userMenu = ref(false);
watch(() => page.url, () => {
    mobileOpen.value = false;
    userMenu.value = false;
});
const logout = () => router.post('/deconnexion');
</script>

<template>
    <Head :title="props.title" />
    <div class="shell">
        <nav class="sidebar no-print" :class="{ 'is-open': mobileOpen }" aria-label="Navigation principale">
            <div class="brand">
                <div class="brand-logo"><Icon name="wrench" :size="20" /></div>
                <div>
                    <div class="brand-name">MEDICA FASO</div>
                    <div class="brand-sub">Maintenance biomédicale</div>
                </div>
            </div>
            <Link
                v-for="item in nav"
                :key="item.href"
                :href="item.href"
                class="nav-link"
                :class="{ 'is-active': isActive(item) }"
                :aria-current="isActive(item) ? 'page' : undefined"
            >
                <Icon :name="item.icon" />
                <span>{{ item.label }}</span>
                <span v-if="item.badge" class="nav-badge">{{ item.badge }}</span>
            </Link>
            <div class="sidebar-foot">
                <button type="button" class="nav-link" @click="logout"><Icon name="logout" /><span>Se déconnecter</span></button>
            </div>
        </nav>
        <div v-if="mobileOpen" class="scrim" @click="mobileOpen = false" />

        <div class="main-col">
            <header class="topbar no-print">
                <button type="button" class="btn btn-secondary btn-icon menu-btn" aria-label="Ouvrir le menu" @click="mobileOpen = true">
                    <Icon name="menu" />
                </button>
                <form class="search-box topsearch" role="search" @submit.prevent="search">
                    <Icon name="search" />
                    <label for="gsearch" class="sr-only">Rechercher</label>
                    <input id="gsearch" v-model="q" type="search" class="input input-search" placeholder="Rechercher un équipement, une demande, un document…">
                </form>
                <div class="top-right">
                    <Link
                        href="/notifications"
                        class="bell"
                        :aria-label="`Notifications, ${counters.notifications || 0} non lues`"
                    >
                        <Icon name="bell" :size="20" />
                        <span v-if="counters.notifications" class="bell-count">{{ counters.notifications > 99 ? '99+' : counters.notifications }}</span>
                    </Link>
                    <div class="user-wrap">
                        <button type="button" class="user" :aria-expanded="userMenu" @click="userMenu = !userMenu">
                            <div class="avatar">{{ user.initials }}</div>
                            <div class="user-text">
                                <div class="user-name">{{ user.name }}</div>
                                <div class="user-role">{{ user.role_label }}</div>
                            </div>
                            <Icon name="chevronDown" :size="16" />
                        </button>
                        <div v-if="userMenu" class="user-menu">
                            <button type="button" class="menu-item" @click="logout"><Icon name="logout" :size="16" /> Se déconnecter</button>
                        </div>
                    </div>
                </div>
            </header>
            <main class="page">
                <slot />
            </main>
        </div>
    </div>
    <Flash />
</template>

<style scoped>
.shell { min-height: 100vh; display: flex; background: var(--bg); }
.sidebar { flex: 0 0 260px; background: var(--nav); padding: 20px 14px; box-sizing: border-box; display: flex; flex-direction: column; gap: 4px; position: sticky; top: 0; height: 100vh; overflow-y: auto; }
.brand { display: flex; align-items: center; gap: 10px; padding: 4px 8px 22px; }
.brand-logo { width: 36px; height: 36px; border-radius: 9px; background: var(--primary); display: flex; align-items: center; justify-content: center; color: #fff; }
.brand-name { color: #fff; font-weight: 700; font-size: 15px; letter-spacing: 0.02em; }
.brand-sub { color: var(--nav-ink); font-size: 12px; }
.nav-link { display: flex; align-items: center; gap: 12px; min-height: 44px; padding: 0 12px; border-radius: 8px; text-decoration: none; font-size: 14px; color: var(--nav-ink); background: none; border: 0; font-family: inherit; cursor: pointer; text-align: left; width: 100%; box-sizing: border-box; }
.nav-link:hover { background: rgba(255, 255, 255, .06); color: #fff; }
.nav-link.is-active { background: var(--nav-active); color: #fff; font-weight: 600; }
.nav-badge { margin-left: auto; background: var(--danger-strong); color: #fff; font-size: 11px; font-weight: 700; padding: 1px 7px; border-radius: 999px; }
.sidebar-foot { margin-top: auto; padding-top: 16px; border-top: 1px solid rgba(255, 255, 255, .08); }
.main-col { flex: 1 1 auto; min-width: 0; display: flex; flex-direction: column; }
.topbar { display: flex; align-items: center; gap: 16px; padding: 14px 32px; background: #fff; border-bottom: 1px solid var(--line); position: sticky; top: 0; z-index: 20; }
.topsearch { flex: 1 1 320px; max-width: 520px; }
.top-right { margin-left: auto; display: flex; align-items: center; gap: 12px; }
.bell { position: relative; width: 44px; height: 44px; border-radius: 10px; display: flex; align-items: center; justify-content: center; color: var(--muted); border: 1px solid var(--line); text-decoration: none; }
.bell:hover { background: var(--bg-soft); color: var(--ink); }
.bell-count { position: absolute; top: 5px; right: 5px; min-width: 16px; height: 16px; padding: 0 3px; box-sizing: border-box; border-radius: 999px; background: var(--danger-strong); color: #fff; font-size: 10px; font-weight: 700; display: flex; align-items: center; justify-content: center; }
.user-wrap { position: relative; }
.user { display: flex; align-items: center; gap: 10px; background: none; border: 0; cursor: pointer; font-family: inherit; padding: 4px; border-radius: 10px; color: var(--muted-2); }
.user:hover { background: var(--bg-soft); }
.user-text { text-align: left; }
.user-name { font-size: 14px; font-weight: 600; color: var(--ink); }
.user-role { font-size: 12px; color: var(--muted-2); }
.user-menu { position: absolute; right: 0; top: calc(100% + 6px); background: #fff; border: 1px solid var(--line); border-radius: 10px; box-shadow: 0 12px 24px rgba(16, 24, 40, .12); padding: 6px; min-width: 200px; z-index: 30; }
.menu-item { display: flex; align-items: center; gap: 10px; width: 100%; padding: 10px 12px; border: 0; background: none; border-radius: 8px; font: inherit; color: var(--ink); cursor: pointer; }
.menu-item:hover { background: var(--bg-soft); }
.menu-btn, .scrim { display: none; }
@media (max-width: 960px) {
    .sidebar { position: fixed; left: 0; top: 0; z-index: 40; transform: translateX(-100%); transition: transform .2s ease; }
    .sidebar.is-open { transform: none; }
    .scrim { display: block; position: fixed; inset: 0; background: rgba(16, 24, 40, .4); z-index: 35; }
    .menu-btn { display: inline-flex; }
    .topbar { padding: 12px 16px; gap: 10px; }
    .user-text { display: none; }
}
@media print { .shell { display: block; } }
</style>
