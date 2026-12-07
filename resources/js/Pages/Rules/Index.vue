<script setup>
import { computed, ref, watch } from 'vue';
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import Icon from '@/Components/Icon.vue';
import Badge from '@/Components/Badge.vue';
import Modal from '@/Components/Modal.vue';
import Field from '@/Components/Field.vue';

const props = defineProps({ tab: String, search: String, counts: Object, rules: Array, selected: Object, feedback: Array, options: Object, rulesetVersion: String });
const can = usePage().props.auth.can;
const s = computed(() => props.selected);
const tabs = [
    { value: 'diagnostic', label: 'Règles de diagnostic' },
    { value: 'alert', label: 'Règles d’alerte' },
    { value: 'priority', label: 'Règles de priorité' },
    { value: 'feedback', label: 'Retours des techniciens' },
];
const q = ref(props.search);
let t;
watch(q, () => { clearTimeout(t); t = setTimeout(() => router.get('/connaissances', { tab: props.tab, search: q.value || undefined }, { preserveState: true, replace: true }), 300); });
const goTab = (tab) => router.get('/connaissances', { tab });
const select = (id) => router.get('/connaissances', { tab: props.tab, search: q.value || undefined, rule: id }, { preserveState: true, preserveScroll: true, only: ['selected'] });
const fieldDef = (f) => props.options.fields.find((x) => x.value === f);
const statusActions = computed(() => {
    if (!s.value) return [];
    return { draft: ['testing', 'validated', 'archived'], testing: ['validated', 'draft', 'archived'], validated: ['testing', 'archived'], archived: ['draft'] }[s.value.status.value] ?? [];
});
const statusLabel = (v) => props.options.statuses.find((x) => x.value === v)?.label ?? v;
const setStatus = (status) => {
    const msg = status === 'validated' ? 'Valider cette règle ? Elle sera utilisée dans les prochaines analyses.' : `Passer la règle au statut « ${statusLabel(status)} » ?`;
    if (confirm(msg)) router.put(`/connaissances/${s.value.id}/statut`, { status }, { preserveScroll: true });
};

// Éditeur SI / ALORS
const editor = ref(false);
const isNew = ref(false);
const blank = () => ({
    code: '', type: props.tab === 'feedback' ? 'diagnostic' : props.tab, category_id: '', title: '',
    conditions: [{ field: 'symptom', operator: 'has', value: '' }], checks: [], user_advice: [], priority: '',
    recommendation_level: 'technician', notify_technician: true, source: '', change_note: '',
});
const form = useForm(blank());
const openNew = () => {
    isNew.value = true;
    form.defaults(blank()); form.reset(); form.clearErrors();
    editor.value = true;
};
const openEdit = () => {
    const r = s.value;
    isNew.value = false;
    form.clearErrors();
    Object.assign(form, {
        code: r.code, type: r.type, category_id: r.category_id ?? '', title: r.title,
        conditions: r.conditions.map((c) => ({ field: c.field, operator: c.operator, value: c.value ?? '' })),
        checks: r.checks.map((c) => ({ label: c.label, document_type: c.document_type ?? '', page: c.page ?? '', section: c.section ?? '' })),
        user_advice: [...r.user_advice], priority: r.priority ?? '', recommendation_level: r.recommendation_level,
        notify_technician: r.notify_technician, source: r.source ?? '', change_note: '',
    });
    editor.value = true;
};
const onField = (c) => { const d = fieldDef(c.field); c.operator = d?.operators[0] ?? 'eq'; c.value = ''; };
const save = () => {
    form.transform((d) => {
        const data = {
            ...d,
            category_id: d.category_id || null,
            priority: d.priority || null,
            conditions: d.conditions.map((c) => ({ ...c, value: c.operator === 'filled' ? null : (c.value === '' ? null : String(c.value)) })),
            checks: d.checks.filter((c) => c.label.trim()).map((c) => ({ label: c.label, document_type: c.document_type || null, page: c.page || null, section: c.section || null })),
            user_advice: d.user_advice.filter((a) => a.trim()),
        };
        if (!isNew.value) { delete data.code; delete data.type; }
        return data;
    });
    const opts = { preserveScroll: true, onSuccess: () => (editor.value = false) };
    isNew.value ? form.post('/connaissances', opts) : form.put(`/connaissances/${s.value.id}`, opts);
};
const codeHint = computed(() => ({ diagnostic: 'ex. R-HEM-008', alert: 'ex. A-06', priority: 'ex. P-06' })[form.type]);
const conditionError = computed(() => form.errors.conditions || Object.entries(form.errors).find(([k]) => k.startsWith('conditions.'))?.[1]);
const processFeedback = (id) => router.put(`/retours/${id}`, {}, { preserveScroll: true });
const verdictTone = { correct: 'success', incomplete: 'warning', incorrect: 'danger', new_case: 'info' };
</script>

<template>
    <AppLayout title="Base de connaissances">
        <div class="page-head">
            <div>
                <h1 class="h1">Base de connaissances</h1>
                <p class="subtitle">Règles explicites, validées par des experts et versionnées · base en service v{{ rulesetVersion }}</p>
            </div>
            <div class="page-actions">
                <button v-if="can['rules.manage'] && tab !== 'alert'" type="button" class="btn btn-primary" @click="openNew"><Icon name="plus" />Nouvelle règle</button>
            </div>
        </div>

        <div class="tabs" role="tablist" style="margin-bottom: 20px">
            <button v-for="tb in tabs" :key="tb.value" type="button" role="tab" class="tab" :class="{ 'is-active': tab === tb.value }" @click="goTab(tb.value)">
                {{ tb.label }}<span class="count-pill">{{ counts[tb.value] }}</span>
            </button>
        </div>

        <!-- Retours -->
        <section v-if="tab === 'feedback'" class="card card-flush">
            <div class="table-wrap" style="border: 0">
                <table class="table">
                    <thead><tr><th>Avis</th><th>Règle</th><th>Commentaire</th><th>Technicien</th><th>Demande</th><th /></tr></thead>
                    <tbody>
                        <tr v-for="f in feedback" :key="f.id" :class="{ processed: f.is_processed }">
                            <td><Badge :tone="verdictTone[f.verdict_value] ?? 'neutral'">{{ f.verdict }}</Badge></td>
                            <td><Link v-if="f.rule" :href="`/connaissances?tab=${f.rule.type}&rule=${f.rule.id}`" class="mono strong">{{ f.rule.code }}</Link><div v-if="f.rule" class="cell-sub">{{ f.rule.title }}</div></td>
                            <td class="small">{{ f.comment ?? '—' }}</td>
                            <td>{{ f.user }}<div class="cell-sub">{{ f.when }}</div></td>
                            <td><Link v-if="f.request" :href="`/demandes/${f.request}`">{{ f.request }}</Link></td>
                            <td style="text-align: right"><button v-if="!f.is_processed && can['rules.manage']" type="button" class="btn btn-secondary btn-sm" @click="processFeedback(f.id)">Marquer traité</button><span v-else-if="f.is_processed" class="xs muted">Traité</span></td>
                        </tr>
                        <tr v-if="!feedback.length"><td colspan="6"><div class="empty"><p class="h3">Aucun retour</p></div></td></tr>
                    </tbody>
                </table>
            </div>
        </section>

        <div v-else class="kb">
            <aside class="card card-flush list">
                <div style="padding: 12px">
                    <div class="search-box"><Icon name="search" /><input v-model="q" type="search" class="input input-search" placeholder="Code, hypothèse…" aria-label="Rechercher une règle"></div>
                </div>
                <button v-for="r in rules" :key="r.id" type="button" class="rule-item" :class="{ 'is-active': s?.id === r.id }" @click="select(r.id)">
                    <div class="row" style="justify-content: space-between; gap: 8px"><span class="mono strong small">{{ r.code }}</span><Badge :tone="r.status.tone">{{ r.status.label }}</Badge></div>
                    <p class="small" style="margin: 4px 0 0; color: var(--ink)">{{ r.title }}</p>
                    <p class="xs muted" style="margin: 2px 0 0">{{ r.category ?? 'Toutes catégories' }} · {{ r.version }}</p>
                </button>
                <p v-if="!rules.length" class="small muted" style="padding: 0 16px 16px">Aucune règle.</p>
            </aside>

            <section v-if="s" class="card">
                <div class="card-head" style="align-items: flex-start">
                    <div>
                        <div class="row" style="gap: 8px; margin-bottom: 6px"><span class="mono strong">{{ s.code }}</span><Badge :tone="s.status.tone">{{ s.status.label }}</Badge><span class="xs muted">{{ s.version }}</span></div>
                        <h2 class="h2">{{ s.title }}</h2>
                        <p class="xs muted" style="margin: 4px 0 0">
                            {{ s.category ?? 'Toutes catégories' }}
                            <template v-if="s.validated_by"> · validée par {{ s.validated_by }} le {{ s.validated_at }}</template>
                            <template v-if="s.type === 'diagnostic'"> · utilisée dans {{ s.uses }} analyse{{ s.uses > 1 ? 's' : '' }}</template>
                        </p>
                    </div>
                    <button v-if="can['rules.manage'] && s.editable" type="button" class="btn btn-secondary btn-sm" @click="openEdit"><Icon name="edit" :size="16" />Modifier</button>
                </div>

                <div class="ifthen">
                    <p class="kw">SI</p>
                    <div class="stack" style="gap: 6px">
                        <div v-for="(c, i) in s.conditions" :key="i" class="cond">
                            <span v-if="i" class="and">ET</span>
                            <span>{{ c.field_label }}</span>
                            <span class="muted">{{ c.operator_label }}</span>
                            <strong v-if="c.value_label || c.value">{{ c.value_label || c.value }}</strong>
                        </div>
                    </div>
                    <p class="kw">ALORS</p>
                    <div>
                        <template v-if="s.type === 'diagnostic'">
                            <p style="margin: 0 0 8px">Proposer l’hypothèse « <strong>{{ s.title }}</strong> »</p>
                            <ol v-if="s.checks.length" class="plain">
                                <li v-for="(c, i) in s.checks" :key="i">{{ c.label }}<span v-if="c.page || c.section" class="xs muted"> — {{ [options.documentTypes.find((d) => d.value === c.document_type)?.label, c.page ? 'p. ' + c.page : null, c.section].filter(Boolean).join(', ') }}</span></li>
                            </ol>
                            <template v-if="s.user_advice.length">
                                <p class="xs muted strong" style="margin: 12px 0 4px">CONSEILS À L’UTILISATEUR {{ s.recommendation_level === 'all' ? '' : '(non affichés : réservés au technicien)' }}</p>
                                <ul class="plain"><li v-for="(a, i) in s.user_advice" :key="i">{{ a }}</li></ul>
                            </template>
                        </template>
                        <p v-else-if="s.type === 'priority'" style="margin: 0">Priorité <strong>{{ options.priorities.find((p) => p.value === s.priority)?.label }}</strong></p>
                        <p v-else style="margin: 0">{{ s.title }}<span class="xs muted"> (paramétrable dans Maintenance préventive › Règles d’alerte)</span></p>
                    </div>
                </div>

                <p v-if="s.source" class="xs muted" style="margin: 12px 0 0"><Icon name="book" :size="14" style="vertical-align: -2px" /> Source : {{ s.source }}</p>

                <div v-if="can['rules.manage'] && statusActions.length && s.type !== 'alert'" class="row" style="gap: 8px; margin-top: 16px; flex-wrap: wrap">
                    <button v-for="st in statusActions" :key="st" type="button" class="btn btn-sm" :class="st === 'validated' ? 'btn-primary' : 'btn-secondary'" @click="setStatus(st)">
                        {{ st === 'validated' ? 'Valider' : st === 'testing' ? 'Passer en test' : st === 'archived' ? 'Archiver' : 'Repasser en brouillon' }}
                    </button>
                </div>

                <div class="divider" style="margin: 20px 0 12px" />
                <p class="h3" style="margin: 0 0 8px">Historique des versions</p>
                <table class="table table-compact">
                    <thead><tr><th>Version</th><th>Modification</th><th>Par</th><th>Date</th></tr></thead>
                    <tbody>
                        <tr v-for="(v, i) in s.versions" :key="i"><td class="mono">{{ v.version }}</td><td>{{ v.note }}</td><td>{{ v.user ?? '—' }}</td><td>{{ v.date }}</td></tr>
                    </tbody>
                </table>
            </section>
            <section v-else class="card empty"><p class="h3">Sélectionnez une règle</p></section>
        </div>

        <Modal :show="editor" :title="isNew ? 'Nouvelle règle' : `Modifier ${s?.code}`" width="760px" @close="editor = false">
            <form id="ruleform" class="stack" style="gap: 14px" @submit.prevent="save">
                <div class="grid-3">
                    <Field v-if="isNew" label="Type" for="rtype"><select id="rtype" v-model="form.type" class="select"><option value="diagnostic">Diagnostic</option><option value="priority">Priorité</option></select></Field>
                    <Field v-if="isNew" label="Code" for="rcode" :help="codeHint" :error="form.errors.code"><input id="rcode" v-model="form.code" class="input mono" @input="form.code = form.code.toUpperCase()"></Field>
                    <Field label="Catégorie" for="rcat" optional :error="form.errors.category_id">
                        <select id="rcat" v-model="form.category_id" class="select"><option value="">Toutes</option><option v-for="c in options.categories" :key="c.id" :value="c.id">{{ c.name }}</option></select>
                    </Field>
                </div>
                <Field :label="form.type === 'diagnostic' ? 'Hypothèse proposée' : 'Intitulé'" for="rtitle" :error="form.errors.title"><input id="rtitle" v-model="form.title" class="input" placeholder="ex. Fusible d’alimentation défectueux"></Field>

                <div class="field">
                    <p class="label">SI (toutes les conditions)</p>
                    <div v-for="(c, i) in form.conditions" :key="i" class="cond-edit">
                        <select v-model="c.field" class="select" :aria-label="`Champ ${i + 1}`" @change="onField(c)"><option v-for="f in options.fields" :key="f.value" :value="f.value">{{ f.label }}</option></select>
                        <select v-model="c.operator" class="select" :aria-label="`Opérateur ${i + 1}`"><option v-for="o in options.operators.filter((o) => fieldDef(c.field)?.operators.includes(o.value))" :key="o.value" :value="o.value">{{ o.label }}</option></select>
                        <select v-if="fieldDef(c.field)?.options && c.operator !== 'filled'" v-model="c.value" class="select" :aria-label="`Valeur ${i + 1}`"><option value="" disabled>Valeur…</option><option v-for="o in fieldDef(c.field).options" :key="o.value" :value="o.value">{{ o.label }}</option></select>
                        <input v-else-if="c.operator !== 'filled'" v-model="c.value" class="input" :type="c.field.startsWith('history.') ? 'number' : 'text'" :aria-label="`Valeur ${i + 1}`">
                        <span v-else />
                        <button type="button" class="btn btn-ghost btn-icon" aria-label="Retirer la condition" :disabled="form.conditions.length === 1" @click="form.conditions.splice(i, 1)"><Icon name="x" /></button>
                    </div>
                    <button type="button" class="link-btn" style="align-self: flex-start" @click="form.conditions.push({ field: 'symptom', operator: 'has', value: '' })">+ Ajouter une condition</button>
                    <p v-if="conditionError" class="error">{{ conditionError }}</p>
                </div>

                <template v-if="form.type === 'diagnostic'">
                    <div class="field">
                        <p class="label">ALORS · vérifications recommandées au technicien</p>
                        <div v-for="(c, i) in form.checks" :key="i" class="check-edit">
                            <input v-model="c.label" class="input" placeholder="Vérification" :aria-label="`Vérification ${i + 1}`">
                            <select v-model="c.document_type" class="select" :aria-label="`Document ${i + 1}`"><option value="">Document…</option><option v-for="d in options.documentTypes" :key="d.value" :value="d.value">{{ d.label }}</option></select>
                            <input v-model="c.page" type="number" min="1" class="input" placeholder="Page" :aria-label="`Page ${i + 1}`">
                            <button type="button" class="btn btn-ghost btn-icon" aria-label="Retirer" @click="form.checks.splice(i, 1)"><Icon name="x" /></button>
                        </div>
                        <button type="button" class="link-btn" style="align-self: flex-start" @click="form.checks.push({ label: '', document_type: '', page: '', section: '' })">+ Ajouter une vérification</button>
                    </div>
                    <div class="field">
                        <p class="label">Conseils sans risque pour l’utilisateur <span class="opt">(facultatif)</span></p>
                        <div v-for="(a, i) in form.user_advice" :key="i" class="row" style="gap: 8px; margin-bottom: 6px">
                            <input v-model="form.user_advice[i]" class="input" :aria-label="`Conseil ${i + 1}`">
                            <button type="button" class="btn btn-ghost btn-icon" aria-label="Retirer" @click="form.user_advice.splice(i, 1)"><Icon name="x" /></button>
                        </div>
                        <button type="button" class="link-btn" style="align-self: flex-start" @click="form.user_advice.push('')">+ Ajouter un conseil</button>
                    </div>
                    <Field label="Recommandations visibles par" for="rlevel">
                        <select id="rlevel" v-model="form.recommendation_level" class="select"><option value="technician">Technicien uniquement</option><option value="all">Utilisateur et technicien</option></select>
                    </Field>
                </template>
                <Field v-else label="ALORS · priorité proposée" for="rprio" :error="form.errors.priority">
                    <select id="rprio" v-model="form.priority" class="select"><option value="" disabled>Choisir…</option><option v-for="p in options.priorities" :key="p.value" :value="p.value">{{ p.label }}</option></select>
                </Field>
                <div class="grid-2">
                    <Field label="Source" for="rsource" optional><input id="rsource" v-model="form.source" class="input" placeholder="ex. Manuel de service §6.2, retour d’expérience"></Field>
                    <Field v-if="!isNew" label="Note de version" for="rnote" optional><input id="rnote" v-model="form.change_note" class="input" placeholder="ex. Ajout de la condition sur le voyant"></Field>
                </div>
                <p v-if="!isNew && s?.status.value === 'validated'" class="notice notice-warning small"><Icon name="alert" :size="16" /><span>Cette règle est en service : la nouvelle version sera utilisée immédiatement et vous en serez indiqué comme valideur.</span></p>
                <p v-if="isNew" class="xs muted" style="margin: 0">La règle est créée en brouillon : elle n’est utilisée qu’après validation.</p>
            </form>
            <template #footer>
                <button type="button" class="btn btn-secondary" @click="editor = false">Annuler</button>
                <button type="submit" form="ruleform" class="btn btn-primary" :disabled="form.processing">{{ isNew ? 'Créer le brouillon' : 'Enregistrer la version' }}</button>
            </template>
        </Modal>
    </AppLayout>
</template>

<style scoped>
.kb { display: grid; grid-template-columns: 340px minmax(0, 1fr); gap: 20px; align-items: start; }
.list { max-height: calc(100vh - 220px); overflow-y: auto; }
.rule-item { display: block; width: 100%; text-align: left; padding: 12px 16px; border: 0; border-top: 1px solid var(--line-2); background: none; font: inherit; cursor: pointer; }
.rule-item:hover { background: var(--bg-soft); }
.rule-item.is-active { background: var(--primary-soft); box-shadow: inset 3px 0 0 var(--primary); }
.ifthen { display: grid; grid-template-columns: 70px minmax(0, 1fr); gap: 12px 16px; margin-top: 16px; padding: 16px; background: var(--bg-soft); border-radius: 12px; }
.kw { margin: 0; font-weight: 800; font-size: 13px; color: var(--primary); letter-spacing: .05em; }
.cond { display: flex; gap: 6px; flex-wrap: wrap; align-items: baseline; font-size: 14px; }
.and { font-size: 11px; font-weight: 700; color: var(--muted-2); }
.plain { margin: 0; padding-left: 18px; font-size: 14px; color: var(--ink-2); display: flex; flex-direction: column; gap: 4px; }
.table-compact :deep(td), .table-compact :deep(th) { padding: 8px 10px; font-size: 13px; }
.cond-edit { display: grid; grid-template-columns: minmax(0, 1.6fr) minmax(0, .9fr) minmax(0, 1.2fr) 40px; gap: 8px; margin-bottom: 8px; }
.check-edit { display: grid; grid-template-columns: minmax(0, 2fr) minmax(0, 1fr) 80px 40px; gap: 8px; margin-bottom: 8px; }
.field { display: flex; flex-direction: column; gap: 6px; }
tr.processed td { opacity: .6; }
@media (max-width: 960px) { .kb { grid-template-columns: 1fr; } .list { max-height: 320px; } .cond-edit, .check-edit { grid-template-columns: 1fr 40px; } }
</style>
