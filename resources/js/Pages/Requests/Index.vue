<script setup>
import { computed, reactive, watch } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import Icon from '@/Components/Icon.vue';
import Badge from '@/Components/Badge.vue';
import PriorityTag from '@/Components/PriorityTag.vue';
import Pagination from '@/Components/Pagination.vue';

const props = defineProps({ requests: Object, counts: Array, tabs: Array, filters: Object, organizations: Array, statuses: Array });
const can = usePage().props.auth.can;
const f = reactive({
    tab: props.filters.tab, status: props.filters.status ?? '', organization: props.filters.organization ?? '', search: props.filters.search ?? '',
});
let t;
const query = () => Object.fromEntries(Object.entries(f).filter(([, v]) => v));
// URLSearchParams n'est pas accessible dans le template Vue : le lien est calculé ici.
const exportUrl = computed(() => '/demandes/export?' + new URLSearchParams(query()).toString());
const apply = () => router.get('/demandes', query(), { preserveState: true, replace: true });
watch(() => [f.tab, f.status, f.organization], apply);
watch(() => f.search, () => { clearTimeout(t); t = setTimeout(apply, 300); });
const pickStatus = (s) => {
    f.status = f.status === s ? '' : s;
    if (f.status && f.tab !== 'all' && !['resolved'].includes(f.tab)) f.tab = 'all';
};
</script>

<template>
    <AppLayout title="Demandes">
        <div class="page-head">
            <div>
                <h1 class="h1">Demandes</h1>
                <p class="subtitle">Signalements et questions des utilisateurs, triés par priorité</p>
            </div>
            <div class="page-actions">
                <a :href="exportUrl" class="btn btn-secondary"><Icon name="sheet" />Exporter (Excel)</a>
                <Link v-if="can['requests.create']" href="/signaler" class="btn btn-primary"><Icon name="plus" />Nouvelle demande</Link>
            </div>
        </div>

        <div class="stats">
            <button v-for="c in counts" :key="c.value" type="button" class="card card-sm stat" :class="{ 'is-active': f.status === c.value }" @click="pickStatus(c.value)">
                <span class="stat-label">{{ c.label }}</span>
                <span class="stat-value">{{ c.count }}</span>
            </button>
        </div>

        <div class="tabs" role="tablist" style="margin-bottom: 16px">
            <button v-for="tb in tabs" :key="tb.value" type="button" role="tab" class="tab" :class="{ 'is-active': f.tab === tb.value }" @click="f.tab = tb.value">
                {{ tb.label }}<span v-if="tb.count !== null" class="count-pill">{{ tb.count }}</span>
            </button>
        </div>

        <div class="filters">
            <div class="search-box" style="flex: 2 1 260px">
                <Icon name="search" />
                <input v-model="f.search" type="search" class="input input-search" placeholder="N° de demande, équipement, résumé…" aria-label="Rechercher">
            </div>
            <select v-model="f.status" class="select" aria-label="Statut">
                <option value="">Tous les statuts</option>
                <option v-for="s in statuses" :key="s.value" :value="s.value">{{ s.label }}</option>
            </select>
            <select v-if="organizations.length" v-model="f.organization" class="select" aria-label="Établissement">
                <option value="">Tous les établissements</option>
                <option v-for="o in organizations" :key="o.id" :value="o.id">{{ o.label }}</option>
            </select>
        </div>

        <div class="table-wrap">
            <table class="table" style="min-width: 960px">
                <thead><tr><th>Priorité</th><th>Demande</th><th>Équipement</th><th>Système expert</th><th>Statut</th><th>Technicien</th><th>Depuis</th></tr></thead>
                <tbody>
                    <tr v-for="r in requests.data" :key="r.id" class="is-link" @click="router.visit(`/demandes/${r.number}`)">
                        <td><PriorityTag :priority="r.priority" /></td>
                        <td>
                            <Link :href="`/demandes/${r.number}`" class="cell-title" @click.stop>{{ r.number }}</Link>
                            <div class="cell-sub">{{ r.type_label }} · {{ r.summary }}</div>
                        </td>
                        <td>
                            <div class="strong">{{ r.equipment?.name ?? '—' }}</div>
                            <div class="cell-sub">{{ r.organization.label }}</div>
                        </td>
                        <td><Badge v-if="r.expert" :tone="r.expert.tone">{{ r.expert.label }}</Badge><span v-else class="muted">—</span></td>
                        <td><Badge :tone="r.status.tone">{{ r.status.label }}</Badge></td>
                        <td>{{ r.assignee?.name ?? '—' }}</td>
                        <td class="muted">{{ r.since }}</td>
                    </tr>
                    <tr v-if="!requests.data.length">
                        <td colspan="7"><div class="empty"><p class="h3">Aucune demande</p><p class="small">Aucune demande ne correspond à ces filtres.</p></div></td>
                    </tr>
                </tbody>
            </table>
            <Pagination :paginator="requests" noun="demandes" />
        </div>
    </AppLayout>
</template>

<style scoped>
.stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 12px; margin-bottom: 20px; }
.stats .stat { text-align: left; font: inherit; cursor: pointer; display: flex; flex-direction: column; gap: 4px; }
.table :deep(.cell-sub) { max-width: 320px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.filters { display: flex; gap: 12px; flex-wrap: wrap; margin-bottom: 16px; }
.filters .select { flex: 1 1 180px; width: auto; }
</style>
