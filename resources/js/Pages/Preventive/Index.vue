<script setup>
import { computed, nextTick, reactive, ref, watch } from 'vue';
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import Icon from '@/Components/Icon.vue';
import Badge from '@/Components/Badge.vue';
import Modal from '@/Components/Modal.vue';
import Field from '@/Components/Field.vue';
import Pagination from '@/Components/Pagination.vue';

const props = defineProps({
    plans: Object, overdue: Array, calendar: Object, alerts: Object, filters: Object, organizations: Array,
    equipmentOptions: Array, periodicities: Array, canRecord: Boolean,
});
const can = usePage().props.auth.can;
const f = reactive({ range: props.filters.range, organization: props.filters.organization ?? '', month: props.filters.month, day: props.filters.day ?? '' });
const query = () => Object.fromEntries(Object.entries(f).filter(([, v]) => v));
const go = () => router.get('/preventif', query(), { preserveState: true, preserveScroll: true, replace: true });
watch(() => [f.range, f.organization], () => { f.day = ''; go(); });
const month = (m) => { f.month = m; go(); };
const exportUrl = computed(() => '/preventif/export?' + new URLSearchParams(query()).toString());

// Calendrier : un clic sur un jour filtre le tableau sur ses échéances.
const iso = (d) => `${props.calendar.month}-${String(d).padStart(2, '0')}`;
const selectDay = (d) => {
    if (!props.calendar.events[d]) return;
    f.day = f.day === iso(d) ? '' : iso(d);
    go();
};
const clearDay = () => { f.day = ''; go(); };
const dayLabel = computed(() => (f.day ? f.day.split('-').reverse().join('/') : ''));
const worst = (events) => (events.some((e) => e.state === 'overdue') ? 'overdue' : events.some((e) => e.state === 'soon') ? 'soon' : 'planned');
const monthTotal = computed(() => Object.values(props.calendar.events).reduce((n, list) => n + list.length, 0));

const weekdays = ['Lun', 'Mar', 'Mer', 'Jeu', 'Ven', 'Sam', 'Dim'];
const cells = computed(() => {
    const c = props.calendar;
    const out = Array.from({ length: c.first_weekday - 1 }, () => null);
    for (let d = 1; d <= c.days; d++) out.push(d);
    while (out.length % 7) out.push(null);
    return out;
});

// Plan : création / modification
const planModal = ref(false);
const editing = ref(null);
const plan = useForm({ equipment_id: '', operation: '', periodicity_months: 6, last_done_at: '', next_due_at: '', reference: '', is_active: true });
const toIso = (fr) => (fr ? fr.split('/').reverse().join('-') : '');
let filling = false;
const openPlan = (p = null) => {
    filling = true;
    nextTick(() => (filling = false));
    editing.value = p;
    plan.clearErrors();
    if (p) {
        Object.assign(plan, { operation: p.operation, periodicity_months: p.periodicity_months, last_done_at: toIso(p.last_done_at), next_due_at: p.next_due_iso, reference: p.reference ?? '', is_active: true });
    } else {
        plan.reset();
    }
    planModal.value = true;
};
const savePlan = () => {
    const opts = { preserveScroll: true, onSuccess: () => (planModal.value = false) };
    plan.transform((d) => ({ ...d, last_done_at: d.last_done_at || null, reference: d.reference || null }));
    editing.value ? plan.put(`/preventif/${editing.value.id}`, opts) : plan.post('/preventif', opts);
};
const deactivate = () => {
    if (confirm('Désactiver ce plan ? Il ne générera plus d’échéances ni d’alertes.')) {
        router.put(`/preventif/${editing.value.id}`, { operation: editing.value.operation, periodicity_months: editing.value.periodicity_months, next_due_at: editing.value.next_due_iso, is_active: false }, { preserveScroll: true, onSuccess: () => (planModal.value = false) });
    }
};
// Calcul automatique de la prochaine échéance à partir de la dernière réalisation
watch(() => [plan.last_done_at, plan.periodicity_months], ([last, months]) => {
    if (filling || !last) return;
    const d = new Date(`${last}T00:00:00`);
    d.setMonth(d.getMonth() + Number(months));
    plan.next_due_at = d.toISOString().slice(0, 10);
});

// Règles d'alerte
const alertModal = ref(false);
const alertForm = useForm({ ...props.alerts });
const saveAlerts = () => alertForm.put('/preventif-alertes', { preserveScroll: true, onSuccess: () => (alertModal.value = false) });
</script>

<template>
    <AppLayout title="Maintenance préventive">
        <div class="page-head">
            <div>
                <h1 class="h1">Maintenance préventive</h1>
                <p class="subtitle">Échéances planifiées et alertes automatiques</p>
            </div>
            <div class="page-actions">
                <button v-if="can['preventive.manage']" type="button" class="btn btn-secondary" @click="alertModal = true"><Icon name="bell" />Règles d’alerte</button>
                <button v-if="can['preventive.manage']" type="button" class="btn btn-primary" @click="openPlan()"><Icon name="plus" />Ajouter un plan</button>
            </div>
        </div>

        <div v-if="overdue.length" class="notice notice-danger" style="margin-bottom: 20px; align-items: flex-start">
            <Icon name="alert" :size="18" />
            <div>
                <p class="strong" style="margin: 0">{{ overdue.length }} maintenance{{ overdue.length > 1 ? 's' : '' }} en retard</p>
                <p class="small" style="margin: 2px 0 0">{{ overdue.map((o) => `${o.equipment}, prévue le ${o.date}`).join(' · ') }}</p>
            </div>
        </div>

        <div class="grid-main">
            <section class="card card-flush">
                <div class="card-head" style="padding: 20px 24px 0; flex-wrap: wrap; gap: 12px">
                    <h2 class="h2">Échéances</h2>
                    <div class="row" style="gap: 8px; flex-wrap: wrap">
                        <div class="seg">
                            <button v-for="r in [['30', '30 jours'], ['90', '90 jours'], ['all', 'Toutes']]" :key="r[0]" type="button" class="seg-item" :class="{ 'is-active': f.range === r[0] }" @click="f.range = r[0]">{{ r[1] }}</button>
                        </div>
                        <select v-if="organizations.length" v-model="f.organization" class="select" style="width: auto" aria-label="Établissement">
                            <option value="">Tous les sites</option>
                            <option v-for="o in organizations" :key="o.id" :value="o.id">{{ o.label }}</option>
                        </select>
                        <a :href="exportUrl" class="btn btn-secondary btn-sm"><Icon name="sheet" :size="16" />Excel</a>
                    </div>
                </div>
                <div v-if="f.day" class="day-filter">
                    <span class="chip is-selected"><Icon name="calendar" :size="14" />Échéances du {{ dayLabel }}<button type="button" class="chip-x" aria-label="Retirer le filtre de date" @click="clearDay"><Icon name="x" :size="14" /></button></span>
                </div>
                <div class="table-wrap" style="border: 0; border-radius: 0; margin-top: 12px">
                    <table class="table">
                        <thead><tr><th>Équipement</th><th>Opération</th><th>Périodicité</th><th>Échéance</th><th>État</th><th /></tr></thead>
                        <tbody>
                            <tr v-for="p in plans.data" :key="p.id">
                                <td><Link :href="`/equipements/${p.equipment.code}#preventive`" class="cell-title">{{ p.equipment.name }}</Link><div class="cell-sub">{{ p.equipment.code }} · {{ p.equipment.organization }}</div></td>
                                <td>{{ p.operation }}<div v-if="p.reference" class="cell-sub">{{ p.reference }}</div></td>
                                <td>{{ p.periodicity }}</td>
                                <td>{{ p.next_due_at }}</td>
                                <td><Badge :tone="p.tone">{{ p.state_label }}</Badge></td>
                                <td style="white-space: nowrap; text-align: right">
                                    <Link v-if="canRecord" :href="`/interventions/nouvelle?plan=${p.id}`" class="btn btn-secondary btn-sm">Enregistrer</Link>
                                    <button v-if="can['preventive.manage']" type="button" class="btn btn-ghost btn-sm btn-icon" aria-label="Modifier le plan" @click="openPlan(p)"><Icon name="edit" :size="16" /></button>
                                </td>
                            </tr>
                            <tr v-if="!plans.data.length"><td colspan="6"><div class="empty"><p class="h3">Aucune échéance</p><p class="small">{{ f.day ? 'Rien de prévu ce jour-là.' : 'Rien de prévu sur cette période.' }}</p></div></td></tr>
                        </tbody>
                    </table>
                    <Pagination :paginator="plans" noun="échéances" />
                </div>
            </section>

            <section class="card cal-card">
                <div class="card-head cal-head">
                    <button type="button" class="btn btn-ghost btn-icon" aria-label="Mois précédent" @click="month(calendar.prev)"><Icon name="chevronLeft" /></button>
                    <div style="text-align: center">
                        <h2 class="h2" style="margin: 0">{{ calendar.label }}</h2>
                        <p class="xs muted" style="margin: 2px 0 0">{{ monthTotal }} échéance{{ monthTotal > 1 ? 's' : '' }} ce mois-ci</p>
                    </div>
                    <button type="button" class="btn btn-ghost btn-icon" aria-label="Mois suivant" @click="month(calendar.next)"><Icon name="chevronRight" /></button>
                </div>
                <div class="cal" role="grid" :aria-label="calendar.label">
                    <div v-for="w in weekdays" :key="w" class="cal-wd" role="columnheader">{{ w }}</div>
                    <template v-for="(d, i) in cells" :key="i">
                        <div v-if="!d" class="cal-day empty" aria-hidden="true" />
                        <button
                            v-else
                            type="button"
                            class="cal-day"
                            :class="{ today: d === calendar.today, 'has-ev': calendar.events[d], selected: f.day === iso(d), [`ev-${calendar.events[d] ? worst(calendar.events[d]) : ''}`]: calendar.events[d] }"
                            :disabled="!calendar.events[d]"
                            :title="calendar.events[d] ? calendar.events[d].map((e) => `${e.code} · ${e.name}`).join('\n') : ''"
                            :aria-label="calendar.events[d] ? `${d} : ${calendar.events[d].length} échéance(s)` : `${d}`"
                            @click="selectDay(d)"
                        >
                            <span class="cal-num">{{ d }}</span>
                            <span v-if="calendar.events[d]" class="cal-count">{{ calendar.events[d].length }}</span>
                        </button>
                    </template>
                </div>
                <div class="row" style="gap: 14px; margin-top: 14px; flex-wrap: wrap; justify-content: space-between">
                    <div class="row" style="gap: 14px; flex-wrap: wrap">
                        <span class="leg"><span class="dot ev-overdue" />En retard</span>
                        <span class="leg"><span class="dot ev-soon" />Bientôt</span>
                        <span class="leg"><span class="dot ev-planned" />Planifiée</span>
                    </div>
                    <button v-if="calendar.month !== calendar.current" type="button" class="btn btn-ghost btn-sm" @click="month(calendar.current)">Aujourd’hui</button>
                </div>
                <p class="xs muted" style="margin: 10px 0 0">Cliquez sur un jour pour afficher ses échéances dans le tableau.</p>
                <p class="xs muted" style="margin: 14px 0 0">
                    Alertes : {{ alerts.before_days }} jours avant l’échéance<template v-if="alerts.on_due_day">, le jour J</template><template v-if="alerts.daily_overdue">, puis chaque jour en cas de retard</template>.
                </p>
            </section>
        </div>

        <Modal :show="planModal" :title="editing ? 'Modifier le plan préventif' : 'Ajouter un plan préventif'" @close="planModal = false">
            <form id="planform" class="stack" style="gap: 14px" @submit.prevent="savePlan">
                <Field v-if="!editing" label="Équipement" for="peq" :error="plan.errors.equipment_id">
                    <select id="peq" v-model="plan.equipment_id" class="select" required><option value="" disabled>Choisir…</option><option v-for="e in equipmentOptions" :key="e.id" :value="e.id">{{ e.label }}</option></select>
                </Field>
                <p v-else class="small" style="margin: 0"><strong>{{ editing.equipment.name }}</strong> · {{ editing.equipment.code }}</p>
                <Field label="Opération" for="pop" :error="plan.errors.operation"><input id="pop" v-model="plan.operation" class="input" placeholder="ex. Maintenance préventive semestrielle" required></Field>
                <div class="grid-2">
                    <Field label="Périodicité" for="pper" :error="plan.errors.periodicity_months">
                        <select id="pper" v-model.number="plan.periodicity_months" class="select"><option v-for="p in periodicities" :key="p.value" :value="Number(p.value)">{{ p.label }}</option></select>
                    </Field>
                    <Field label="Référence" for="pref" optional :error="plan.errors.reference"><input id="pref" v-model="plan.reference" class="input" placeholder="ex. Manuel de service §8"></Field>
                    <Field label="Dernière réalisation" for="plast" optional :error="plan.errors.last_done_at"><input id="plast" v-model="plan.last_done_at" type="date" class="input"></Field>
                    <Field label="Prochaine échéance" for="pnext" :error="plan.errors.next_due_at" help="Calculée depuis la dernière réalisation ; modifiable."><input id="pnext" v-model="plan.next_due_at" type="date" class="input" required></Field>
                </div>
            </form>
            <template #footer>
                <button v-if="editing" type="button" class="btn btn-ghost" style="margin-right: auto; color: var(--danger)" @click="deactivate">Désactiver</button>
                <button type="button" class="btn btn-secondary" @click="planModal = false">Annuler</button>
                <button type="submit" form="planform" class="btn btn-primary" :disabled="plan.processing">Enregistrer</button>
            </template>
        </Modal>

        <Modal :show="alertModal" title="Règles d’alerte préventive" @close="alertModal = false">
            <p class="small muted" style="margin: 0">Les alertes sont envoyées au technicien et au responsable selon les canaux définis dans l’administration.</p>
            <Field label="Prévenir avant l’échéance (jours)" for="abefore" :error="alertForm.errors.before_days">
                <input id="abefore" v-model.number="alertForm.before_days" type="number" min="1" max="90" class="input" style="max-width: 140px">
            </Field>
            <label class="row" style="gap: 8px; cursor: pointer"><input v-model="alertForm.on_due_day" type="checkbox" class="checkbox"><span class="small">Alerte le jour de l’échéance</span></label>
            <label class="row" style="gap: 8px; cursor: pointer"><input v-model="alertForm.daily_overdue" type="checkbox" class="checkbox"><span class="small">Rappel quotidien tant que la maintenance est en retard</span></label>
            <template #footer>
                <button type="button" class="btn btn-secondary" @click="alertModal = false">Annuler</button>
                <button type="button" class="btn btn-primary" :disabled="alertForm.processing" @click="saveAlerts">Enregistrer</button>
            </template>
        </Modal>
    </AppLayout>
</template>

<style scoped>
.day-filter { padding: 12px 24px 0; }
.chip-x { border: 0; background: none; padding: 0; margin-left: 4px; display: inline-flex; color: inherit; cursor: pointer; }
.cal-head { justify-content: space-between; }
.cal { display: grid; grid-template-columns: repeat(7, 1fr); gap: 4px; }
.cal-wd { font-size: 11px; color: var(--muted-2); text-align: center; padding-bottom: 4px; font-weight: 600; }
.cal-day { position: relative; min-height: 46px; border-radius: 8px; background: var(--bg-soft); border: 1px solid transparent; padding: 4px 6px; display: flex; flex-direction: column; align-items: flex-start; justify-content: space-between; font: inherit; text-align: left; cursor: default; }
.cal-day.empty { background: transparent; }
.cal-day:disabled { color: inherit; }
.cal-day.today { border-color: var(--primary); }
.cal-day.today .cal-num { color: var(--primary); font-weight: 700; }
.cal-day.has-ev { cursor: pointer; }
.cal-day.has-ev:hover { border-color: var(--field); background: var(--white); }
.cal-day.selected { background: var(--primary-soft); border-color: var(--primary); }
.cal-num { font-size: 12px; color: var(--muted); }
.cal-count { align-self: flex-end; min-width: 20px; height: 20px; padding: 0 6px; border-radius: 10px; font-size: 11px; font-weight: 700; color: #fff; display: inline-flex; align-items: center; justify-content: center; }
.cal-day.ev-overdue .cal-count { background: var(--danger-strong); }
.cal-day.ev-soon .cal-count { background: #DC6803; }
.cal-day.ev-planned .cal-count { background: var(--primary); }
.dot { width: 10px; height: 10px; border-radius: 50%; display: inline-block; }
.dot.ev-overdue { background: var(--danger-strong); }
.dot.ev-soon { background: #DC6803; }
.dot.ev-planned { background: var(--primary); }
.leg { display: inline-flex; align-items: center; gap: 6px; font-size: 12px; color: var(--muted); }
</style>
