<script setup>
import { computed, ref } from 'vue';
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import Icon from '@/Components/Icon.vue';
import Badge from '@/Components/Badge.vue';
import Modal from '@/Components/Modal.vue';
import Field from '@/Components/Field.vue';

const props = defineProps({
    equipment: Object, documents: Array, history: Array, interactions: Array,
    rules: Array, plans: Array, documentTypes: Array, openRequest: String, deletable: Boolean,
});
const can = usePage().props.auth.can;
const tab = ref(window.location.hash.replace('#', '') || 'overview');
const setTab = (t) => {
    tab.value = t;
    window.history.replaceState(window.history.state, '', `#${t}`);
};
const tabs = computed(() => [
    { value: 'overview', label: 'Vue d’ensemble' },
    { value: 'documents', label: 'Documentation', count: props.documents.length },
    { value: 'history', label: 'Historique', count: props.history.length },
    { value: 'interactions', label: 'Interactions', count: props.interactions.length },
    { value: 'knowledge', label: 'Connaissances', count: props.rules.length },
    { value: 'preventive', label: 'Maintenance préventive' },
]);
const e = props.equipment;
const nextPlan = computed(() => props.plans[0] ?? null);
const kindIcon = { request: 'alert', analysis: 'cpu', corrective: 'wrench', preventive: 'calendar' };
const kindTone = { request: 'warning', analysis: 'info', corrective: 'purple', preventive: 'success' };

const upload = ref(false);
const doc = useForm({ equipment_id: e.id, type: 'service_manual', title: '', version: '', note: '', file: null });
const submitDoc = () => doc.post('/documents', { forceFormData: true, preserveScroll: true, onSuccess: () => { upload.value = false; doc.reset(); } });

const regenerate = () => {
    if (confirm('Générer un nouveau QR code ? L’étiquette actuellement collée sur l’appareil ne fonctionnera plus.')) {
        router.post(`/equipements/${e.code}/qr/regenerer`, {}, { preserveScroll: true });
    }
};
const placeholder = (v) => v || null;
const destroy = () => {
    if (!props.deletable) {
        alert(`${e.code} a déjà des demandes ou des interventions : sa fiche ne peut pas être supprimée, pour conserver l’historique de maintenance.

Pour le retirer du parc actif, cliquez sur « Modifier » et passez son état à « Hors service ».`);
        return;
    }
    if (confirm(`Supprimer définitivement ${e.code} · ${e.name} ? Ses documents, plans préventifs et son QR code seront supprimés. Cette action est irréversible.`)) {
        router.delete(`/equipements/${e.code}`);
    }
};
</script>

<template>
    <AppLayout :title="`${e.name} · ${e.code}`">
        <nav class="crumbs" aria-label="Fil d’Ariane">
            <Link href="/equipements">Parc des équipements</Link><Icon name="chevronRight" :size="14" /><span>{{ e.code }}</span>
        </nav>

        <div class="page-head" style="margin-bottom: 0">
            <div>
                <div class="row" style="gap: 8px; margin-bottom: 8px">
                    <Badge :tone="e.status.tone" dot>{{ e.status.label }}</Badge>
                    <Badge :tone="e.criticality.tone">Criticité {{ e.criticality.label.toLowerCase() }}</Badge>
                    <Link v-if="openRequest" :href="`/demandes/${openRequest}`" class="badge tone-info" style="text-decoration: none">Demande en cours · {{ openRequest }}</Link>
                </div>
                <h1 class="h1">{{ e.name }}</h1>
                <p class="subtitle">
                    {{ e.code }} · {{ e.manufacturer || '[Fabricant]' }} {{ e.model || '[Modèle]' }} · N° de série {{ e.serial_number || '[à compléter]' }} · {{ e.service || '—' }}, {{ e.organization.label }}
                </p>
            </div>
            <div class="page-actions">
                <Link :href="`/equipements/${e.code}/etiquette`" class="btn btn-secondary"><Icon name="qr" />Étiquette QR</Link>
                <Link v-if="can['equipment.manage']" :href="`/equipements/${e.code}/modifier`" class="btn btn-secondary"><Icon name="edit" />Modifier</Link>
                <button v-if="can['equipment.manage']" type="button" class="btn btn-secondary btn-icon danger-ghost" aria-label="Supprimer l’équipement" title="Supprimer l’équipement" @click="destroy"><Icon name="trash" /></button>
                <Link v-if="can['diagnosis.validate']" :href="`/interventions/nouvelle?equipement=${e.code}${openRequest ? '&demande=' + openRequest : ''}`" class="btn btn-secondary"><Icon name="wrench" />Enregistrer une intervention</Link>
                <Link v-if="can['requests.create']" :href="`/signaler?equipement=${e.code}`" class="btn btn-primary"><Icon name="alert" />Signaler une anomalie</Link>
            </div>
        </div>

        <div class="tabs" role="tablist" style="margin: 20px 0 24px">
            <button v-for="t in tabs" :key="t.value" type="button" role="tab" class="tab" :class="{ 'is-active': tab === t.value }" :aria-selected="tab === t.value" @click="setTab(t.value)">
                {{ t.label }}<span v-if="t.count !== undefined" class="count-pill">{{ t.count }}</span>
            </button>
        </div>

        <!-- Vue d'ensemble -->
        <div v-if="tab === 'overview'" class="grid-main">
            <div class="stack">
                <section class="card">
                    <div class="card-head">
                        <h2 class="h2">Identification</h2>
                        <Link v-if="can['equipment.manage']" :href="`/equipements/${e.code}/modifier`" class="btn btn-ghost"><Icon name="edit" :size="16" />Modifier</Link>
                    </div>
                    <dl class="dl">
                        <dt>Catégorie</dt><dd>{{ e.category }}</dd>
                        <dt>Fabricant</dt><dd :class="{ placeholder: !e.manufacturer }">{{ placeholder(e.manufacturer) ?? 'À compléter' }}</dd>
                        <dt>Modèle</dt><dd :class="{ placeholder: !e.model }">{{ placeholder(e.model) ?? 'À compléter' }}</dd>
                        <dt>N° de série</dt><dd :class="{ placeholder: !e.serial_number }">{{ placeholder(e.serial_number) ?? 'À compléter' }}</dd>
                        <dt>Établissement</dt><dd>{{ e.organization.name }} · {{ e.organization.city }}</dd>
                        <dt>Service utilisateur</dt><dd :class="{ placeholder: !e.service }">{{ e.service ?? 'À compléter' }}</dd>
                        <dt v-if="e.location">Emplacement</dt><dd v-if="e.location">{{ e.location }}</dd>
                        <dt>Date d’acquisition</dt><dd :class="{ placeholder: !e.acquired_at }">{{ e.acquired_at ?? 'À compléter' }}</dd>
                        <dt>Date d’installation</dt><dd :class="{ placeholder: !e.installed_at }">{{ e.installed_at ?? 'À compléter' }}</dd>
                        <dt>Fournisseur</dt><dd>{{ e.supplier }}</dd>
                        <dt>Garantie</dt>
                        <dd :class="{ placeholder: !e.warranty_ends_at }">
                            <template v-if="e.warranty_ends_at">Jusqu’au {{ e.warranty_ends_at }} <Badge :tone="e.warranty_active ? 'success' : 'neutral'">{{ e.warranty_active ? 'Active' : 'Expirée' }}</Badge></template>
                            <template v-else>À compléter</template>
                        </dd>
                        <dt>Contrat de maintenance</dt><dd>{{ e.maintenance_contract ?? 'Aucun' }}</dd>
                        <dt>Criticité</dt><dd>{{ e.criticality.label }}{{ e.criticality_note ? ' — ' + e.criticality_note.replace(/^Élevée — /, '') : '' }}</dd>
                    </dl>
                </section>

                <section class="card">
                    <div class="card-head">
                        <h2 class="h2">Historique de l’équipement</h2>
                        <button type="button" class="btn btn-ghost" @click="setTab('history')">Tout l’historique</button>
                    </div>
                    <ul v-if="history.length" class="timeline">
                        <li v-for="(h, i) in history.slice(0, 4)" :key="i">
                            <span class="tl-dot" :class="`tone-${kindTone[h.kind]}`" style="background: currentColor" />
                            <component :is="h.url ? Link : 'div'" :href="h.url" class="tl-link">
                                <p class="h3">{{ h.title }}</p>
                                <p class="xs muted" style="margin: 2px 0 4px">{{ h.meta }}</p>
                                <p class="small" style="margin: 0; color: var(--ink-2)">{{ h.body }}</p>
                            </component>
                        </li>
                    </ul>
                    <p v-else class="muted">Aucun événement enregistré pour cet équipement.</p>
                </section>
            </div>

            <div class="stack">
                <section class="card">
                    <div class="card-head"><h2 class="h2">Maintenance préventive</h2></div>
                    <template v-if="nextPlan">
                        <dl class="dl dl-tight">
                            <dt>Prochaine échéance</dt>
                            <dd>{{ nextPlan.next_due_at }} <Badge :tone="nextPlan.state === 'planned' ? 'info' : nextPlan.tone">{{ nextPlan.state === 'planned' ? `Dans ${nextPlan.days} j` : nextPlan.state_label }}</Badge></dd>
                            <dt>Périodicité</dt><dd>{{ nextPlan.periodicity }}</dd>
                            <dt>Dernière réalisation</dt><dd>{{ nextPlan.last_done_at ?? '—' }}</dd>
                            <dt>Opération</dt><dd>{{ nextPlan.operation }}</dd>
                            <dt>Référence</dt><dd>{{ nextPlan.reference ?? '—' }}</dd>
                        </dl>
                    </template>
                    <p v-else class="muted small">Aucun plan préventif. <Link href="/preventif">Ajouter un plan</Link></p>
                </section>

                <section class="card">
                    <div class="card-head">
                        <h2 class="h2">Documents</h2>
                        <button v-if="can['equipment.manage']" type="button" class="btn btn-ghost" @click="upload = true"><Icon name="plus" :size="16" />Ajouter</button>
                    </div>
                    <ul v-if="documents.length" class="docs">
                        <li v-for="d in documents" :key="d.id">
                            <Link :href="`/documents/${d.id}`" class="doc-row">
                                <span class="doc-icon"><Icon name="file" :size="18" /></span>
                                <span style="min-width: 0">
                                    <span class="strong" style="display: block">{{ d.title }}</span>
                                    <span class="xs muted">{{ d.format }}<template v-if="d.version"> · version {{ d.version }}</template><template v-if="d.pages"> · {{ d.pages }} p.</template><template v-if="d.note"> · {{ d.note }}</template></span>
                                </span>
                            </Link>
                        </li>
                    </ul>
                    <p v-else class="muted small">Aucun document rattaché.</p>
                </section>

                <section class="card">
                    <div class="card-head"><h2 class="h2">QR code de l’appareil</h2></div>
                    <div class="qr-box">
                        <img :src="`/equipements/${e.code}/qr.svg?size=140`" alt="QR code de signalement" width="120" height="120">
                        <p class="xs muted" style="margin: 0">Collé sur l’appareil, il permet de signaler une panne sans compte : l’équipement, l’établissement et la ville sont reconnus automatiquement.</p>
                    </div>
                    <div class="row" style="margin-top: 12px; gap: 8px">
                        <Link :href="`/equipements/${e.code}/etiquette`" class="btn btn-secondary btn-sm"><Icon name="printer" :size="16" />Imprimer l’étiquette</Link>
                        <a :href="e.qr_url" target="_blank" rel="noopener" class="btn btn-ghost btn-sm"><Icon name="external" :size="16" />Tester</a>
                        <button v-if="can['equipment.manage']" type="button" class="btn btn-ghost btn-sm" @click="regenerate"><Icon name="refresh" :size="16" />Régénérer</button>
                    </div>
                </section>
            </div>
        </div>

        <!-- Documentation -->
        <section v-else-if="tab === 'documents'" class="card">
            <div class="card-head">
                <h2 class="h2">Documentation</h2>
                <div class="row" style="gap: 8px">
                    <Link :href="`/documents?equipement=${e.code}`" class="btn btn-secondary btn-sm"><Icon name="search" :size="16" />Rechercher dans les documents</Link>
                    <button v-if="can['equipment.manage']" type="button" class="btn btn-primary btn-sm" @click="upload = true"><Icon name="upload" :size="16" />Ajouter un document</button>
                </div>
            </div>
            <div v-if="documents.length" class="table-wrap">
                <table class="table">
                    <thead><tr><th>Document</th><th>Type</th><th>Version</th><th>Pages</th><th>Fichier</th></tr></thead>
                    <tbody>
                        <tr v-for="d in documents" :key="d.id" class="is-link" @click="router.visit(`/documents/${d.id}`)">
                            <td class="strong">{{ d.title }}<span v-if="d.note" class="cell-sub"> · {{ d.note }}</span></td>
                            <td><Badge :tone="d.type.tone">{{ d.type.label }}</Badge></td>
                            <td>{{ d.version ?? '—' }}</td>
                            <td>{{ d.pages ?? '—' }}</td>
                            <td><span :class="d.has_file ? '' : 'muted'">{{ d.has_file ? d.format : 'Contenu indexé (fichier à déposer)' }}</span></td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p v-else class="muted">Aucun document.</p>
        </section>

        <!-- Historique -->
        <section v-else-if="tab === 'history'" class="card">
            <div class="card-head"><h2 class="h2">Historique complet</h2><span class="muted small">{{ history.length }} événement(s)</span></div>
            <ul v-if="history.length" class="timeline">
                <li v-for="(h, i) in history" :key="i">
                    <span class="tl-dot" :class="`tone-${kindTone[h.kind]}`" style="background: currentColor" />
                    <component :is="h.url ? Link : 'div'" :href="h.url" class="tl-link">
                        <p class="h3">{{ h.title }}</p>
                        <p class="xs muted" style="margin: 2px 0 4px">{{ h.meta }}</p>
                        <p class="small" style="margin: 0; color: var(--ink-2)">{{ h.body }}</p>
                    </component>
                </li>
            </ul>
            <p v-else class="muted">Aucun événement.</p>
        </section>

        <!-- Interactions -->
        <section v-else-if="tab === 'interactions'" class="card">
            <div class="card-head"><h2 class="h2">Questions et échanges</h2></div>
            <div v-if="interactions.length" class="stack" style="gap: 16px">
                <div v-for="it in interactions" :key="it.number" class="inter">
                    <div class="row" style="justify-content: space-between">
                        <Link :href="`/demandes/${it.number}`" class="strong">{{ it.number }} · {{ it.summary }}</Link>
                        <Badge :tone="it.status.tone">{{ it.status.label }}</Badge>
                    </div>
                    <p class="xs muted" style="margin: 4px 0 8px">{{ it.type === 'question' ? 'Question' : 'Signalement' }} · {{ it.created_at }}</p>
                    <div v-for="(m, i) in it.messages" :key="i" class="msg"><strong>{{ m.author }}</strong> · <span class="muted xs">{{ m.when }}</span><p style="margin: 4px 0 0">{{ m.body }}</p></div>
                </div>
            </div>
            <p v-else class="muted">Aucune question ni échange pour cet équipement.</p>
        </section>

        <!-- Connaissances -->
        <section v-else-if="tab === 'knowledge'" class="card">
            <div class="card-head">
                <h2 class="h2">Règles applicables à cette famille d’équipement</h2>
                <Link href="/connaissances" class="btn btn-ghost">Base de connaissances</Link>
            </div>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Règle</th><th>Hypothèse</th><th>Conditions</th><th>Statut</th><th>Utilisations</th></tr></thead>
                    <tbody>
                        <tr v-for="r in rules" :key="r.id" class="is-link" @click="router.visit(`/connaissances?rule=${r.id}`)">
                            <td class="mono strong">{{ r.code }}<div class="cell-sub">{{ r.version }}</div></td>
                            <td>{{ r.title }}</td>
                            <td class="small muted">{{ r.summary }}</td>
                            <td><Badge :tone="r.status.tone">{{ r.status.label }}</Badge></td>
                            <td>{{ r.uses }}</td>
                        </tr>
                        <tr v-if="!rules.length"><td colspan="5" class="muted">Aucune règle pour cette famille : les signalements seront analysés par le technicien.</td></tr>
                    </tbody>
                </table>
            </div>
        </section>

        <!-- Préventif -->
        <section v-else class="card">
            <div class="card-head">
                <h2 class="h2">Plans de maintenance préventive</h2>
                <Link href="/preventif" class="btn btn-ghost">Planning général</Link>
            </div>
            <div v-if="plans.length" class="table-wrap">
                <table class="table">
                    <thead><tr><th>Opération</th><th>Périodicité</th><th>Dernière réalisation</th><th>Prochaine échéance</th><th>État</th><th /></tr></thead>
                    <tbody>
                        <tr v-for="p in plans" :key="p.id">
                            <td class="strong">{{ p.operation }}<div v-if="p.reference" class="cell-sub">{{ p.reference }}</div></td>
                            <td>{{ p.periodicity }}</td>
                            <td>{{ p.last_done_at ?? '—' }}</td>
                            <td>{{ p.next_due_at }}</td>
                            <td><Badge :tone="p.tone">{{ p.state_label }}</Badge></td>
                            <td><Link v-if="can['diagnosis.validate']" :href="`/interventions/nouvelle?plan=${p.id}`" class="btn btn-secondary btn-sm">Enregistrer</Link></td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p v-else class="muted">Aucun plan préventif.</p>
        </section>

        <Modal :show="upload" title="Ajouter un document" @close="upload = false">
            <form id="docform" class="stack" style="gap: 14px" @submit.prevent="submitDoc">
                <Field label="Type de document" for="dtype" :error="doc.errors.type">
                    <select id="dtype" v-model="doc.type" class="select"><option v-for="t in documentTypes" :key="t.value" :value="t.value">{{ t.label }}</option></select>
                </Field>
                <Field label="Titre" for="dtitle" :error="doc.errors.title"><input id="dtitle" v-model="doc.title" class="input" required></Field>
                <div class="grid-2">
                    <Field label="Version" for="dversion" optional :error="doc.errors.version"><input id="dversion" v-model="doc.version" class="input"></Field>
                    <Field label="Remarque" for="dnote" optional :error="doc.errors.note"><input id="dnote" v-model="doc.note" class="input" placeholder="ex. signé"></Field>
                </div>
                <Field label="Fichier" for="dfile" help="PDF de préférence : son texte sera indexé pour la recherche (50 Mo max.)." :error="doc.errors.file">
                    <input id="dfile" type="file" class="input" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx" required @change="doc.file = $event.target.files[0]">
                </Field>
            </form>
            <template #footer>
                <button type="button" class="btn btn-secondary" @click="upload = false">Annuler</button>
                <button type="submit" form="docform" class="btn btn-primary" :disabled="doc.processing">{{ doc.processing ? 'Envoi…' : 'Ajouter' }}</button>
            </template>
        </Modal>
    </AppLayout>
</template>

<style scoped>
.crumbs { display: flex; align-items: center; gap: 6px; font-size: 13px; color: var(--muted-2); margin-bottom: 14px; }
.crumbs a { color: var(--muted); text-decoration: none; }
.crumbs a:hover { color: var(--ink); }
.tl-link { display: block; text-decoration: none; color: inherit; }
a.tl-link:hover .h3 { color: var(--primary-ink); }
.dl-tight { grid-template-columns: 140px minmax(0, 1fr); }
.docs { list-style: none; margin: 0; padding: 0; }
.doc-row { display: flex; gap: 12px; align-items: center; padding: 10px 0; border-bottom: 1px solid var(--line-2); text-decoration: none; color: var(--ink); }
.docs li:last-child .doc-row { border-bottom: 0; }
.doc-icon { width: 36px; height: 36px; border-radius: 8px; background: var(--primary-soft); color: var(--primary-ink); display: flex; align-items: center; justify-content: center; flex-shrink: 0; }
.qr-box { display: flex; gap: 14px; align-items: center; }
.qr-box img { border: 1px solid var(--line); border-radius: 8px; padding: 6px; background: #fff; }
.inter { padding: 16px; border: 1px solid var(--line); border-radius: 10px; }
.msg { padding: 10px 12px; background: var(--bg-soft); border-radius: 8px; margin-top: 8px; font-size: 14px; }
</style>
