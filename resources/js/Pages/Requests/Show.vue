<script setup>
import { computed, ref } from 'vue';
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import Icon from '@/Components/Icon.vue';
import Badge from '@/Components/Badge.vue';
import PriorityTag from '@/Components/PriorityTag.vue';
import Modal from '@/Components/Modal.vue';
import Field from '@/Components/Field.vue';

const props = defineProps({
    request: Object, timeline: Array, messages: Array, analysis: Object, interventions: Array, userAdvice: Array,
    technicians: { type: Array, default: () => [] }, priorities: { type: Array, default: () => [] },
});
const can = usePage().props.auth.can;
const r = computed(() => props.request);
const staff = computed(() => can['requests.manage'] || can['diagnosis.validate']);
const canDecide = computed(() => can['diagnosis.validate'] && r.value.is_open && props.analysis && !props.analysis.decision);
const a = computed(() => props.analysis);

// Décision du technicien
const decision = useForm({
    decision: a.value?.is_covered ? 'confirm' : 'correct',
    hypothesis_id: a.value?.hypotheses?.[0]?.id ?? null,
    other_cause: '',
    comment: '',
    checks: Object.fromEntries((a.value?.hypotheses ?? []).flatMap((h) => h.checks).map((c) => [c.id, c.result ?? ''])),
    go_to_intervention: false,
});
const decide = (go) => {
    decision.go_to_intervention = go;
    decision.transform((d) => ({ ...d, checks: Object.fromEntries(Object.entries(d.checks).filter(([, v]) => v)) }))
        .post(`/analyses/${a.value.id}/decision`, { preserveScroll: true });
};
const decisionHelp = {
    confirm: 'L’hypothèse retenue est enregistrée dans la mémoire de l’équipement et renforce la règle.',
    correct: 'Indiquez la cause réelle : elle servira à créer ou ajuster une règle.',
    reject: 'Aucune hypothèse ne correspond. Expliquez pourquoi : la base de connaissances sera revue.',
    request_info: 'Votre question est envoyée à la personne qui a signalé (SMS si elle n’a pas de compte).',
};

// Statut, priorité, technicien
const statusModal = ref(false);
const statusForm = useForm({ status: '', note: '' });
const openStatus = (s) => { statusForm.status = s; statusForm.note = ''; statusModal.value = true; };
const submitStatus = () => statusForm.put(`/demandes/${r.value.number}/statut`, { preserveScroll: true, onSuccess: () => (statusModal.value = false) });

const prioModal = ref(false);
const prioForm = useForm({ priority: r.value.priority.value, reason: '' });
const submitPrio = () => prioForm.put(`/demandes/${r.value.number}/priorite`, { preserveScroll: true, onSuccess: () => { prioModal.value = false; prioForm.reset('reason'); } });

const assignee = ref(r.value.assignee?.id ?? '');
const assign = () => router.put(`/demandes/${r.value.number}/technicien`, { technician_id: assignee.value || null }, { preserveScroll: true });
const reanalyse = () => router.post(`/demandes/${r.value.number}/reanalyser`, {}, { preserveScroll: true });

// Messages
const msg = useForm({ body: '' });
const sendMsg = () => msg.post(`/demandes/${r.value.number}/messages`, { preserveScroll: true, onSuccess: () => msg.reset() });

const checkTone = { conform: 'success', non_conform: 'danger', not_done: 'neutral' };
</script>

<template>
    <AppLayout :title="`${r.number} · ${r.equipment?.name ?? 'Question'}`">
        <nav class="crumbs" aria-label="Fil d’Ariane">
            <Link href="/demandes">Demandes</Link><Icon name="chevronRight" :size="14" /><span>{{ r.number }}</span>
        </nav>

        <div class="page-head">
            <div>
                <div class="row" style="gap: 8px; margin-bottom: 8px; flex-wrap: wrap">
                    <PriorityTag :priority="r.priority" />
                    <Badge :tone="r.status.tone">{{ r.status.label }}</Badge>
                    <Badge tone="neutral">{{ r.type_label }}<template v-if="r.channel === 'qr'"> · via QR code</template></Badge>
                </div>
                <h1 class="h1">{{ r.number }} · {{ r.equipment?.name ?? 'Question' }}</h1>
                <p class="lead">{{ r.summary }}</p>
                <p class="subtitle">
                    <template v-if="r.equipment"><Link :href="`/equipements/${r.equipment.code}`">{{ r.equipment.name }} ({{ r.equipment.code }})</Link> · </template>
                    {{ r.organization.label }} · signalée {{ r.created_at_full?.toLowerCase() }} par {{ r.reporter }}
                </p>
            </div>
            <div v-if="staff && r.is_open" class="page-actions">
                <Link v-if="can['diagnosis.validate'] && r.equipment" :href="`/interventions/nouvelle?demande=${r.number}`" class="btn btn-primary"><Icon name="wrench" />Enregistrer une intervention</Link>
            </div>
        </div>

        <div class="grid-main">
            <!-- Colonne principale -->
            <div class="stack">
                <!-- Vue utilisateur : suivi -->
                <section v-if="!staff" class="card">
                    <div class="card-head"><h2 class="h2">Suivi de votre demande</h2></div>
                    <ol class="steps">
                        <li v-for="(s, i) in timeline" :key="i" :class="{ done: s.done, current: s.current }">
                            <span class="sdot"><Icon v-if="s.done" name="check" :size="12" /></span>
                            <div><p class="strong" style="margin: 0">{{ s.label }}</p><p v-if="s.at || s.note" class="xs muted" style="margin: 2px 0 0">{{ [s.at, s.note].filter(Boolean).join(' · ') }}</p></div>
                        </li>
                    </ol>
                    <div v-if="userAdvice.length && r.is_open" class="notice notice-info" style="margin-top: 8px; align-items: flex-start">
                        <Icon name="lightbulb" :size="18" />
                        <div><p class="strong" style="margin: 0 0 4px">En attendant le technicien</p><ul style="margin: 0; padding-left: 18px"><li v-for="(x, i) in userAdvice" :key="i">{{ x }}</li></ul></div>
                    </div>
                </section>

                <!-- Analyse du système expert (personnel technique) -->
                <section v-if="staff && a" class="card">
                    <div class="card-head">
                        <div>
                            <h2 class="h2">Analyse du système expert</h2>
                            <p class="xs muted" style="margin: 2px 0 0">{{ a.created_at }} · base de règles v{{ a.ruleset_version }} · {{ a.rules_evaluated }} règle(s) évaluée(s), {{ a.rules_applicable }} applicable(s)</p>
                        </div>
                        <button v-if="can['requests.manage'] && r.is_open" type="button" class="btn btn-ghost btn-sm" @click="reanalyse"><Icon name="refresh" :size="16" />Relancer</button>
                    </div>

                    <div v-if="!a.is_covered" class="notice notice-warning" style="align-items: flex-start">
                        <Icon name="alert" :size="18" />
                        <div>
                            <p class="strong" style="margin: 0">Cas non couvert par la base de connaissances</p>
                            <p class="small" style="margin: 4px 0 0">Aucune règle ne réunit assez de conditions pour proposer une hypothèse fiable. Le diagnostic revient au technicien ; sa conclusion pourra servir à créer une nouvelle règle.</p>
                        </div>
                    </div>

                    <div v-for="h in a.hypotheses" :key="h.id" class="hyp" :class="{ 'is-chosen': a.decision?.hypothesis_id === h.id }">
                        <div class="row" style="justify-content: space-between; gap: 12px; align-items: flex-start">
                            <div>
                                <p class="xs muted strong" style="margin: 0">HYPOTHÈSE {{ h.rank }}</p>
                                <p class="h3" style="margin: 2px 0 0">{{ h.title }}</p>
                            </div>
                            <div class="row" style="gap: 6px; flex-shrink: 0">
                                <Badge :tone="h.satisfied === h.total ? 'success' : 'info'">{{ h.satisfied }} condition{{ h.satisfied > 1 ? 's' : '' }} sur {{ h.total }}</Badge>
                                <Link :href="`/connaissances?rule=${h.rule_id}`" class="badge tone-neutral mono" style="text-decoration: none">{{ h.rule_code }} · {{ h.rule_version }}</Link>
                            </div>
                        </div>
                        <div class="small" style="margin: 10px 0 0; color: var(--ink-2)">
                            <strong>Pourquoi :</strong>
                            <ul class="plain" style="margin-top: 4px"><li v-for="(j, k) in [].concat(h.justification ?? [])" :key="k">{{ j }}</li></ul>
                        </div>
                        <div v-if="h.checks.length" class="checks">
                            <p class="xs muted strong" style="margin: 0 0 6px">VÉRIFICATIONS RECOMMANDÉES</p>
                            <div v-for="c in h.checks" :key="c.id" class="check">
                                <div style="min-width: 0">
                                    <p class="small" style="margin: 0">{{ c.label }}</p>
                                    <p v-if="c.reference" class="xs muted" style="margin: 2px 0 0">{{ c.reference }}</p>
                                </div>
                                <select v-if="canDecide" v-model="decision.checks[c.id]" class="select select-sm" :aria-label="`Résultat : ${c.label}`">
                                    <option value="">À faire</option>
                                    <option v-for="o in a.check_results" :key="o.value" :value="o.value">{{ o.label }}</option>
                                </select>
                                <Badge v-else-if="c.result" :tone="checkTone[c.result]">{{ a.check_results.find((o) => o.value === c.result)?.label }}</Badge>
                            </div>
                        </div>
                    </div>

                    <div v-if="a.history_notes.length || a.sources.length" class="grid-2" style="margin-top: 4px">
                        <div v-if="a.history_notes.length">
                            <p class="xs muted strong" style="margin: 0 0 6px">HISTORIQUE PRIS EN COMPTE</p>
                            <ul class="plain"><li v-for="(n, i) in a.history_notes" :key="i">{{ n }}</li></ul>
                        </div>
                        <div v-if="a.sources.length">
                            <p class="xs muted strong" style="margin: 0 0 6px">SOURCES DOCUMENTAIRES</p>
                            <ul class="plain">
                                <li v-for="(s, i) in a.sources" :key="i">
                                    <Link v-if="s.url" :href="s.url"><Icon name="file" :size="14" style="vertical-align: -2px" /> {{ s.label }}</Link>
                                    <span v-else>{{ s.label }}</span>
                                </li>
                            </ul>
                        </div>
                    </div>

                    <!-- Décision déjà prise -->
                    <div v-if="a.decision" class="notice notice-success" style="margin-top: 8px; align-items: flex-start">
                        <Icon name="check" :size="18" />
                        <div>
                            <p class="strong" style="margin: 0">Décision : {{ a.decision.label }}</p>
                            <p class="small" style="margin: 4px 0 0">
                                {{ a.decision.by }} · {{ a.decision.at }}
                                <template v-if="a.decision.other_cause"><br>Cause retenue : {{ a.decision.other_cause }}</template>
                                <template v-if="a.decision.comment"><br>{{ a.decision.comment }}</template>
                            </p>
                        </div>
                    </div>

                    <!-- Formulaire de décision -->
                    <form v-if="canDecide" class="decision" @submit.prevent="decide(false)">
                        <p class="h3" style="margin: 0">Votre décision</p>
                        <div class="seg" role="radiogroup" aria-label="Décision" style="flex-wrap: wrap">
                            <button v-for="d in a.decisions" :key="d.value" type="button" class="seg-item" :class="{ 'is-active': decision.decision === d.value }" :disabled="d.value === 'confirm' && !a.hypotheses.length" @click="decision.decision = d.value">{{ d.label }}</button>
                        </div>
                        <p class="xs muted" style="margin: 0">{{ decisionHelp[decision.decision] }}</p>

                        <Field v-if="decision.decision === 'confirm'" label="Hypothèse confirmée" for="hyp" :error="decision.errors.hypothesis_id">
                            <select id="hyp" v-model="decision.hypothesis_id" class="select">
                                <option v-for="h in a.hypotheses" :key="h.id" :value="h.id">{{ h.rank }}. {{ h.title }}</option>
                            </select>
                        </Field>
                        <Field v-if="decision.decision === 'correct'" label="Cause réelle" for="cause" :error="decision.errors.other_cause">
                            <input id="cause" v-model="decision.other_cause" class="input" placeholder="ex. Carte d’alimentation défectueuse">
                        </Field>
                        <Field :label="decision.decision === 'request_info' ? 'Question à transmettre' : 'Observations'" for="comment" :optional="!['request_info', 'reject'].includes(decision.decision)" :error="decision.errors.comment">
                            <textarea id="comment" v-model="decision.comment" class="textarea" rows="3" />
                        </Field>
                        <div class="row" style="gap: 10px; justify-content: flex-end; flex-wrap: wrap">
                            <button type="submit" class="btn btn-secondary" :disabled="decision.processing">{{ decision.decision === 'request_info' ? 'Envoyer la question' : 'Enregistrer la décision' }}</button>
                            <button v-if="decision.decision !== 'request_info' && r.equipment" type="button" class="btn btn-primary" :disabled="decision.processing" @click="decide(true)"><Icon name="wrench" />Enregistrer et intervenir</button>
                        </div>
                    </form>
                </section>

                <!-- Description -->
                <section class="card">
                    <div class="card-head"><h2 class="h2">Signalement</h2></div>
                    <p style="margin: 0 0 16px; white-space: pre-line">{{ r.description }}</p>
                    <dl class="dl">
                        <template v-if="r.symptoms.length"><dt>Symptômes</dt><dd><span v-for="s in r.symptoms" :key="s" class="badge tone-neutral" style="margin: 0 6px 4px 0">{{ s }}</span></dd></template>
                        <template v-if="r.error_code"><dt>Code affiché</dt><dd class="mono">{{ r.error_code }}</dd></template>
                        <template v-if="r.occurred_at"><dt>Apparu le</dt><dd>{{ r.occurred_at }}</dd></template>
                        <template v-if="r.circumstances"><dt>Circonstances</dt><dd>{{ r.circumstances }}</dd></template>
                        <template v-if="r.impact"><dt>Impact</dt><dd>{{ r.impact.label }} — {{ r.impact.description }}</dd></template>
                        <dt>Signalé par</dt><dd>{{ r.reporter }}<template v-if="r.reporter_phone"> · <a :href="`tel:${r.reporter_phone.replace(/\s/g, '')}`">{{ r.reporter_phone }}</a></template></dd>
                    </dl>
                    <template v-if="r.answers.length">
                        <p class="xs muted strong" style="margin: 16px 0 6px">RÉPONSES AUX QUESTIONS</p>
                        <dl class="dl"><template v-for="(x, i) in r.answers" :key="i"><dt>{{ x.question }}</dt><dd>{{ x.answer }}</dd></template></dl>
                    </template>
                    <template v-if="r.attachments.length">
                        <p class="xs muted strong" style="margin: 16px 0 6px">PIÈCES JOINTES</p>
                        <div class="atts">
                            <a v-for="f in r.attachments" :key="f.id" :href="f.url" target="_blank" rel="noopener" class="att">
                                <img v-if="f.is_image" :src="f.url" :alt="f.name">
                                <span v-else class="att-file"><Icon name="file" /></span>
                                <span class="xs">{{ f.name }}</span>
                            </a>
                        </div>
                    </template>
                </section>

                <!-- Échanges -->
                <section class="card">
                    <div class="card-head"><h2 class="h2">Échanges</h2></div>
                    <div v-if="messages.length" class="msgs">
                        <div v-for="(m, i) in messages" :key="i" class="msg-row" :class="{ staff: m.is_staff }">
                            <span class="avatar avatar-sm">{{ m.initials }}</span>
                            <div class="msg"><p class="xs muted" style="margin: 0 0 2px"><strong style="color: var(--ink)">{{ m.author }}</strong> · {{ m.when }}</p><p style="margin: 0; white-space: pre-line">{{ m.body }}</p></div>
                        </div>
                    </div>
                    <p v-else class="small muted">Aucun échange pour le moment.</p>
                    <form v-if="r.is_open" class="stack" style="gap: 10px; margin-top: 12px" @submit.prevent="sendMsg">
                        <label for="msg" class="sr-only">Message</label>
                        <textarea id="msg" v-model="msg.body" class="textarea" rows="2" :placeholder="staff ? 'Écrire à la personne qui a signalé…' : 'Ajouter une précision pour le technicien…'" />
                        <p v-if="msg.errors.body" class="error">{{ msg.errors.body }}</p>
                        <div class="row" style="justify-content: flex-end"><button type="submit" class="btn btn-secondary btn-sm" :disabled="msg.processing || !msg.body.trim()"><Icon name="send" :size="16" />Envoyer</button></div>
                    </form>
                </section>
            </div>

            <!-- Colonne latérale -->
            <div class="stack">
                <section v-if="can['requests.manage']" class="card">
                    <div class="card-head"><h2 class="h2">Traitement</h2></div>
                    <div class="stack" style="gap: 14px">
                        <div>
                            <p class="label" style="margin-bottom: 6px">Priorité</p>
                            <div class="row" style="justify-content: space-between">
                                <PriorityTag :priority="r.priority" />
                                <button v-if="r.is_open" type="button" class="link-btn" @click="prioModal = true">Modifier</button>
                            </div>
                            <p class="xs muted" style="margin: 6px 0 0">
                                <template v-if="r.priority_overridden">Modifiée manuellement (voir l’historique).</template>
                                <template v-else-if="r.priority_rule">Calculée par la règle {{ r.priority_rule.code }} : {{ r.priority_rule.title }}</template>
                                <template v-else>Aucune règle de priorité applicable : priorité normale.</template>
                            </p>
                        </div>
                        <Field label="Technicien" for="tech">
                            <div class="row" style="gap: 8px">
                                <select id="tech" v-model="assignee" class="select" :disabled="!r.is_open">
                                    <option value="">Non attribuée</option>
                                    <option v-for="t in technicians" :key="t.id" :value="t.id">{{ t.name }}</option>
                                </select>
                                <button v-if="r.is_open" type="button" class="btn btn-secondary" :disabled="assignee === (r.assignee?.id ?? '')" @click="assign">OK</button>
                            </div>
                        </Field>
                        <div v-if="r.allowed_statuses.length">
                            <p class="label" style="margin-bottom: 6px">Changer le statut</p>
                            <div class="row" style="gap: 8px; flex-wrap: wrap">
                                <button v-for="s in r.allowed_statuses" :key="s.value" type="button" class="btn btn-secondary btn-sm" :class="{ 'btn-danger-soft': s.value === 'cancelled' }" @click="openStatus(s.value)">{{ s.label }}</button>
                            </div>
                        </div>
                    </div>
                </section>

                <section v-if="staff" class="card">
                    <div class="card-head"><h2 class="h2">Suivi</h2></div>
                    <ol class="steps">
                        <li v-for="(s, i) in timeline" :key="i" :class="{ done: s.done, current: s.current }">
                            <span class="sdot"><Icon v-if="s.done" name="check" :size="12" /></span>
                            <div><p class="strong" style="margin: 0">{{ s.label }}</p><p v-if="s.at || s.note" class="xs muted" style="margin: 2px 0 0">{{ [s.at, s.note].filter(Boolean).join(' · ') }}</p></div>
                        </li>
                    </ol>
                </section>

                <section v-if="interventions.length" class="card">
                    <div class="card-head"><h2 class="h2">Interventions</h2></div>
                    <div v-for="(i, k) in interventions" :key="k" class="interv">
                        <div class="row" style="justify-content: space-between"><span class="strong small">{{ i.date }} · {{ i.technician }}</span><Badge :tone="i.result.tone">{{ i.result.label }}</Badge></div>
                        <p class="small" style="margin: 4px 0 0; color: var(--ink-2)">{{ i.operations }}</p>
                    </div>
                </section>

                <section v-if="r.equipment" class="card card-sm">
                    <p class="xs muted strong" style="margin: 0 0 6px">ÉQUIPEMENT</p>
                    <Link :href="`/equipements/${r.equipment.code}`" class="strong">{{ r.equipment.name }}</Link>
                    <p class="xs muted" style="margin: 2px 0 8px">{{ r.equipment.code }} · {{ r.equipment.category }}</p>
                    <div class="row" style="gap: 6px"><Badge :tone="r.equipment.status.tone" dot>{{ r.equipment.status.label }}</Badge><Badge :tone="r.equipment.criticality.tone">Criticité {{ r.equipment.criticality.label.toLowerCase() }}</Badge></div>
                </section>
            </div>
        </div>

        <Modal :show="statusModal" title="Changer le statut" @close="statusModal = false">
            <p class="small" style="margin: 0">Nouveau statut : <strong>{{ r.allowed_statuses.find((s) => s.value === statusForm.status)?.label }}</strong></p>
            <p v-if="statusForm.status === 'resolved'" class="notice notice-info small"><Icon name="info" :size="16" /><span>Pour garder la trace des opérations et des pièces, préférez « Enregistrer une intervention ».</span></p>
            <Field label="Commentaire" for="snote" optional :error="statusForm.errors.note || statusForm.errors.status">
                <textarea id="snote" v-model="statusForm.note" class="textarea" rows="2" />
            </Field>
            <template #footer>
                <button type="button" class="btn btn-secondary" @click="statusModal = false">Annuler</button>
                <button type="button" class="btn btn-primary" :disabled="statusForm.processing" @click="submitStatus">Confirmer</button>
            </template>
        </Modal>

        <Modal :show="prioModal" title="Modifier la priorité" @close="prioModal = false">
            <Field label="Priorité" for="prio" :error="prioForm.errors.priority">
                <select id="prio" v-model="prioForm.priority" class="select"><option v-for="p in priorities" :key="p.value" :value="p.value">{{ p.label }}</option></select>
            </Field>
            <Field label="Motif" for="reason" help="Obligatoire : la modification est tracée dans l’historique." :error="prioForm.errors.reason">
                <input id="reason" v-model="prioForm.reason" class="input">
            </Field>
            <template #footer>
                <button type="button" class="btn btn-secondary" @click="prioModal = false">Annuler</button>
                <button type="button" class="btn btn-primary" :disabled="prioForm.processing" @click="submitPrio">Enregistrer</button>
            </template>
        </Modal>
    </AppLayout>
</template>

<style scoped>
.lead { margin: 6px 0 0; font-size: 15px; color: var(--ink-2); max-width: 760px; }
.crumbs { display: flex; align-items: center; gap: 6px; font-size: 13px; color: var(--muted-2); margin-bottom: 14px; }
.crumbs a { color: var(--muted); text-decoration: none; }
.hyp { border: 1px solid var(--line); border-radius: 12px; padding: 16px; margin-bottom: 12px; }
.hyp.is-chosen { border-color: var(--success); box-shadow: 0 0 0 1px var(--success); }
.checks { margin-top: 12px; padding-top: 12px; border-top: 1px dashed var(--line); }
.check { display: flex; justify-content: space-between; align-items: center; gap: 12px; padding: 6px 0; }
.select-sm { width: auto; min-width: 140px; padding-top: 6px; padding-bottom: 6px; font-size: 13px; }
.plain { margin: 0; padding-left: 18px; font-size: 13px; color: var(--ink-2); display: flex; flex-direction: column; gap: 4px; }
.decision { display: flex; flex-direction: column; gap: 12px; margin-top: 16px; padding-top: 16px; border-top: 1px solid var(--line); }
.atts { display: flex; gap: 10px; flex-wrap: wrap; }
.att { display: flex; flex-direction: column; gap: 4px; width: 120px; text-decoration: none; color: var(--ink-2); }
.att img, .att-file { width: 120px; height: 90px; object-fit: cover; border-radius: 8px; border: 1px solid var(--line); display: flex; align-items: center; justify-content: center; background: var(--bg-soft); }
.msgs { display: flex; flex-direction: column; gap: 12px; }
.msg-row { display: flex; gap: 10px; align-items: flex-start; }
.msg { background: var(--bg-soft); border-radius: 10px; padding: 10px 12px; font-size: 14px; flex: 1; min-width: 0; }
.msg-row.staff .msg { background: var(--primary-soft); }
.steps { list-style: none; margin: 0; padding: 0; }
.steps li { position: relative; display: flex; gap: 12px; padding-bottom: 14px; }
.steps li:not(:last-child)::before { content: ''; position: absolute; left: 10px; top: 22px; bottom: 0; width: 2px; background: var(--line); }
.steps li.done:not(:last-child)::before { background: var(--primary); }
.sdot { width: 22px; height: 22px; border-radius: 50%; border: 2px solid var(--line); background: #fff; display: flex; align-items: center; justify-content: center; flex-shrink: 0; }
.steps li.done .sdot { background: var(--primary); border-color: var(--primary); color: #fff; }
.steps li.current .sdot { background: var(--warning); border-color: var(--warning); }
.steps li:not(.done) .strong { color: var(--muted-2); font-weight: 500; }
.interv { padding: 10px 0; border-bottom: 1px solid var(--line-2); }
.interv:last-child { border-bottom: 0; }
.btn-danger-soft { color: var(--danger); }
</style>
