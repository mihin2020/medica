<script setup>
import { computed, ref } from 'vue';
import { Link, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import Icon from '@/Components/Icon.vue';
import Field from '@/Components/Field.vue';

const props = defineProps({
    context: Object, equipmentOptions: Array, technician: Object, hypotheses: Array, otherCause: String,
    checks: Array, parts: Array, results: Array, checkResults: Array, feedbackOptions: Array, today: String,
});
const ctx = props.context;
const confirmed = props.hypotheses.find((h) => h.confirmed);

const form = useForm({
    equipment_id: ctx.equipment?.id ?? '',
    maintenance_request_id: ctx.request?.id ?? null,
    preventive_plan_id: ctx.plan?.id ?? null,
    performed_at: props.today,
    type: ctx.plan ? 'preventive' : 'corrective',
    initial_problem: ctx.request ? (ctx.request.description || ctx.request.summary) : '',
    diagnosis: confirmed?.title ?? props.otherCause ?? '',
    checks: props.checks.map((c) => ({ label: c.label, result: c.result, note: '' })),
    operations: ctx.plan ? `${ctx.plan.operation}${ctx.plan.reference ? ` (${ctx.plan.reference})` : ''}.` : '',
    parts: [],
    result: 'resolved',
    recommendations: '',
    feedback: confirmed ? 'correct' : '',
    feedback_rule_id: confirmed?.rule_id ?? props.hypotheses[0]?.rule_id ?? null,
    feedback_comment: '',
    files: [],
    close: !!ctx.request,
});

const addCheck = () => form.checks.push({ label: '', result: 'conform', note: '' });
const addPart = () => form.parts.push({ spare_part_id: '', quantity: 1 });
const partStock = (id) => props.parts.find((p) => p.id === id)?.quantity ?? null;
const partWarnings = computed(() => form.parts.filter((p) => p.spare_part_id && p.quantity > (partStock(p.spare_part_id) ?? 0)));
const resultObj = computed(() => props.results.find((r) => r.value === form.result));

const fileError = ref(null);
function addFiles(e) {
    fileError.value = null;
    for (const f of e.target.files) {
        if (form.files.length >= 5) { fileError.value = '5 fichiers au maximum.'; break; }
        if (f.size > 10 * 1024 * 1024) { fileError.value = `« ${f.name} » dépasse 10 Mo.`; continue; }
        form.files.push(f);
    }
    e.target.value = '';
}
const submit = () => form
    .transform((d) => ({
        ...d,
        checks: d.checks.filter((c) => c.label.trim()),
        parts: d.parts.filter((p) => p.spare_part_id),
        feedback: d.feedback || null,
        feedback_rule_id: d.feedback ? d.feedback_rule_id : null,
        close: d.close && d.result === 'resolved',
    }))
    .post('/interventions', { forceFormData: true, preserveScroll: true });
const back = ctx.request ? `/demandes/${ctx.request.number}` : (ctx.plan ? '/preventif' : (ctx.equipment ? `/equipements/${ctx.equipment.code}` : '/demandes'));
const ruleOptions = computed(() => props.hypotheses.filter((h, i, arr) => arr.findIndex((x) => x.rule_id === h.rule_id) === i));
</script>

<template>
    <AppLayout title="Enregistrer une intervention">
        <div class="page-head">
            <div>
                <h1 class="h1">Enregistrer une intervention</h1>
                <p class="subtitle">
                    <template v-if="ctx.equipment">{{ ctx.equipment.name }} · {{ ctx.equipment.code }} · {{ ctx.equipment.organization }}</template>
                    <template v-if="ctx.request"> · demande <Link :href="`/demandes/${ctx.request.number}`">{{ ctx.request.number }}</Link></template>
                    <template v-if="ctx.plan"> · plan préventif</template>
                </p>
            </div>
        </div>

        <form class="stack" style="max-width: 880px" novalidate @submit.prevent="submit">
            <section class="card">
                <h2 class="h2" style="margin-bottom: 16px">Contexte</h2>
                <div class="grid-2">
                    <Field v-if="!ctx.equipment" label="Équipement" for="eq" :error="form.errors.equipment_id">
                        <select id="eq" v-model="form.equipment_id" class="select" required>
                            <option value="" disabled>Choisir…</option>
                            <option v-for="e in equipmentOptions" :key="e.id" :value="e.id">{{ e.label }}</option>
                        </select>
                    </Field>
                    <Field label="Type d’intervention" for="type" :error="form.errors.type">
                        <select id="type" v-model="form.type" class="select" :disabled="!!ctx.plan">
                            <option value="corrective">Corrective</option>
                            <option value="preventive">Préventive</option>
                        </select>
                    </Field>
                    <Field label="Date" for="date" :error="form.errors.performed_at"><input id="date" v-model="form.performed_at" type="date" class="input" :max="today"></Field>
                    <Field label="Technicien"><input class="input" :value="technician.name" disabled></Field>
                </div>
                <Field v-if="form.type === 'corrective'" label="Problème initial" for="init" optional :error="form.errors.initial_problem" style="margin-top: 16px">
                    <textarea id="init" v-model="form.initial_problem" class="textarea" rows="2" />
                </Field>
            </section>

            <section v-if="form.type === 'corrective'" class="card">
                <h2 class="h2" style="margin-bottom: 4px">Diagnostic</h2>
                <p v-if="hypotheses.length" class="small muted" style="margin: 0 0 12px">
                    <template v-if="confirmed">Hypothèse confirmée lors de l’analyse : <strong>{{ confirmed.title }}</strong> ({{ confirmed.rule_code }}).</template>
                    <template v-else>Hypothèses proposées : {{ hypotheses.map((h) => h.title).join(' · ') }}</template>
                </p>
                <Field label="Diagnostic retenu" for="diag" :error="form.errors.diagnosis">
                    <input id="diag" v-model="form.diagnosis" class="input" list="hyp-list" required>
                    <datalist id="hyp-list"><option v-for="h in hypotheses" :key="h.id" :value="h.title" /></datalist>
                </Field>
            </section>

            <section class="card">
                <div class="card-head"><h2 class="h2">Vérifications effectuées</h2><button type="button" class="btn btn-ghost btn-sm" @click="addCheck"><Icon name="plus" :size="16" />Ajouter</button></div>
                <div v-if="form.checks.length" class="stack" style="gap: 10px">
                    <div v-for="(c, i) in form.checks" :key="i" class="line">
                        <input v-model="c.label" class="input" placeholder="Vérification" :aria-label="`Vérification ${i + 1}`">
                        <select v-model="c.result" class="select" :aria-label="`Résultat ${i + 1}`"><option v-for="o in checkResults" :key="o.value" :value="o.value">{{ o.label }}</option></select>
                        <button type="button" class="btn btn-ghost btn-icon" aria-label="Retirer" @click="form.checks.splice(i, 1)"><Icon name="x" /></button>
                    </div>
                </div>
                <p v-else class="small muted" style="margin: 0">Aucune vérification renseignée.</p>
            </section>

            <section class="card">
                <h2 class="h2" style="margin-bottom: 16px">Travaux réalisés</h2>
                <Field label="Opérations effectuées" for="ops" :error="form.errors.operations">
                    <textarea id="ops" v-model="form.operations" class="textarea" rows="4" required placeholder="ex. Remplacement du fusible F2, test de mise sous tension, contrôle qualité conforme." />
                </Field>
                <div class="card-head" style="margin: 16px 0 8px"><p class="label" style="margin: 0">Pièces utilisées</p><button type="button" class="btn btn-ghost btn-sm" @click="addPart"><Icon name="plus" :size="16" />Ajouter une pièce</button></div>
                <div v-for="(p, i) in form.parts" :key="i" class="line" style="margin-bottom: 8px">
                    <select v-model="p.spare_part_id" class="select" :aria-label="`Pièce ${i + 1}`">
                        <option value="" disabled>Choisir une pièce…</option>
                        <option v-for="sp in parts" :key="sp.id" :value="sp.id">{{ sp.name }} · {{ sp.reference }} (stock {{ sp.quantity }})</option>
                    </select>
                    <input v-model.number="p.quantity" type="number" min="1" class="input qty" :aria-label="`Quantité ${i + 1}`">
                    <button type="button" class="btn btn-ghost btn-icon" aria-label="Retirer" @click="form.parts.splice(i, 1)"><Icon name="x" /></button>
                </div>
                <p v-if="form.errors['parts.0.spare_part_id'] || form.errors.parts" class="error">{{ form.errors['parts.0.spare_part_id'] || form.errors.parts }}</p>
                <p v-if="partWarnings.length" class="notice notice-warning small"><Icon name="alert" :size="16" /><span>Quantité supérieure au stock enregistré : la sortie sera refusée. Mettez d’abord le stock à jour dans « Pièces ».</span></p>
                <p v-if="!form.parts.length" class="small muted" style="margin: 0">Aucune pièce.</p>
                <p v-if="Object.keys(form.errors).find((k) => k.startsWith('parts.') && !k.endsWith('spare_part_id'))" class="error">{{ form.errors[Object.keys(form.errors).find((k) => k.startsWith('parts.'))] }}</p>
            </section>

            <section class="card">
                <h2 class="h2" style="margin-bottom: 16px">Résultat</h2>
                <div class="choice-grid" role="radiogroup" aria-label="Résultat">
                    <label v-for="r in results" :key="r.value" class="choice" :class="{ 'is-selected': form.result === r.value }">
                        <input v-model="form.result" type="radio" class="sr-only" :value="r.value">
                        <span class="choice-mark"><Icon v-if="form.result === r.value" name="check" :size="12" /></span>
                        <span><span class="choice-title">{{ r.label }}</span><span class="choice-desc">{{ r.description }}</span></span>
                    </label>
                </div>
                <p v-if="form.errors.result" class="error">{{ form.errors.result }}</p>
                <Field label="Recommandations" for="reco" optional :error="form.errors.recommendations" style="margin-top: 16px">
                    <textarea id="reco" v-model="form.recommendations" class="textarea" rows="2" placeholder="ex. Prévoir l’installation d’un onduleur." />
                </Field>
                <div class="field" style="margin-top: 16px">
                    <span class="label">Photos ou rapport <span class="opt">(facultatif)</span></span>
                    <label class="drop"><Icon name="upload" :size="18" /><span>Joindre des fichiers</span><input type="file" class="sr-only" accept="image/*,.pdf" multiple @change="addFiles"></label>
                    <ul v-if="form.files.length" class="files"><li v-for="(f, i) in form.files" :key="i"><Icon name="paperclip" :size="14" />{{ f.name }}<button type="button" class="link-btn" @click="form.files.splice(i, 1)">Retirer</button></li></ul>
                    <p v-if="fileError || form.errors['files.0']" class="error">{{ fileError || form.errors['files.0'] }}</p>
                </div>
                <label v-if="ctx.request" class="row" style="gap: 8px; margin-top: 16px; cursor: pointer" :class="{ muted: form.result !== 'resolved' }">
                    <input v-model="form.close" type="checkbox" class="checkbox" :disabled="form.result !== 'resolved'">
                    <span class="small">Clôturer la demande {{ ctx.request.number }} (l’utilisateur est prévenu)</span>
                </label>
                <p v-if="ctx.request && form.result !== 'resolved'" class="xs muted" style="margin: 6px 0 0">La demande reste ouverte « en intervention » tant que le problème n’est pas résolu.</p>
            </section>

            <section v-if="ruleOptions.length" class="card">
                <h2 class="h2" style="margin-bottom: 4px">Retour sur le système expert</h2>
                <p class="small muted" style="margin: 0 0 16px">Votre avis sert à améliorer les règles. Il est examiné dans la base de connaissances.</p>
                <div class="grid-2">
                    <Field label="Règle concernée" for="frule">
                        <select id="frule" v-model="form.feedback_rule_id" class="select"><option v-for="h in ruleOptions" :key="h.rule_id" :value="h.rule_id">{{ h.rule_code }} · {{ h.title }}</option></select>
                    </Field>
                    <Field label="Avis" for="fverdict" optional :error="form.errors.feedback">
                        <select id="fverdict" v-model="form.feedback" class="select"><option value="">Pas d’avis</option><option v-for="o in feedbackOptions" :key="o.value" :value="o.value">{{ o.label }}</option></select>
                    </Field>
                </div>
                <Field v-if="form.feedback" label="Commentaire" for="fcomment" optional style="margin-top: 12px"><input id="fcomment" v-model="form.feedback_comment" class="input"></Field>
            </section>

            <p v-if="form.hasErrors" class="error" role="alert">Vérifiez les champs signalés.</p>
            <div class="row" style="justify-content: flex-end; gap: 10px">
                <Link :href="back" class="btn btn-secondary">Annuler</Link>
                <button type="submit" class="btn btn-primary" :disabled="form.processing"><Icon name="check" />{{ form.processing ? 'Enregistrement…' : (form.close && form.result === 'resolved' && ctx.request ? 'Enregistrer et clôturer' : 'Enregistrer l’intervention') }}</button>
            </div>
            <p v-if="resultObj" class="xs muted" style="text-align: right; margin: 0">État de l’équipement après enregistrement : {{ form.result === 'resolved' ? 'en service' : 'dégradé (ou à l’arrêt s’il l’était déjà)' }}</p>
        </form>
    </AppLayout>
</template>

<style scoped>
.line { display: grid; grid-template-columns: minmax(0, 1fr) 180px 40px; gap: 8px; align-items: center; }
.line .qty { width: 100%; }
.line:has(.qty) { grid-template-columns: minmax(0, 1fr) 90px 40px; }
.drop { display: flex; align-items: center; justify-content: center; gap: 10px; padding: 16px; border: 1.5px dashed var(--field); border-radius: 10px; color: var(--muted); cursor: pointer; font-size: 14px; }
.files { list-style: none; margin: 8px 0 0; padding: 0; display: flex; flex-direction: column; gap: 6px; font-size: 13px; }
.files li { display: flex; align-items: center; gap: 6px; }
.files .link-btn { margin-left: auto; }
@media (max-width: 560px) { .line { grid-template-columns: 1fr 40px; } .line > :nth-child(2) { grid-column: 1; } }
</style>
