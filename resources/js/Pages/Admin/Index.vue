<script setup>
import { ref, watch } from 'vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import Icon from '@/Components/Icon.vue';
import Badge from '@/Components/Badge.vue';
import Modal from '@/Components/Modal.vue';
import Field from '@/Components/Field.vue';
import Pagination from '@/Components/Pagination.vue';

const props = defineProps({
    tab: String, search: String, users: Array, matrix: Array, roles: Array, organizations: Array, categories: Array,
    documentTypes: Array, channels: Array, backup: Object, logs: Object,
});
const tabs = [{ value: 'accounts', label: 'Comptes et droits' }, { value: 'settings', label: 'Paramètres' }, { value: 'journal', label: 'Journal d’activité' }];
const goTab = (tab) => router.get('/administration', { tab });
const q = ref(props.search);
let t;
watch(q, () => { clearTimeout(t); t = setTimeout(() => router.get('/administration', { tab: 'accounts', search: q.value || undefined }, { preserveState: true, replace: true }), 300); });

// Comptes
const userModal = ref(false);
const editingUser = ref(null);
const user = useForm({ name: '', username: '', email: '', phone: '', role: 'user', organization_id: '', is_active: true, password: '' });
const openUser = (u = null) => {
    editingUser.value = u;
    user.clearErrors();
    if (u) Object.assign(user, { name: u.name, username: u.username, email: u.email, phone: u.phone ?? '', role: u.role.value, organization_id: u.organization_id ?? '', is_active: u.is_active, password: '' });
    else user.reset();
    userModal.value = true;
};
const saveUser = () => {
    const opts = { preserveScroll: true, onSuccess: () => (userModal.value = false) };
    user.transform((d) => {
        const data = { ...d, phone: d.phone || null, organization_id: d.organization_id || null };
        if (editingUser.value || !d.password) delete data.password;
        return data;
    });
    editingUser.value ? user.put(`/administration/comptes/${editingUser.value.id}`, opts) : user.post('/administration/comptes', opts);
};
const toggleActive = (u) => {
    if (!confirm(u.is_active ? `Désactiver le compte de ${u.name} ? La personne ne pourra plus se connecter.` : `Réactiver le compte de ${u.name} ?`)) return;
    router.put(`/administration/comptes/${u.id}`, { name: u.name, username: u.username, email: u.email, phone: u.phone, role: u.role.value, organization_id: u.organization_id, is_active: !u.is_active }, { preserveScroll: true });
};
const resetPassword = (u) => {
    if (confirm(`Générer un nouveau mot de passe provisoire pour ${u.name} ? L’ancien ne fonctionnera plus.`)) router.post(`/administration/comptes/${u.id}/mot-de-passe`, {}, { preserveScroll: true });
};

// Canaux
const channels = useForm({ channels: props.channels.map((c) => ({ ...c })) });
const saveChannels = () => channels.put('/notifications/canaux', { preserveScroll: true });

const backupRunning = ref(false);
const runBackup = () => router.post('/administration/sauvegarde', {}, { preserveScroll: true, onStart: () => (backupRunning.value = true), onFinish: () => (backupRunning.value = false) });

const journalFilter = ref(new URLSearchParams(window.location.search).get('action') ?? '');
watch(journalFilter, (v) => router.get('/administration', { tab: 'journal', action: v || undefined }, { preserveState: true, replace: true }));
</script>

<template>
    <AppLayout title="Administration">
        <div class="page-head">
            <div>
                <h1 class="h1">Administration</h1>
                <p class="subtitle">Comptes, droits, notifications, sauvegarde et journal d’activité</p>
            </div>
            <div class="page-actions">
                <button v-if="tab === 'accounts'" type="button" class="btn btn-primary" @click="openUser()"><Icon name="plus" />Créer un compte</button>
            </div>
        </div>

        <div class="tabs" role="tablist" style="margin-bottom: 20px">
            <button v-for="tb in tabs" :key="tb.value" type="button" role="tab" class="tab" :class="{ 'is-active': tab === tb.value }" @click="goTab(tb.value)">{{ tb.label }}</button>
        </div>

        <!-- Comptes -->
        <template v-if="tab === 'accounts'">
            <section class="card card-flush" style="margin-bottom: 20px">
                <div style="padding: 16px 20px 0"><div class="search-box" style="max-width: 360px"><Icon name="search" /><input v-model="q" type="search" class="input input-search" placeholder="Nom, identifiant, e-mail…" aria-label="Rechercher un compte"></div></div>
                <div class="table-wrap" style="border: 0; margin-top: 12px">
                    <table class="table" style="min-width: 860px">
                        <thead><tr><th>Nom</th><th>Rôle</th><th>Établissement</th><th>Dernière connexion</th><th>État</th><th /></tr></thead>
                        <tbody>
                            <tr v-for="u in users" :key="u.id" :class="{ inactive: !u.is_active }">
                                <td><div class="row" style="gap: 10px"><span class="avatar avatar-sm">{{ u.name.split(' ').map((p) => p[0]).join('').slice(0, 2).toUpperCase() }}</span><div><div class="strong">{{ u.name }}<span v-if="u.is_self" class="xs muted"> (vous)</span></div><div class="cell-sub">{{ u.username }} · {{ u.email }}</div></div></div></td>
                                <td><Badge :tone="u.role.tone">{{ u.role.label }}</Badge></td>
                                <td>{{ u.organization }}</td>
                                <td class="muted">{{ u.last_login }}</td>
                                <td><Badge :tone="u.is_active ? 'success' : 'neutral'" dot>{{ u.is_active ? 'Actif' : 'Désactivé' }}</Badge></td>
                                <td style="white-space: nowrap; text-align: right">
                                    <button type="button" class="btn btn-ghost btn-sm" @click="openUser(u)">Modifier</button>
                                    <button type="button" class="btn btn-ghost btn-sm" @click="resetPassword(u)">Mot de passe</button>
                                    <button v-if="!u.is_self" type="button" class="btn btn-ghost btn-sm" @click="toggleActive(u)">{{ u.is_active ? 'Désactiver' : 'Réactiver' }}</button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="card">
                <div class="card-head"><h2 class="h2">Matrice des droits</h2></div>
                <div class="table-wrap">
                    <table class="table">
                        <thead><tr><th>Droit</th><th v-for="r in roles" :key="r.value" style="text-align: center">{{ r.label }}</th></tr></thead>
                        <tbody>
                            <tr v-for="m in matrix" :key="m.key">
                                <td>{{ m.label }}</td>
                                <td v-for="r in roles" :key="r.value" style="text-align: center">
                                    <Icon v-if="m.roles[r.value]" name="check" :size="18" style="color: var(--success)" /><span v-else class="muted" aria-label="Non">—</span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <p class="xs muted" style="margin: 12px 0 0">Les droits sont attachés aux rôles. Un utilisateur ne voit que les équipements et demandes de son établissement ; l’équipe MEDICA FASO voit tous les sites.</p>
            </section>
        </template>

        <!-- Paramètres -->
        <div v-else-if="tab === 'settings'" class="stack">
            <div class="grid-2" style="align-items: start">
                <section class="card">
                    <div class="card-head"><h2 class="h2">Établissements et catégories</h2></div>
                    <p class="small" style="margin: 0 0 12px">Les établissements clients, leurs QR codes et les catégories d’équipement se gèrent dans la page Configuration.</p>
                    <Link href="/configuration" class="btn btn-secondary"><Icon name="settings" />Ouvrir la configuration</Link>
                </section>

                <section class="card">
                    <div class="card-head"><h2 class="h2">Sauvegarde</h2></div>
                    <p class="small" style="margin: 0 0 12px">Sauvegarde automatique de la base chaque nuit à 3 h. Dernière sauvegarde :
                        <strong>{{ backup.last ?? 'aucune' }}</strong>
                        <Badge v-if="backup.status" :tone="backup.status === 'success' ? 'success' : 'danger'">{{ backup.status === 'success' ? 'Réussie' : 'Échec' }}</Badge>
                    </p>
                    <p v-if="backup.status === 'error' && backup.message" class="notice notice-danger small"><Icon name="alert" :size="16" /><span>{{ backup.message }}</span></p>
                    <button type="button" class="btn btn-secondary" :disabled="backupRunning" @click="runBackup"><Icon name="database" />{{ backupRunning ? 'Sauvegarde en cours…' : 'Lancer une sauvegarde maintenant' }}</button>
                </section>
            </div>

            <section class="card">
                <div class="card-head"><div><h2 class="h2">Canaux de notification</h2><p class="xs muted" style="margin: 2px 0 0">Choisissez comment chaque événement est communiqué.</p></div></div>
                <div class="table-wrap">
                    <table class="table">
                        <thead><tr><th>Événement</th><th style="text-align: center">Plateforme</th><th style="text-align: center">E-mail</th><th style="text-align: center">SMS</th></tr></thead>
                        <tbody>
                            <tr v-for="c in channels.channels" :key="c.id">
                                <td>{{ c.label }}</td>
                                <td style="text-align: center"><input v-model="c.platform" type="checkbox" class="checkbox" :aria-label="`${c.label} : plateforme`"></td>
                                <td style="text-align: center"><input v-model="c.email" type="checkbox" class="checkbox" :aria-label="`${c.label} : e-mail`"></td>
                                <td style="text-align: center"><input v-model="c.sms" type="checkbox" class="checkbox" :aria-label="`${c.label} : SMS`"></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div class="row" style="justify-content: flex-end; margin-top: 12px"><button type="button" class="btn btn-primary" :disabled="channels.processing || !channels.isDirty" @click="saveChannels">Enregistrer les canaux</button></div>
            </section>
        </div>

        <!-- Journal -->
        <section v-else class="card card-flush">
            <div style="padding: 16px 20px 0">
                <select v-model="journalFilter" class="select" style="width: auto" aria-label="Type d’action">
                    <option value="">Toutes les actions</option>
                    <option value="auth">Connexions</option>
                    <option value="request">Demandes</option>
                    <option value="analysis">Décisions</option>
                    <option value="intervention">Interventions</option>
                    <option value="equipment">Équipements</option>
                    <option value="rule">Règles</option>
                    <option value="user">Comptes</option>
                    <option value="qr">QR codes</option>
                    <option value="settings">Paramètres</option>
                </select>
            </div>
            <div class="table-wrap" style="border: 0; margin-top: 12px">
                <table class="table" style="min-width: 760px">
                    <thead><tr><th>Date</th><th>Par</th><th>Action</th><th>Adresse IP</th></tr></thead>
                    <tbody>
                        <tr v-for="l in logs.data" :key="l.id">
                            <td class="muted" style="white-space: nowrap">{{ l.when }}</td>
                            <td>{{ l.actor ?? 'Système' }}</td>
                            <td>{{ l.description }}<div class="cell-sub mono">{{ l.action }}</div></td>
                            <td class="mono xs">{{ l.ip ?? '—' }}</td>
                        </tr>
                        <tr v-if="!logs.data.length"><td colspan="4"><div class="empty"><p class="h3">Aucune entrée</p></div></td></tr>
                    </tbody>
                </table>
                <Pagination :paginator="logs" noun="entrées" />
            </div>
        </section>

        <Modal :show="userModal" :title="editingUser ? `Modifier le compte de ${editingUser.name}` : 'Créer un compte'" @close="userModal = false">
            <form id="userform" class="stack" style="gap: 14px" @submit.prevent="saveUser">
                <div class="grid-2">
                    <Field label="Nom complet" for="uname" :error="user.errors.name"><input id="uname" v-model="user.name" class="input" required></Field>
                    <Field label="Identifiant" for="ulogin" :error="user.errors.username" help="Minuscules, ex. f.compaore"><input id="ulogin" v-model="user.username" class="input" required @input="user.username = user.username.toLowerCase()"></Field>
                    <Field label="E-mail" for="uemail" :error="user.errors.email"><input id="uemail" v-model="user.email" type="email" class="input" required></Field>
                    <Field label="Téléphone" for="uphone" optional :error="user.errors.phone" help="Pour les alertes SMS."><input id="uphone" v-model="user.phone" type="tel" class="input"></Field>
                    <Field label="Rôle" for="urole" :error="user.errors.role">
                        <select id="urole" v-model="user.role" class="select"><option v-for="r in roles" :key="r.value" :value="r.value">{{ r.label }}</option></select>
                    </Field>
                    <Field v-if="user.role === 'user'" label="Établissement" for="uorg" :error="user.errors.organization_id">
                        <select id="uorg" v-model="user.organization_id" class="select"><option value="" disabled>Choisir…</option><option v-for="o in organizations" :key="o.id" :value="o.id">{{ o.label }}</option></select>
                    </Field>
                </div>
                <Field v-if="!editingUser" label="Mot de passe" for="upass" optional :error="user.errors.password" help="Laissez vide pour générer un mot de passe provisoire affiché une seule fois.">
                    <input id="upass" v-model="user.password" type="password" class="input" autocomplete="new-password">
                </Field>
                <label v-if="editingUser && !editingUser.is_self" class="row" style="gap: 8px; cursor: pointer"><input v-model="user.is_active" type="checkbox" class="checkbox"><span class="small">Compte actif</span></label>
            </form>
            <template #footer>
                <button type="button" class="btn btn-secondary" @click="userModal = false">Annuler</button>
                <button type="submit" form="userform" class="btn btn-primary" :disabled="user.processing">Enregistrer</button>
            </template>
        </Modal>

    </AppLayout>
</template>

<style scoped>
tr.inactive td { opacity: .55; }
</style>
