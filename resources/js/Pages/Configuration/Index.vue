<script setup>
import { computed, ref, watch } from 'vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import Icon from '@/Components/Icon.vue';
import Badge from '@/Components/Badge.vue';
import Modal from '@/Components/Modal.vue';
import Field from '@/Components/Field.vue';
import { plural } from '@/utils';

const props = defineProps({ tab: String, search: String, organizations: Array, categories: Array, counts: Object });

const tabs = computed(() => [
    { value: 'organizations', label: 'Établissements', icon: 'building', count: props.counts.organizations },
    { value: 'categories', label: 'Catégories d’équipement', icon: 'layers', count: props.counts.categories },
]);
const goTab = (tab) => router.get('/configuration', { tab }, { preserveScroll: true });
const q = ref(props.search ?? '');
let t;
watch(q, () => {
    clearTimeout(t);
    t = setTimeout(() => router.get('/configuration', { tab: props.tab, search: q.value || undefined }, { preserveState: true, preserveScroll: true, replace: true }), 300);
});

/* ---------- Établissements ---------- */
const orgModal = ref(false);
const editingOrg = ref(null);
const org = useForm({ name: '', short_name: '', city: '', address: '', contact_name: '', contact_phone: '', contact_email: '', is_active: true });
const openOrg = (o = null) => {
    editingOrg.value = o;
    org.clearErrors();
    if (o) {
        Object.assign(org, {
            name: o.name, short_name: o.short_name ?? '', city: o.city, address: o.address ?? '', contact_name: o.contact_name ?? '',
            contact_phone: o.contact_phone ?? '', contact_email: o.contact_email ?? '', is_active: o.is_active,
        });
    } else {
        org.reset();
    }
    orgModal.value = true;
};
const saveOrg = () => {
    const opts = { preserveScroll: true, onSuccess: () => (orgModal.value = false) };
    org.transform((d) => Object.fromEntries(Object.entries(d).map(([k, v]) => [k, v === '' ? null : v])));
    editingOrg.value ? org.put(`/configuration/etablissements/${editingOrg.value.id}`, opts) : org.post('/configuration/etablissements', opts);
};
const toggleOrg = (o) => {
    const msg = o.is_active
        ? `Désactiver ${o.name} ? Son QR code et ceux de ses appareils n’accepteront plus de signalement.`
        : `Réactiver ${o.name} ?`;
    if (!confirm(msg)) return;
    router.put(`/configuration/etablissements/${o.id}`, {
        name: o.name, short_name: o.short_name, city: o.city, address: o.address, contact_name: o.contact_name,
        contact_phone: o.contact_phone, contact_email: o.contact_email, is_active: !o.is_active,
    }, { preserveScroll: true });
};
const deleteOrg = (o) => {
    if (!o.deletable) {
        alert(`${o.name} est utilisé (${plural(o.equipment_count, 'équipement')}, ${plural(o.users_count, 'compte')}, ${plural(o.requests_count, 'demande')}) : il ne peut pas être supprimé.\n\nDésactivez-le pour bloquer les nouveaux signalements tout en gardant l’historique.`);
        return;
    }
    if (confirm(`Supprimer définitivement ${o.name} ? Cette action est irréversible.`)) router.delete(`/configuration/etablissements/${o.id}`, { preserveScroll: true });
};
const regenOrg = (o) => {
    if (confirm(`Régénérer le QR code de ${o.name} ? Les affiches déjà imprimées ne fonctionneront plus.`)) router.post(`/configuration/etablissements/${o.id}/qr/regenerer`, {}, { preserveScroll: true });
};
const copied = ref(null);
const copy = async (o) => {
    try { await navigator.clipboard.writeText(o.qr_url); copied.value = o.id; setTimeout(() => (copied.value = null), 1500); } catch { prompt('Lien à copier :', o.qr_url); }
};

/* ---------- Catégories ---------- */
const catModal = ref(false);
const editingCat = ref(null);
const cat = useForm({ name: '', code: '' });
const openCat = (c = null) => {
    editingCat.value = c;
    cat.clearErrors();
    if (c) Object.assign(cat, { name: c.name, code: c.code });
    else cat.reset();
    catModal.value = true;
};
const saveCat = () => {
    const opts = { preserveScroll: true, onSuccess: () => (catModal.value = false) };
    editingCat.value ? cat.put(`/configuration/categories/${editingCat.value.id}`, opts) : cat.post('/configuration/categories', opts);
};
const deleteCat = (c) => {
    if (!c.deletable) {
        alert(`La catégorie « ${c.name} » est utilisée par ${plural(c.equipment_count, 'équipement')} : réaffectez-les à une autre catégorie avant de la supprimer.`);
        return;
    }
    if (confirm(`Supprimer la catégorie « ${c.name} » ?${c.rules_count ? ` Ses ${c.rules_count} règle(s) deviendront générales.` : ''}`)) {
        router.delete(`/configuration/categories/${c.id}`, { preserveScroll: true });
    }
};
</script>

<template>
    <AppLayout title="Configuration">
        <div class="page-head">
            <div>
                <h1 class="h1">Configuration</h1>
                <p class="subtitle">Données de référence de la plateforme : établissements clients et catégories d’équipement</p>
            </div>
            <div class="page-actions">
                <button v-if="tab === 'organizations'" type="button" class="btn btn-primary" @click="openOrg()"><Icon name="plus" />Ajouter un établissement</button>
                <button v-else type="button" class="btn btn-primary" @click="openCat()"><Icon name="plus" />Ajouter une catégorie</button>
            </div>
        </div>

        <div class="tabs" role="tablist" style="margin-bottom: 20px">
            <button v-for="tb in tabs" :key="tb.value" type="button" role="tab" class="tab" :class="{ 'is-active': tab === tb.value }" :aria-selected="tab === tb.value" @click="goTab(tb.value)">
                {{ tb.label }}<span class="count-pill">{{ tb.count }}</span>
            </button>
        </div>

        <div class="toolbar">
            <div class="search-box" style="max-width: 380px; flex: 1">
                <Icon name="search" />
                <input v-model="q" type="search" class="input input-search" :placeholder="tab === 'organizations' ? 'Nom, ville, contact…' : 'Nom ou code…'" :aria-label="tab === 'organizations' ? 'Rechercher un établissement' : 'Rechercher une catégorie'">
            </div>
        </div>

        <!-- Établissements -->
        <template v-if="tab === 'organizations'">
            <div v-if="organizations.length" class="orgs">
                <article v-for="o in organizations" :key="o.id" class="card org" :class="{ inactive: !o.is_active }">
                    <div class="org-top">
                        <img :src="`/etablissements/${o.id}/qr.svg`" :alt="`QR code de ${o.name}`" width="88" height="88" class="org-qr">
                        <div style="min-width: 0; flex: 1">
                            <div class="row" style="gap: 8px; justify-content: space-between; align-items: flex-start">
                                <div style="min-width: 0">
                                    <p class="h3" style="margin: 0">{{ o.name }}</p>
                                    <p class="xs muted" style="margin: 2px 0 0"><Icon name="mapPin" :size="12" /> {{ o.city }}<template v-if="o.short_name"> · {{ o.short_name }}</template></p>
                                </div>
                                <Badge :tone="o.is_active ? 'success' : 'neutral'" dot>{{ o.is_active ? 'Actif' : 'Inactif' }}</Badge>
                            </div>
                            <div class="stats">
                                <span><strong>{{ o.equipment_count }}</strong> équip.</span>
                                <span><strong>{{ o.users_count }}</strong> compte{{ o.users_count > 1 ? 's' : '' }}</span>
                                <span><strong>{{ o.requests_count }}</strong> demande{{ o.requests_count > 1 ? 's' : '' }}</span>
                            </div>
                        </div>
                    </div>
                    <dl class="contact">
                        <div><dt>Adresse</dt><dd :class="{ muted: !o.address }">{{ o.address || 'À compléter' }}</dd></div>
                        <div><dt>Contact</dt><dd :class="{ muted: !o.contact_name }">{{ o.contact_name || '—' }}<template v-if="o.contact_phone"> · {{ o.contact_phone }}</template></dd></div>
                        <div v-if="o.contact_email"><dt>E-mail</dt><dd>{{ o.contact_email }}</dd></div>
                    </dl>
                    <div class="org-actions">
                        <Link :href="o.labels_url" class="btn btn-secondary btn-sm"><Icon name="printer" :size="14" />Affiche et étiquettes</Link>
                        <button type="button" class="btn btn-ghost btn-sm" @click="copy(o)"><Icon name="paperclip" :size="14" />{{ copied === o.id ? 'Lien copié' : 'Copier le lien' }}</button>
                        <span class="spacer" />
                        <button type="button" class="btn btn-ghost btn-sm btn-icon" title="Modifier" :aria-label="`Modifier ${o.name}`" @click="openOrg(o)"><Icon name="edit" :size="16" /></button>
                        <button type="button" class="btn btn-ghost btn-sm btn-icon" title="Régénérer le QR code" :aria-label="`Régénérer le QR code de ${o.name}`" @click="regenOrg(o)"><Icon name="refresh" :size="16" /></button>
                        <button type="button" class="btn btn-ghost btn-sm btn-icon" :title="o.is_active ? 'Désactiver' : 'Réactiver'" :aria-label="o.is_active ? `Désactiver ${o.name}` : `Réactiver ${o.name}`" @click="toggleOrg(o)"><Icon :name="o.is_active ? 'pause' : 'play'" :size="16" /></button>
                        <button type="button" class="btn btn-ghost btn-sm btn-icon danger-ghost" :title="o.deletable ? 'Supprimer' : 'Suppression impossible : établissement utilisé'" :aria-label="`Supprimer ${o.name}`" @click="deleteOrg(o)"><Icon name="trash" :size="16" /></button>
                    </div>
                </article>
            </div>
            <div v-else class="card empty"><p class="h3">Aucun établissement</p><p class="small">{{ search ? 'Aucun résultat pour cette recherche.' : 'Ajoutez le premier établissement client.' }}</p></div>
        </template>

        <!-- Catégories -->
        <section v-else class="card card-flush">
            <div class="table-wrap" style="border: 0">
                <table class="table" style="min-width: 640px">
                    <thead><tr><th>Catégorie</th><th>Code</th><th>Équipements</th><th>Règles</th><th>Documents</th><th><span class="sr-only">Actions</span></th></tr></thead>
                    <tbody>
                        <tr v-for="c in categories" :key="c.id">
                            <td class="strong">{{ c.name }}</td>
                            <td><span class="mono code-pill">{{ c.code }}</span></td>
                            <td>{{ c.equipment_count }}</td>
                            <td>{{ c.rules_count }}</td>
                            <td>{{ c.documents_count }}</td>
                            <td class="actions">
                                <button type="button" class="btn btn-ghost btn-sm btn-icon" title="Modifier" :aria-label="`Modifier ${c.name}`" @click="openCat(c)"><Icon name="edit" :size="16" /></button>
                                <button type="button" class="btn btn-ghost btn-sm btn-icon danger-ghost" :title="c.deletable ? 'Supprimer' : 'Suppression impossible : catégorie utilisée'" :aria-label="`Supprimer ${c.name}`" @click="deleteCat(c)"><Icon name="trash" :size="16" /></button>
                            </td>
                        </tr>
                        <tr v-if="!categories.length"><td colspan="6"><div class="empty"><p class="h3">Aucune catégorie</p></div></td></tr>
                    </tbody>
                </table>
            </div>
            <p class="xs muted" style="margin: 0; padding: 12px 20px 16px">Le code (2 à 10 lettres) sert à nommer les règles du système expert : R-<strong>HEM</strong>-004.</p>
        </section>

        <Modal :show="orgModal" :title="editingOrg ? 'Modifier l’établissement' : 'Ajouter un établissement'" @close="orgModal = false">
            <form id="orgform" class="stack" style="gap: 14px" @submit.prevent="saveOrg">
                <div class="grid-2">
                    <Field label="Nom" for="oname" :error="org.errors.name"><input id="oname" v-model="org.name" class="input" placeholder="ex. Laboratoire du Site A" required></Field>
                    <Field label="Nom court" for="oshort" optional :error="org.errors.short_name"><input id="oshort" v-model="org.short_name" class="input" placeholder="ex. Site A"></Field>
                    <Field label="Ville" for="ocity" :error="org.errors.city"><input id="ocity" v-model="org.city" class="input" placeholder="ex. Ouagadougou" required></Field>
                    <Field label="Adresse" for="oaddr" optional :error="org.errors.address"><input id="oaddr" v-model="org.address" class="input"></Field>
                    <Field label="Contact" for="ocname" optional :error="org.errors.contact_name"><input id="ocname" v-model="org.contact_name" class="input"></Field>
                    <Field label="Téléphone du contact" for="ocphone" optional :error="org.errors.contact_phone"><input id="ocphone" v-model="org.contact_phone" type="tel" class="input" placeholder="+226 …"></Field>
                    <Field label="E-mail du contact" for="ocemail" optional :error="org.errors.contact_email"><input id="ocemail" v-model="org.contact_email" type="email" class="input"></Field>
                </div>
                <label v-if="editingOrg" class="row" style="gap: 8px; cursor: pointer"><input v-model="org.is_active" type="checkbox" class="checkbox"><span class="small">Établissement actif (un établissement inactif n’accepte plus de signalement par QR code)</span></label>
                <p v-else class="xs muted" style="margin: 0">Un QR code d’établissement est créé automatiquement à l’enregistrement.</p>
            </form>
            <template #footer>
                <button type="button" class="btn btn-secondary" @click="orgModal = false">Annuler</button>
                <button type="submit" form="orgform" class="btn btn-primary" :disabled="org.processing">Enregistrer</button>
            </template>
        </Modal>

        <Modal :show="catModal" :title="editingCat ? 'Modifier la catégorie' : 'Ajouter une catégorie'" @close="catModal = false">
            <form id="catform" class="stack" style="gap: 14px" @submit.prevent="saveCat">
                <Field label="Nom" for="cname" :error="cat.errors.name"><input id="cname" v-model="cat.name" class="input" placeholder="ex. Hématologie" required></Field>
                <Field label="Code" for="ccode" :error="cat.errors.code" help="2 à 10 lettres, utilisé dans le nom des règles (R-HEM-004).">
                    <input id="ccode" v-model="cat.code" class="input mono" placeholder="ex. HEM" maxlength="10" required style="max-width: 160px" @input="cat.code = cat.code.toUpperCase()">
                </Field>
            </form>
            <template #footer>
                <button type="button" class="btn btn-secondary" @click="catModal = false">Annuler</button>
                <button type="submit" form="catform" class="btn btn-primary" :disabled="cat.processing">Enregistrer</button>
            </template>
        </Modal>
    </AppLayout>
</template>

<style scoped>
.toolbar { display: flex; gap: 12px; margin-bottom: 16px; }
.orgs { display: grid; grid-template-columns: repeat(auto-fill, minmax(380px, 1fr)); gap: 16px; }
.org { display: flex; flex-direction: column; gap: 14px; }
.org.inactive { opacity: .7; }
.org-top { display: flex; gap: 14px; align-items: flex-start; }
.org-qr { border: 1px solid var(--line); border-radius: 10px; padding: 4px; background: #fff; flex-shrink: 0; }
.stats { display: flex; gap: 14px; flex-wrap: wrap; margin-top: 10px; font-size: 13px; color: var(--muted); }
.stats strong { color: var(--ink); }
.contact { margin: 0; display: grid; gap: 6px; padding: 12px 14px; background: var(--bg-soft); border-radius: 10px; }
.contact div { display: grid; grid-template-columns: 80px 1fr; gap: 8px; font-size: 13px; }
.contact dt { color: var(--muted-2); }
.contact dd { margin: 0; color: var(--ink-2); min-width: 0; overflow-wrap: anywhere; }
.org-actions { display: flex; gap: 4px; align-items: center; flex-wrap: wrap; margin-top: auto; }
.spacer { flex: 1; }
.actions { white-space: nowrap; text-align: right; width: 1%; }
.code-pill { background: var(--bg-soft); border: 1px solid var(--line); border-radius: 6px; padding: 2px 8px; font-size: 12px; }
@media (max-width: 560px) { .orgs { grid-template-columns: 1fr; } }
</style>
