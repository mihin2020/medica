<script setup>
/**
 * Signalement en 4 étapes, commun au compte connecté (« web ») et au scan d'un QR code (« public »).
 * 1. Équipement · 2. Symptômes · 3. Questions ciblées · 4. Détails et envoi.
 */
import { computed, ref, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import Icon from './Icon.vue';
import Field from './Field.vue';

const props = defineProps({
    mode: { type: String, default: 'web' },
    token: { type: String, default: null },
    equipment: { type: Object, default: null },         // équipement imposé (QR d'appareil)
    equipmentOptions: { type: Array, default: () => [] },
    selected: { type: Number, default: null },
    symptoms: Array,
    impacts: Array,
    identity: { type: Object, default: null },
    initialType: { type: String, default: 'report' },
});
const isPublic = props.mode === 'public';

const form = useForm({
    type: props.initialType,
    equipment_id: props.equipment?.id ?? props.selected ?? (props.equipmentOptions.length === 1 ? props.equipmentOptions[0].id : null),
    symptoms: [],
    answers: {},
    summary: '',
    description: '',
    error_code: '',
    occurred_at: '',
    circumstances: '',
    impact: '',
    files: [],
    reporter_name: props.identity?.name ?? '',
    reporter_phone: props.identity?.phone ?? '',
    token: props.token,
    website: '',
});

const isQuestion = computed(() => form.type === 'question');
const steps = computed(() => (isQuestion.value
    ? [{ key: 'equipment', label: 'Équipement' }, { key: 'details', label: 'Votre question' }]
    : [{ key: 'equipment', label: 'Équipement' }, { key: 'symptoms', label: 'Symptômes' }, { key: 'questions', label: 'Questions' }, { key: 'details', label: 'Détails' }]));
const step = ref(props.equipment || props.selected ? 1 : 0);
watch(isQuestion, () => (step.value = Math.min(step.value, steps.value.length - 1)));
const current = computed(() => steps.value[step.value].key);

// Étape 1 — équipement
const filter = ref('');
const chosen = computed(() => props.equipment ?? props.equipmentOptions.find((e) => e.id === form.equipment_id) ?? null);
const filtered = computed(() => {
    const f = filter.value.trim().toLowerCase();
    return f ? props.equipmentOptions.filter((e) => `${e.name} ${e.code} ${e.service ?? ''} ${e.organization ?? ''}`.toLowerCase().includes(f)) : props.equipmentOptions;
});

// Étape 2 — symptômes
const toggleSymptom = (v) => {
    const i = form.symptoms.indexOf(v);
    i === -1 ? form.symptoms.push(v) : form.symptoms.splice(i, 1);
};

// Étape 3 — questions selon l'équipement et les symptômes
const questions = ref([]);
const loadingQuestions = ref(false);
const questionsError = ref(null);
const xsrf = () => decodeURIComponent((document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/) || [])[1] ?? '');
async function loadQuestions() {
    loadingQuestions.value = true;
    questionsError.value = null;
    try {
        const res = await fetch(isPublic ? '/qr/questions' : '/signaler/questions', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': xsrf(), 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
            body: JSON.stringify({ token: props.token, equipment_id: form.equipment_id, symptoms: form.symptoms }),
        });
        if (!res.ok) throw new Error(res.status);
        questions.value = (await res.json()).questions;
        const keep = Object.fromEntries(questions.value.map((q) => [q.key, form.answers[q.key] ?? null]));
        form.answers = keep;
    } catch {
        questions.value = [];
        questionsError.value = 'Les questions n’ont pas pu être chargées. Vous pouvez continuer : le technicien complétera.';
    } finally {
        loadingQuestions.value = false;
    }
}

// Navigation
const stepError = ref(null);
function next() {
    stepError.value = null;
    if (current.value === 'equipment' && !form.equipment_id) {
        stepError.value = 'Choisissez l’équipement concerné.';
        return;
    }
    if (current.value === 'symptoms') {
        if (!form.symptoms.length) {
            stepError.value = 'Choisissez au moins un symptôme.';
            return;
        }
        loadQuestions();
    }
    step.value++;
    window.scrollTo({ top: 0, behavior: 'smooth' });
}
const prev = () => { stepError.value = null; step.value--; };

// Pièces jointes
const fileError = ref(null);
function addFiles(e) {
    fileError.value = null;
    for (const f of e.target.files) {
        if (form.files.length >= 3) { fileError.value = '3 fichiers au maximum.'; break; }
        if (f.size > 10 * 1024 * 1024) { fileError.value = `« ${f.name} » dépasse 10 Mo.`; continue; }
        form.files.push(f);
    }
    e.target.value = '';
}
const nowLocal = () => { const d = new Date(); d.setMinutes(d.getMinutes() - d.getTimezoneOffset()); return d.toISOString().slice(0, 16); };

const errorStep = { equipment_id: 'equipment', symptoms: 'symptoms' };
function submit() {
    form.transform((d) => {
        const data = { ...d, answers: Object.fromEntries(Object.entries(d.answers).filter(([, v]) => v)) };
        if (data.type === 'question') { delete data.symptoms; delete data.impact; data.answers = {}; }
        return data;
    }).post(isPublic ? '/qr/signaler' : '/demandes', {
        forceFormData: true,
        preserveScroll: true,
        onError: (errors) => {
            const k = Object.keys(errors).map((e) => errorStep[e]).find(Boolean);
            if (k) step.value = steps.value.findIndex((s) => s.key === k);
        },
    });
}
const answered = computed(() => questions.value.filter((q) => form.answers[q.key]).length);
</script>

<template>
    <div class="wizard" :class="{ 'is-public': isPublic }">
        <div class="seg type-switch" role="tablist" aria-label="Type de demande">
            <button type="button" class="seg-item" :class="{ 'is-active': !isQuestion }" @click="form.type = 'report'">Signaler une panne</button>
            <button type="button" class="seg-item" :class="{ 'is-active': isQuestion }" @click="form.type = 'question'">Poser une question</button>
        </div>

        <ol class="stepper" aria-label="Étapes">
            <li v-for="(s, i) in steps" :key="s.key" :class="{ 'is-done': i < step, 'is-current': i === step }">
                <span class="step-num"><Icon v-if="i < step" name="check" :size="14" /><template v-else>{{ i + 1 }}</template></span>
                <span class="step-label">{{ s.label }}</span>
            </li>
        </ol>

        <form class="card wizard-card" novalidate @submit.prevent="current === 'details' ? submit() : next()">
            <!-- 1. Équipement -->
            <template v-if="current === 'equipment'">
                <h2 class="h2">Quel équipement est concerné ?</h2>
                <div v-if="equipment" class="eq-fixed">
                    <Icon name="monitor" :size="22" />
                    <div><p class="strong" style="margin: 0">{{ equipment.name }}</p><p class="xs muted" style="margin: 0">{{ equipment.code }}<template v-if="equipment.service"> · {{ equipment.service }}</template></p></div>
                </div>
                <template v-else>
                    <div class="search-box">
                        <Icon name="search" />
                        <input v-model="filter" type="search" class="input input-search" placeholder="Nom, identifiant ou service…" aria-label="Rechercher un équipement">
                    </div>
                    <div class="eq-list" role="radiogroup" aria-label="Équipement">
                        <label v-for="e in filtered" :key="e.id" class="choice" :class="{ 'is-selected': form.equipment_id === e.id }">
                            <input v-model="form.equipment_id" type="radio" class="sr-only" :value="e.id">
                            <span class="choice-mark"><Icon v-if="form.equipment_id === e.id" name="check" :size="12" /></span>
                            <span style="min-width: 0">
                                <span class="choice-title">{{ e.name }}</span>
                                <span class="choice-desc">{{ e.code }}<template v-if="e.service"> · {{ e.service }}</template><template v-if="e.organization"> · {{ e.organization }}</template></span>
                            </span>
                        </label>
                        <p v-if="!filtered.length" class="muted small">Aucun équipement ne correspond.</p>
                    </div>
                </template>
            </template>

            <!-- 2. Symptômes -->
            <template v-else-if="current === 'symptoms'">
                <h2 class="h2">Que constatez-vous ?</h2>
                <p class="small muted" style="margin: -8px 0 0">Plusieurs choix possibles.</p>
                <div class="choice-grid">
                    <label v-for="s in symptoms" :key="s.value" class="choice" :class="{ 'is-selected': form.symptoms.includes(s.value) }">
                        <input type="checkbox" class="sr-only" :checked="form.symptoms.includes(s.value)" @change="toggleSymptom(s.value)">
                        <span class="choice-mark"><Icon v-if="form.symptoms.includes(s.value)" name="check" :size="12" /></span>
                        <span class="choice-title">{{ s.label }}</span>
                    </label>
                </div>
                <p v-if="form.errors.symptoms" class="error">{{ form.errors.symptoms }}</p>
            </template>

            <!-- 3. Questions -->
            <template v-else-if="current === 'questions'">
                <h2 class="h2">Quelques vérifications simples</h2>
                <p class="small muted" style="margin: -8px 0 0">Elles aident le technicien à préparer son intervention. Répondez « Je ne sais pas » si vous n’êtes pas sûr.</p>
                <p v-if="loadingQuestions" class="muted">Chargement des questions…</p>
                <div v-else-if="questionsError" class="notice notice-warning"><Icon name="alert" :size="18" /><span>{{ questionsError }}</span></div>
                <p v-else-if="!questions.length" class="notice notice-neutral"><Icon name="info" :size="18" /><span>Aucune question complémentaire pour ces symptômes. Passez à l’étape suivante.</span></p>
                <fieldset v-for="q in questions" :key="q.key" class="question">
                    <legend class="strong">{{ q.label }}</legend>
                    <p v-if="q.help" class="xs muted" style="margin: 2px 0 8px">{{ q.help }}</p>
                    <div class="row" style="gap: 8px; flex-wrap: wrap">
                        <label v-for="o in q.options" :key="o.value" class="chip" :class="{ 'is-selected': form.answers[q.key] === o.value }">
                            <input v-model="form.answers[q.key]" type="radio" class="sr-only" :name="q.key" :value="o.value">{{ o.label }}
                        </label>
                    </div>
                </fieldset>
                <p v-if="questions.length" class="xs muted" style="margin: 0">{{ answered }} / {{ questions.length }} réponse(s)</p>
            </template>

            <!-- 4. Détails -->
            <template v-else>
                <h2 class="h2">{{ isQuestion ? 'Votre question' : 'Décrivez le problème' }}</h2>
                <div v-if="chosen" class="eq-fixed eq-small"><Icon name="monitor" :size="18" /><span class="small"><strong>{{ chosen.name }}</strong> · {{ chosen.code }}</span></div>
                <Field :label="isQuestion ? 'Question' : 'Description du problème'" for="desc" :error="form.errors.description">
                    <textarea id="desc" v-model="form.description" class="textarea" rows="4" required :placeholder="isQuestion ? 'ex. Quelle est la procédure de nettoyage hebdomadaire ?' : 'ex. L’appareil ne s’allume plus ce matin, aucun voyant.'" />
                </Field>
                <template v-if="!isQuestion">
                    <div class="grid-2">
                        <Field v-if="form.symptoms.includes('error_code')" label="Code ou message affiché" for="code" optional :error="form.errors.error_code">
                            <input id="code" v-model="form.error_code" class="input" placeholder="ex. E-14">
                        </Field>
                        <Field label="Apparu le" for="occ" optional :error="form.errors.occurred_at">
                            <input id="occ" v-model="form.occurred_at" type="datetime-local" class="input" :max="nowLocal()">
                        </Field>
                        <Field label="Circonstances" for="circ" optional :error="form.errors.circumstances">
                            <input id="circ" v-model="form.circumstances" class="input" placeholder="ex. Au démarrage, après une coupure">
                        </Field>
                    </div>
                    <fieldset class="field" :class="{ 'has-error': form.errors.impact }">
                        <legend class="label">Impact sur l’activité</legend>
                        <div class="choice-grid">
                            <label v-for="i in impacts" :key="i.value" class="choice" :class="{ 'is-selected': form.impact === i.value }">
                                <input v-model="form.impact" type="radio" class="sr-only" :value="i.value">
                                <span class="choice-mark"><Icon v-if="form.impact === i.value" name="check" :size="12" /></span>
                                <span><span class="choice-title">{{ i.label }}</span><span class="choice-desc">{{ i.description }}</span></span>
                            </label>
                        </div>
                        <p v-if="form.errors.impact" class="error">{{ form.errors.impact }}</p>
                    </fieldset>
                </template>

                <div class="field">
                    <span class="label">Photos ou documents <span class="opt">(facultatif)</span></span>
                    <label class="drop">
                        <Icon name="camera" :size="20" /><span>Prendre une photo ou joindre un fichier</span>
                        <input type="file" class="sr-only" accept="image/*,.pdf" multiple @change="addFiles">
                    </label>
                    <ul v-if="form.files.length" class="files">
                        <li v-for="(f, i) in form.files" :key="i"><Icon name="paperclip" :size="14" />{{ f.name }}<button type="button" class="link-btn" @click="form.files.splice(i, 1)">Retirer</button></li>
                    </ul>
                    <p class="help">JPG, PNG ou PDF · 3 fichiers, 10 Mo chacun.</p>
                    <p v-if="fileError || form.errors['files.0'] || form.errors.files" class="error">{{ fileError || form.errors['files.0'] || form.errors.files }}</p>
                </div>

                <template v-if="isPublic">
                    <div class="divider" />
                    <p class="small muted" style="margin: 0">Vos coordonnées permettent au technicien de vous rappeler et de vous tenir informé par SMS.</p>
                    <div class="grid-2">
                        <Field label="Votre nom" for="rname" :error="form.errors.reporter_name"><input id="rname" v-model="form.reporter_name" class="input" autocomplete="name" required></Field>
                        <Field label="Téléphone" for="rphone" :error="form.errors.reporter_phone"><input id="rphone" v-model="form.reporter_phone" type="tel" class="input" autocomplete="tel" placeholder="+226 70 00 00 00" required></Field>
                    </div>
                    <input v-model="form.website" type="text" name="website" class="hp" tabindex="-1" autocomplete="off" aria-hidden="true">
                </template>
            </template>

            <p v-if="stepError" class="error" role="alert">{{ stepError }}</p>
            <p v-if="form.hasErrors && current === 'details'" class="error" role="alert">Vérifiez les champs signalés.</p>

            <div class="wizard-foot">
                <button v-if="step > 0" type="button" class="btn btn-secondary" @click="prev"><Icon name="arrowLeft" />Retour</button>
                <span v-else />
                <button v-if="current !== 'details'" type="submit" class="btn btn-primary">Continuer<Icon name="arrowRight" /></button>
                <button v-else type="submit" class="btn btn-primary" :disabled="form.processing"><Icon name="send" />{{ form.processing ? 'Envoi…' : (isQuestion ? 'Envoyer la question' : 'Envoyer le signalement') }}</button>
            </div>
        </form>
    </div>
</template>

<style scoped>
.wizard { display: flex; flex-direction: column; gap: 16px; max-width: 720px; }
.type-switch { align-self: flex-start; }
.stepper { list-style: none; margin: 0; padding: 0; display: flex; gap: 8px; }
.stepper li { flex: 1; display: flex; align-items: center; gap: 8px; padding-top: 10px; border-top: 3px solid var(--line); color: var(--muted-2); font-size: 13px; }
.stepper li.is-done { border-color: var(--primary); color: var(--ink-2); }
.stepper li.is-current { border-color: var(--primary); color: var(--ink); font-weight: 600; }
.step-num { width: 22px; height: 22px; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; background: var(--line-2); font-size: 12px; font-weight: 700; flex-shrink: 0; }
.is-done .step-num, .is-current .step-num { background: var(--primary); color: #fff; }
.wizard-card { display: flex; flex-direction: column; gap: 16px; }
.eq-fixed { display: flex; gap: 12px; align-items: center; padding: 14px; border-radius: 10px; background: var(--primary-soft); color: var(--primary-ink); }
.eq-fixed .muted { color: var(--primary-ink); opacity: .8; }
.eq-small { padding: 10px 12px; }
.eq-list { display: flex; flex-direction: column; gap: 8px; max-height: 420px; overflow-y: auto; padding: 2px; }
.eq-list .choice { display: flex; gap: 12px; align-items: center; }
.question { border: 0; margin: 0; padding: 14px 0 0; border-top: 1px solid var(--line-2); }
.question legend { padding: 0; font-size: 15px; }
.drop { display: flex; align-items: center; justify-content: center; gap: 10px; padding: 18px; border: 1.5px dashed var(--field); border-radius: 10px; color: var(--muted); cursor: pointer; font-size: 14px; }
.drop:hover { border-color: var(--primary); color: var(--primary-ink); }
.files { list-style: none; margin: 8px 0 0; padding: 0; display: flex; flex-direction: column; gap: 6px; font-size: 13px; }
.files li { display: flex; align-items: center; gap: 6px; }
.files .link-btn { margin-left: auto; }
.hp { position: absolute; left: -10000px; width: 1px; height: 1px; opacity: 0; }
.wizard-foot { display: flex; justify-content: space-between; gap: 12px; padding-top: 8px; border-top: 1px solid var(--line-2); }
fieldset.field { border: 0; padding: 0; margin: 0; }
.is-public .stepper .step-label { display: none; }
.is-public .stepper li.is-current .step-label { display: inline; }
@media (max-width: 560px) {
    .stepper .step-label { display: none; }
    .stepper li.is-current .step-label { display: inline; }
    .wizard-foot .btn { flex: 1; justify-content: center; }
}
</style>
