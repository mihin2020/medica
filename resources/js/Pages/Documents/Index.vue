<script setup>
import { ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import Icon from '@/Components/Icon.vue';
import Badge from '@/Components/Badge.vue';
import Pagination from '@/Components/Pagination.vue';
import DocumentFormModal from '@/Components/DocumentFormModal.vue';
import { highlight } from '@/utils';

const props = defineProps({
    filters: Object, results: Array, terms: Array, typeCounts: Array, equipmentOptions: Array,
    library: Object, documentTypes: Array, uploadEquipment: Array, canManage: Boolean,
});
const q = ref(props.filters.q ?? '');
const equipement = ref(props.filters.equipement ?? '');

const search = (extra = {}) => router.get('/documents', Object.fromEntries(Object.entries({
    q: q.value, equipement: equipement.value, type: props.filters.type, ...extra,
}).filter(([, v]) => v)), { preserveState: true });
const filterType = (type) => router.get('/documents', Object.fromEntries(Object.entries({ equipement: equipement.value, type }).filter(([, v]) => v)), { preserveState: true, preserveScroll: true });
const onEquipment = () => (q.value ? search() : filterType(props.filters.type));
const typeTone = Object.fromEntries(props.documentTypes.map((t) => [t.value, t.tone]));

const modal = ref(false);
const editing = ref(null);
const openForm = (d = null) => { editing.value = d; modal.value = true; };
const destroy = (d) => {
    if (confirm(`Supprimer définitivement « ${d.title} » ? Le fichier et son index de recherche seront effacés. Cette action est irréversible.`)) {
        router.delete(`/documents/${d.id}`, { preserveScroll: true });
    }
};
</script>

<template>
    <AppLayout title="Documentation">
        <div class="page-head">
            <div>
                <h1 class="h1">Documentation</h1>
                <p class="subtitle">Manuels, procédures et fiches techniques indexés page par page</p>
            </div>
            <div class="page-actions">
                <Link href="/assistant" class="btn btn-secondary"><Icon name="sparkles" />Demander à l’assistant</Link>
                <button v-if="canManage" type="button" class="btn btn-primary" @click="openForm()"><Icon name="upload" />Ajouter un document</button>
            </div>
        </div>

        <form class="card card-sm searchbar" role="search" @submit.prevent="search()">
            <div class="search-box" style="flex: 2 1 320px">
                <Icon name="search" />
                <label for="q" class="sr-only">Rechercher</label>
                <input id="q" v-model="q" type="search" class="input input-search" placeholder="ex. code erreur E-14, nettoyage aiguille, joint de porte…">
            </div>
            <select v-model="equipement" class="select" aria-label="Équipement" style="flex: 1 1 220px; width: auto" @change="onEquipment">
                <option value="">Tous les équipements</option>
                <option v-for="o in equipmentOptions" :key="o.code" :value="o.code">{{ o.label }}</option>
            </select>
            <button type="submit" class="btn btn-primary">Rechercher</button>
        </form>

        <!-- Résultats de recherche -->
        <template v-if="filters.q">
            <div class="row chips">
                <button type="button" class="chip" :class="{ 'is-selected': !filters.type }" @click="search({ type: undefined })">Tous</button>
                <button v-for="t in typeCounts" :key="t.value" type="button" class="chip" :class="{ 'is-selected': filters.type === t.value }" :disabled="!t.count && filters.type !== t.value" @click="search({ type: t.value })">
                    {{ t.label }} <span class="muted">{{ t.count }}</span>
                </button>
            </div>
            <div class="row" style="justify-content: space-between; gap: 12px; margin: 0 0 12px; flex-wrap: wrap">
                <p class="small muted" style="margin: 0">{{ results.length }} passage{{ results.length > 1 ? 's' : '' }} trouvé{{ results.length > 1 ? 's' : '' }} pour « {{ filters.q }} »</p>
                <Link :href="`/assistant?q=${encodeURIComponent(filters.q)}${filters.equipement ? '&equipement=' + filters.equipement : ''}`" class="btn btn-ghost btn-sm"><Icon name="sparkles" :size="16" />Poser la question à l’assistant</Link>
            </div>

            <div v-if="results.length" class="stack" style="gap: 12px">
                <Link v-for="r in results" :key="`${r.document_id}-${r.page}`" :href="`/documents/${r.document_id}?page=${r.page}&q=${encodeURIComponent(filters.q)}`" class="card card-sm result">
                    <div class="row" style="justify-content: space-between; gap: 12px">
                        <div class="row" style="gap: 8px; min-width: 0">
                            <Icon name="file" :size="18" style="color: var(--primary); flex-shrink: 0" />
                            <span class="strong">{{ r.title }}</span>
                            <Badge :tone="typeTone[r.type]">{{ r.type_label }}</Badge>
                        </div>
                        <span class="xs muted" style="white-space: nowrap">Page {{ r.page }}</span>
                    </div>
                    <p class="xs muted" style="margin: 6px 0 8px">{{ r.equipment ?? 'Document général' }}<template v-if="r.version"> · version {{ r.version }}</template><template v-if="r.section"> · {{ r.section }}</template></p>
                    <p class="excerpt" v-html="highlight(r.excerpt, terms)" />
                </Link>
            </div>
            <div v-else class="card empty">
                <p class="h3">Aucun passage trouvé</p>
                <p class="small">Essayez un autre mot (ex. le code erreur seul) ou retirez le filtre d’équipement.</p>
            </div>
        </template>

        <!-- Bibliothèque -->
        <template v-else>
            <div class="row chips">
                <button type="button" class="chip" :class="{ 'is-selected': !filters.type }" @click="filterType(undefined)">Tous les types</button>
                <button v-for="t in documentTypes" :key="t.value" type="button" class="chip" :class="{ 'is-selected': filters.type === t.value }" @click="filterType(t.value)">{{ t.label }}</button>
            </div>
            <section class="card card-flush">
                <div class="table-wrap" style="border: 0">
                    <table class="table" style="min-width: 820px">
                        <thead><tr><th>Document</th><th>Type</th><th>Équipement</th><th>Pages</th><th>Ajouté le</th><th><span class="sr-only">Actions</span></th></tr></thead>
                        <tbody>
                            <tr v-for="d in library.data" :key="d.id" class="is-link" @click="router.visit(`/documents/${d.id}`)">
                                <td>
                                    <div class="row" style="gap: 10px; flex-wrap: nowrap">
                                        <span class="doc-ico"><Icon name="file" :size="16" /></span>
                                        <div style="min-width: 0">
                                            <Link :href="`/documents/${d.id}`" class="cell-title" @click.stop>{{ d.title }}</Link>
                                            <div class="cell-sub"><template v-if="d.version">Version {{ d.version }} · </template>{{ d.has_file ? 'Fichier déposé' : 'Texte indexé seulement' }}<template v-if="d.note"> · {{ d.note }}</template></div>
                                        </div>
                                    </div>
                                </td>
                                <td><Badge :tone="d.type.tone">{{ d.type.label }}</Badge></td>
                                <td><template v-if="d.equipment"><span class="mono xs">{{ d.equipment.code }}</span> {{ d.equipment.name }}<div class="cell-sub">{{ d.equipment.organization }}</div></template><span v-else class="muted">Document général</span></td>
                                <td>{{ d.pages ?? '—' }}<div class="cell-sub">{{ d.indexed }} indexée{{ d.indexed > 1 ? 's' : '' }}</div></td>
                                <td class="muted">{{ d.added }}</td>
                                <td class="actions" @click.stop>
                                    <template v-if="canManage">
                                        <button type="button" class="btn btn-ghost btn-sm btn-icon" title="Modifier" :aria-label="`Modifier ${d.title}`" @click="openForm(d)"><Icon name="edit" :size="16" /></button>
                                        <button type="button" class="btn btn-ghost btn-sm btn-icon danger-ghost" title="Supprimer" :aria-label="`Supprimer ${d.title}`" @click="destroy(d)"><Icon name="trash" :size="16" /></button>
                                    </template>
                                    <Link v-else :href="`/documents/${d.id}`" class="btn btn-ghost btn-sm">Ouvrir</Link>
                                </td>
                            </tr>
                            <tr v-if="!library.data.length"><td colspan="6"><div class="empty"><p class="h3">Aucun document</p><p class="small">Modifiez les filtres ou ajoutez un document.</p></div></td></tr>
                        </tbody>
                    </table>
                    <Pagination :paginator="library" noun="documents" />
                </div>
            </section>
        </template>

        <DocumentFormModal :show="modal" :document="editing" :equipment="uploadEquipment" :types="documentTypes" @close="modal = false" />
    </AppLayout>
</template>

<style scoped>
.searchbar { display: flex; gap: 12px; flex-wrap: wrap; margin-bottom: 16px; }
.chips { gap: 8px; flex-wrap: wrap; margin-bottom: 12px; }
.result { display: block; text-decoration: none; color: inherit; }
.result:hover { border-color: var(--field); }
.excerpt { margin: 0; font-size: 14px; color: var(--ink-2); line-height: 1.55; }
.excerpt :deep(mark) { background: #FEF0C7; color: inherit; padding: 0 2px; border-radius: 3px; }
.doc-ico { width: 32px; height: 32px; border-radius: 8px; background: var(--primary-soft); color: var(--primary); display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0; }
.actions { white-space: nowrap; text-align: right; width: 1%; }
</style>
