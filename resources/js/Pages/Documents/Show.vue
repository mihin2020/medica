<script setup>
import { computed, nextTick, onMounted, ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import Icon from '@/Components/Icon.vue';
import Badge from '@/Components/Badge.vue';
import { highlight } from '@/utils';
import DocumentFormModal from '@/Components/DocumentFormModal.vue';

const props = defineProps({ document: Object, page: Number, contents: Array, canDelete: Boolean, edit: Object, documentTypes: Array, uploadEquipment: Array });
const d = computed(() => props.document);
const q = new URLSearchParams(window.location.search).get('q') ?? '';
const terms = q.split(/\s+/).filter((t) => t.length >= 2);
const current = ref(props.page ?? props.contents[0]?.page ?? 1);
const view = ref(d.value.file_url && d.value.is_pdf ? 'pdf' : 'text');
const pdfSrc = computed(() => `${d.value.file_url}#page=${current.value}`);

const go = async (p) => {
    current.value = p;
    if (view.value === 'text') {
        await nextTick();
        document.getElementById(`page-${p}`)?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
};
onMounted(() => props.page && go(props.page));
const editOpen = ref(false);
const editable = computed(() => (props.edit ? { id: props.document.id, has_file: !!props.document.file_url, ...props.edit } : null));
const destroy = () => {
    if (confirm(`Supprimer définitivement « ${d.value.title} » ? Le fichier et son index de recherche seront effacés.`)) {
        router.delete(`/documents/${d.value.id}`);
    }
};
</script>

<template>
    <AppLayout :title="d.title">
        <nav class="crumbs" aria-label="Fil d’Ariane">
            <Link href="/documents">Documentation</Link><Icon name="chevronRight" :size="14" />
            <template v-if="d.equipment"><Link :href="`/equipements/${d.equipment.code}`">{{ d.equipment.code }}</Link><Icon name="chevronRight" :size="14" /></template>
            <span>{{ d.title }}</span>
        </nav>
        <div class="page-head">
            <div>
                <div class="row" style="gap: 8px; margin-bottom: 8px"><Badge :tone="d.type.tone">{{ d.type.label }}</Badge><span v-if="d.note" class="badge tone-neutral">{{ d.note }}</span></div>
                <h1 class="h1">{{ d.title }}</h1>
                <p class="subtitle">{{ d.equipment?.name ?? 'Document général' }}<template v-if="d.version"> · version {{ d.version }}</template><template v-if="d.pages"> · {{ d.pages }} pages</template></p>
            </div>
            <div class="page-actions">
                <a v-if="d.file_url" :href="d.file_url" target="_blank" rel="noopener" class="btn btn-secondary"><Icon name="external" />Ouvrir le fichier</a>
                <Link :href="`/assistant${d.equipment ? '?equipement=' + d.equipment.code : ''}`" class="btn btn-secondary"><Icon name="sparkles" />Demander à l’assistant</Link>
                <button v-if="edit" type="button" class="btn btn-secondary" @click="editOpen = true"><Icon name="edit" />Modifier</button>
                <button v-if="canDelete" type="button" class="btn btn-danger" @click="destroy"><Icon name="trash" />Supprimer</button>
            </div>
        </div>

        <div v-if="!d.file_url" class="notice notice-info" style="margin-bottom: 16px">
            <Icon name="info" :size="18" /><span>Seul le texte indexé de ce document est disponible : le fichier d’origine n’a pas encore été déposé.</span>
        </div>

        <div class="viewer">
            <aside class="card card-sm pages">
                <p class="xs muted strong" style="margin: 0 0 8px">PAGES</p>
                <button v-for="c in contents" :key="c.page" type="button" class="page-btn" :class="{ 'is-active': current === c.page }" @click="go(c.page)">
                    <span>Page {{ c.page }}</span><span v-if="c.section" class="xs muted">{{ c.section }}</span>
                </button>
                <p v-if="!contents.length" class="xs muted">Aucune page indexée.</p>
            </aside>
            <div class="stack" style="min-width: 0">
                <div v-if="d.file_url && d.is_pdf" class="seg" role="tablist" style="align-self: flex-start">
                    <button type="button" class="seg-item" :class="{ 'is-active': view === 'pdf' }" @click="view = 'pdf'">Document</button>
                    <button type="button" class="seg-item" :class="{ 'is-active': view === 'text' }" @click="view = 'text'; go(current)">Texte indexé</button>
                </div>
                <iframe v-if="view === 'pdf'" :key="pdfSrc" :src="pdfSrc" class="pdf" :title="d.title" />
                <template v-else>
                    <article v-for="c in contents" :id="`page-${c.page}`" :key="c.page" class="card page-text" :class="{ 'is-current': current === c.page }">
                        <p class="xs muted strong" style="margin: 0 0 8px">Page {{ c.page }}<template v-if="c.section"> · {{ c.section }}</template></p>
                        <p class="content" v-html="highlight(c.content, terms)" />
                    </article>
                </template>
            </div>
        </div>
        <DocumentFormModal v-if="edit" :show="editOpen" :document="editable" :equipment="uploadEquipment" :types="documentTypes" @close="editOpen = false" />
    </AppLayout>
</template>

<style scoped>
.crumbs { display: flex; align-items: center; gap: 6px; font-size: 13px; color: var(--muted-2); margin-bottom: 14px; flex-wrap: wrap; }
.crumbs a { color: var(--muted); text-decoration: none; }
.viewer { display: grid; grid-template-columns: 220px minmax(0, 1fr); gap: 20px; align-items: start; }
.pages { position: sticky; top: 80px; max-height: calc(100vh - 120px); overflow-y: auto; }
.page-btn { display: flex; flex-direction: column; align-items: flex-start; width: 100%; padding: 8px 10px; border: 0; border-radius: 8px; background: none; text-align: left; font: inherit; font-size: 14px; color: var(--ink-2); cursor: pointer; }
.page-btn:hover { background: var(--bg-soft); }
.page-btn.is-active { background: var(--primary-soft); color: var(--primary-ink); font-weight: 600; }
.pdf { width: 100%; height: 78vh; border: 1px solid var(--line); border-radius: 12px; background: #fff; }
.page-text.is-current { border-color: var(--primary); }
.content { margin: 0; white-space: pre-line; line-height: 1.65; color: var(--ink-2); }
.content :deep(mark) { background: #FEF0C7; color: inherit; padding: 0 2px; border-radius: 3px; }
@media (max-width: 860px) { .viewer { grid-template-columns: 1fr; } .pages { position: static; max-height: none; display: flex; flex-wrap: wrap; gap: 4px; } .page-btn { width: auto; } }
</style>
