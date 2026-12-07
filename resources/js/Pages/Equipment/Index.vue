<script setup>
import { reactive, watch } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import Icon from '@/Components/Icon.vue';
import Badge from '@/Components/Badge.vue';
import Pagination from '@/Components/Pagination.vue';

const props = defineProps({
    equipment: Object, filters: Object, total: Number, organizationsCount: Number,
    categories: Array, organizations: Array, statuses: Array,
});
const can = usePage().props.auth.can;

const f = reactive({
    search: props.filters.search ?? '',
    category: props.filters.category ?? '',
    organization: props.filters.organization ?? '',
    status: props.filters.status ?? '',
});
let t;
watch(f, () => {
    clearTimeout(t);
    t = setTimeout(() => router.get('/equipements', Object.fromEntries(Object.entries(f).filter(([, v]) => v !== '')), { preserveState: true, replace: true }), 250);
});
const destroy = (e) => {
    if (!e.deletable) {
        alert(`${e.code} a déjà des demandes ou des interventions : sa fiche ne peut pas être supprimée, pour conserver l’historique de maintenance.

Pour le retirer du parc actif, modifiez-le et passez son état à « Hors service ».`);
        return;
    }
    if (confirm(`Supprimer définitivement ${e.code} · ${e.name} ? Ses documents, plans préventifs et son QR code seront supprimés. Cette action est irréversible.`)) {
        router.delete(`/equipements/${e.code}`, { preserveScroll: true });
    }
};
const exportUrl = () => '/equipements/export?' + new URLSearchParams(Object.fromEntries(Object.entries(f).filter(([, v]) => v !== ''))).toString();
</script>

<template>
    <AppLayout title="Parc des équipements">
        <div class="page-head">
            <div>
                <h1 class="h1">Parc des équipements</h1>
                <p class="subtitle">{{ total }} équipement{{ total > 1 ? 's' : '' }} répartis dans {{ organizationsCount }} établissement{{ organizationsCount > 1 ? 's' : '' }}</p>
            </div>
            <div class="page-actions">
                <a :href="exportUrl()" class="btn btn-secondary"><Icon name="sheet" />Exporter (Excel)</a>
                <Link v-if="can['equipment.manage']" href="/equipements/nouveau" class="btn btn-primary"><Icon name="plus" />Ajouter un équipement</Link>
            </div>
        </div>

        <div class="filters">
            <div class="search-box" style="flex: 2 1 260px">
                <Icon name="search" />
                <label for="search" class="sr-only">Rechercher</label>
                <input id="search" v-model="f.search" type="search" class="input input-search" placeholder="Nom, identifiant, n° de série…">
            </div>
            <select v-model="f.category" class="select" aria-label="Catégorie">
                <option value="">Toutes les catégories</option>
                <option v-for="c in categories" :key="c.id" :value="c.id">{{ c.name }}</option>
            </select>
            <select v-if="organizations.length" v-model="f.organization" class="select" aria-label="Établissement">
                <option value="">Tous les établissements</option>
                <option v-for="o in organizations" :key="o.id" :value="o.id">{{ o.label }}</option>
            </select>
            <select v-model="f.status" class="select" aria-label="État">
                <option value="">Tous les états</option>
                <option v-for="s in statuses" :key="s.value" :value="s.value">{{ s.label }}</option>
            </select>
        </div>

        <div class="table-wrap">
            <table class="table" style="min-width: 900px">
                <thead>
                    <tr><th>Identifiant</th><th>Équipement</th><th>Établissement</th><th>Criticité</th><th>État</th><th>Prochain préventif</th><th v-if="can['equipment.manage']"><span class="sr-only">Actions</span></th></tr>
                </thead>
                <tbody>
                    <tr v-for="e in equipment.data" :key="e.id" class="is-link" @click="router.visit(`/equipements/${e.code}`)">
                        <td class="mono strong">{{ e.code }}</td>
                        <td>
                            <Link :href="`/equipements/${e.code}`" class="cell-title" @click.stop>{{ e.name }}</Link>
                            <div class="cell-sub">{{ e.category }}</div>
                        </td>
                        <td>{{ e.organization.label }}</td>
                        <td><Badge :tone="e.criticality.tone">{{ e.criticality.label }}</Badge></td>
                        <td><Badge :tone="e.status.tone" dot>{{ e.status.label }}</Badge></td>
                        <td>
                            <template v-if="e.next_due">
                                <div style="white-space: nowrap">{{ e.next_due.next_due_at }}</div>
                                <div v-if="e.next_due.state !== 'planned'" class="cell-sub" :class="e.next_due.state === 'overdue' ? 'late' : 'soon'">
                                    {{ e.next_due.state === 'overdue' ? 'En retard' : `Dans ${e.next_due.days} j` }}
                                </div>
                            </template>
                            <span v-else class="muted">—</span>
                        </td>
                        <td v-if="can['equipment.manage']" class="actions" @click.stop>
                            <Link :href="`/equipements/${e.code}/modifier`" class="btn btn-ghost btn-sm btn-icon" :aria-label="`Modifier ${e.code}`" title="Modifier"><Icon name="edit" :size="16" /></Link>
                            <button type="button" class="btn btn-ghost btn-sm btn-icon danger-ghost" :aria-label="`Supprimer ${e.code}`" :title="e.deletable ? 'Supprimer' : 'Suppression impossible : historique de maintenance'" @click="destroy(e)"><Icon name="trash" :size="16" /></button>
                        </td>
                    </tr>
                    <tr v-if="!equipment.data.length">
                        <td :colspan="can['equipment.manage'] ? 7 : 6"><div class="empty"><p class="h3">Aucun équipement</p><p class="small">Modifiez les filtres ou ajoutez un équipement.</p></div></td>
                    </tr>
                </tbody>
            </table>
            <Pagination :paginator="equipment" noun="équipements" />
        </div>
    </AppLayout>
</template>

<style scoped>
.filters { display: flex; gap: 12px; flex-wrap: wrap; margin-bottom: 16px; }
.filters .select { flex: 1 1 180px; width: auto; }
.actions { white-space: nowrap; text-align: right; width: 1%; }
.late { color: var(--danger); font-weight: 600; }
.soon { color: var(--warning); font-weight: 600; }
</style>
