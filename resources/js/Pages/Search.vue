<script setup>
import { ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import Icon from '@/Components/Icon.vue';
import Badge from '@/Components/Badge.vue';

const props = defineProps({ q: String, equipment: Array, requests: Array, documents: Array });
const term = ref(props.q);
const search = () => router.get('/recherche', { q: term.value });
const total = () => props.equipment.length + props.requests.length + props.documents.length;
</script>

<template>
    <AppLayout title="Recherche">
        <div class="page-head"><div><h1 class="h1">Recherche</h1><p v-if="q" class="subtitle">{{ total() }} résultat(s) pour « {{ q }} »</p></div></div>
        <form class="card card-sm" style="display: flex; gap: 12px; margin-bottom: 20px" role="search" @submit.prevent="search">
            <div class="search-box" style="flex: 1"><Icon name="search" /><input v-model="term" type="search" class="input input-search" placeholder="Équipement, n° de série, demande, document…" aria-label="Rechercher" autofocus></div>
            <button type="submit" class="btn btn-primary">Rechercher</button>
        </form>

        <p v-if="q && q.length < 2" class="muted">Saisissez au moins 2 caractères.</p>
        <div v-else-if="q" class="stack">
            <section class="card">
                <div class="card-head"><h2 class="h2">Équipements</h2><span class="count-pill">{{ equipment.length }}</span></div>
                <div v-for="e in equipment" :key="e.id" class="res">
                    <Link :href="`/equipements/${e.code}`" class="strong">{{ e.name }}</Link>
                    <span class="xs muted">{{ e.code }} · {{ e.category }} · {{ e.organization.label }}</span>
                    <Badge :tone="e.status.tone" dot>{{ e.status.label }}</Badge>
                </div>
                <p v-if="!equipment.length" class="small muted" style="margin: 0">Aucun équipement.</p>
            </section>
            <section class="card">
                <div class="card-head"><h2 class="h2">Demandes</h2><span class="count-pill">{{ requests.length }}</span></div>
                <div v-for="r in requests" :key="r.id" class="res">
                    <Link :href="`/demandes/${r.number}`" class="strong">{{ r.number }} · {{ r.summary }}</Link>
                    <span class="xs muted">{{ r.equipment?.name ?? 'Question' }} · {{ r.created_at }}</span>
                    <Badge :tone="r.status.tone">{{ r.status.label }}</Badge>
                </div>
                <p v-if="!requests.length" class="small muted" style="margin: 0">Aucune demande.</p>
            </section>
            <section class="card">
                <div class="card-head"><h2 class="h2">Documents</h2><span class="count-pill">{{ documents.length }}</span></div>
                <div v-for="d in documents" :key="d.id" class="res">
                    <Link :href="`/documents/${d.id}`" class="strong">{{ d.title }}</Link>
                    <span class="xs muted">{{ d.equipment ?? 'Document général' }}</span>
                    <Badge :tone="d.type.tone">{{ d.type.label }}</Badge>
                </div>
                <p v-if="!documents.length" class="small muted" style="margin: 0">Aucun titre de document. <Link :href="`/documents?q=${encodeURIComponent(q)}`">Chercher dans le contenu des documents</Link></p>
            </section>
        </div>
    </AppLayout>
</template>

<style scoped>
.res { display: flex; align-items: center; gap: 12px; padding: 10px 0; border-top: 1px solid var(--line-2); flex-wrap: wrap; }
.res .badge { margin-left: auto; }
</style>
