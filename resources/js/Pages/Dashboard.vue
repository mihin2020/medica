<script setup>
import { computed, reactive, watch } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import Icon from '@/Components/Icon.vue';
import Badge from '@/Components/Badge.vue';
import PriorityTag from '@/Components/PriorityTag.vue';

const props = defineProps({
    filters: Object, periods: Array, organizations: Array, kpis: Object,
    priorityRequests: Array, statusCounts: Array, alerts: Array, expert: Object,
});

const f = reactive({ period: props.filters.period, organization: props.filters.organization ?? '' });
watch(f, () => router.get('/tableau-de-bord', { period: f.period, organization: f.organization || undefined }, { preserveState: true, preserveScroll: true }));

const statusColors = { new: '#98A2B3', analysing: '#53B1FD', awaiting_info: '#FDB022', assigned: '#0B6E99', in_progress: '#7A5AF8' };
const totalOpen = computed(() => props.statusCounts.reduce((s, c) => s + c.count, 0));
const pct = (n, total) => (total ? Math.round((n / total) * 100) : 0);
</script>

<template>
    <AppLayout title="Tableau de bord">
        <div class="page-head">
            <div>
                <h1 class="h1">Tableau de bord</h1>
                <p class="subtitle">Vue d’ensemble du parc et de l’activité de maintenance</p>
            </div>
            <div class="page-actions">
                <label class="sr-only" for="period">Période</label>
                <select id="period" v-model="f.period" class="select" style="width: auto">
                    <option v-for="p in periods" :key="p.value" :value="p.value">{{ p.label }}</option>
                </select>
                <label class="sr-only" for="org">Établissement</label>
                <select id="org" v-model="f.organization" class="select" style="width: auto">
                    <option value="">Tous les établissements</option>
                    <option v-for="o in organizations" :key="o.id" :value="o.id">{{ o.label }}</option>
                </select>
            </div>
        </div>

        <div class="grid-kpi" style="margin-bottom: 20px">
            <Link href="/equipements" class="card card-sm kpi-card">
                <div class="kpi-top"><p class="kpi-label">Équipements suivis</p><Icon name="monitor" class="kpi-icon" /></div>
                <p class="kpi-value">{{ kpis.equipment }}</p>
                <p class="kpi-note">{{ kpis.organizations }} établissement{{ kpis.organizations > 1 ? 's' : '' }}</p>
            </Link>
            <Link href="/demandes" class="card card-sm kpi-card">
                <div class="kpi-top"><p class="kpi-label">Demandes en cours</p><Icon name="inbox" class="kpi-icon" /></div>
                <p class="kpi-value">{{ kpis.open_requests }}</p>
                <p class="kpi-note" :class="{ 'is-danger': kpis.urgent_requests }">dont {{ kpis.urgent_requests }} urgente{{ kpis.urgent_requests > 1 ? 's' : '' }}</p>
            </Link>
            <Link href="/preventif" class="card card-sm kpi-card">
                <div class="kpi-top"><p class="kpi-label">Échéances préventives</p><Icon name="calendar" class="kpi-icon" /></div>
                <p class="kpi-value">{{ kpis.preventive_due }}</p>
                <p class="kpi-note"><span :class="{ 'is-danger': kpis.preventive_overdue }">{{ kpis.preventive_overdue }} en retard</span> · {{ kpis.preventive_soon }} sous {{ kpis.soon_days }} jours</p>
            </Link>
            <div class="card card-sm">
                <div class="kpi-top"><p class="kpi-label">Complétude de l’historique</p><Icon name="file" class="kpi-icon" /></div>
                <p class="kpi-value">{{ kpis.completeness === null ? '—' : kpis.completeness + ' %' }}</p>
                <p class="kpi-note" :class="kpis.completeness >= 80 ? 'is-success' : 'is-warning'">
                    Objectif ≥ 80 % {{ kpis.completeness >= 80 ? 'atteint' : 'non atteint' }}
                </p>
            </div>
            <div class="card card-sm">
                <div class="kpi-top"><p class="kpi-label">Délai moyen de signalement</p><Icon name="clock" class="kpi-icon" /></div>
                <p class="kpi-value">{{ kpis.report_delay ?? '—' }}</p>
                <p class="kpi-note">Entre apparition et signalement</p>
            </div>
            <div class="card card-sm">
                <div class="kpi-top"><p class="kpi-label">Délai moyen de résolution</p><Icon name="check" class="kpi-icon" /></div>
                <p class="kpi-value">{{ kpis.resolution_delay ?? '—' }}</p>
                <p class="kpi-note">Du signalement à la clôture</p>
            </div>
        </div>

        <div class="grid-main">
            <div class="stack">
                <section class="card">
                    <div class="card-head">
                        <h2 class="h2">Demandes prioritaires</h2>
                        <Link href="/demandes" class="btn btn-ghost">Voir toutes</Link>
                    </div>
                    <div v-if="priorityRequests.length" class="table-wrap">
                        <table class="table">
                            <thead><tr><th>Priorité</th><th>Demande</th><th>Équipement</th><th>Statut</th><th>Depuis</th></tr></thead>
                            <tbody>
                                <tr v-for="r in priorityRequests" :key="r.id" class="is-link" @click="router.visit(`/demandes/${r.number}`)">
                                    <td><PriorityTag :priority="r.priority" /></td>
                                    <td><Link :href="`/demandes/${r.number}`" class="cell-title" @click.stop>{{ r.number }}</Link></td>
                                    <td>
                                        <div class="strong">{{ r.equipment?.name ?? '—' }}</div>
                                        <div class="cell-sub">{{ r.organization.label }}</div>
                                    </td>
                                    <td><Badge :tone="r.status.tone">{{ r.status.label }}</Badge></td>
                                    <td class="muted">{{ r.since }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div v-else class="empty"><p class="h3">Aucune demande en cours</p><p class="small">Tout le parc fonctionne.</p></div>
                </section>

                <section class="card">
                    <div class="card-head"><h2 class="h2">État des demandes</h2></div>
                    <div class="bar">
                        <div
                            v-for="s in statusCounts.filter((s) => s.count)"
                            :key="s.value"
                            :style="{ flex: s.count, background: statusColors[s.value] }"
                            :title="`${s.label} : ${s.count}`"
                        />
                        <div v-if="!totalOpen" style="flex: 1; background: var(--line-2)" />
                    </div>
                    <div class="legend">
                        <Link v-for="s in statusCounts" :key="s.value" :href="`/demandes?tab=all&status=${s.value}`" class="legend-item">
                            <span class="swatch" :style="{ background: statusColors[s.value] }" />{{ s.label }}
                            <strong>{{ s.count }}</strong>
                        </Link>
                    </div>
                </section>
            </div>

            <div class="stack">
                <section class="card" style="padding: 20px 24px 12px">
                    <div class="card-head">
                        <h2 class="h2">Alertes en cours</h2>
                        <Badge :tone="alerts.length ? 'danger' : 'success'">{{ alerts.length }}</Badge>
                    </div>
                    <ul v-if="alerts.length" class="alerts">
                        <li v-for="(a, i) in alerts" :key="i">
                            <Link :href="a.url" class="alert-row">
                                <span class="alert-icon" :class="`tone-${a.tone}`"><Icon :name="a.tone === 'danger' ? 'alert' : 'clock'" :size="16" /></span>
                                <div style="min-width: 0">
                                    <p class="alert-title">{{ a.title }}</p>
                                    <p class="alert-body">{{ a.body }}</p>
                                </div>
                            </Link>
                        </li>
                    </ul>
                    <p v-else class="muted small" style="padding-bottom: 12px">Aucune alerte en cours.</p>
                </section>

                <section class="card">
                    <div class="card-head"><h2 class="h2">Activité du système expert</h2></div>
                    <div class="stack" style="gap: 16px">
                        <div class="meter">
                            <div class="meter-top"><span>Analyses réalisées</span><strong>{{ expert.analyses }}</strong></div>
                            <div class="meter-track"><div :style="{ width: expert.analyses ? '100%' : '0', background: 'var(--primary)' }" /></div>
                        </div>
                        <div class="meter">
                            <div class="meter-top"><span>Hypothèses confirmées par le technicien</span><strong>{{ expert.confirmed }}</strong></div>
                            <div class="meter-track"><div :style="{ width: pct(expert.confirmed, expert.analyses) + '%', background: '#12B76A' }" /></div>
                        </div>
                        <div class="meter">
                            <div class="meter-top"><span>Cas non couverts (sans hypothèse)</span><strong>{{ expert.not_covered }}</strong></div>
                            <div class="meter-track"><div :style="{ width: pct(expert.not_covered, expert.analyses) + '%', background: '#F79009' }" /></div>
                        </div>
                    </div>
                    <p class="xs muted" style="margin: 16px 0 0">
                        Concordance hypothèse / décision du technicien :
                        <strong style="color: var(--ink)">{{ expert.concordance === null ? '—' : expert.concordance + ' %' }}</strong>
                    </p>
                </section>
            </div>
        </div>
    </AppLayout>
</template>

<style scoped>
.kpi-card { text-decoration: none; color: inherit; }
.kpi-card:hover { border-color: var(--field); color: inherit; }
.kpi-top { display: flex; justify-content: space-between; align-items: flex-start; gap: 8px; }
.kpi-icon { color: var(--primary); }
.is-danger { color: var(--danger) !important; }
.is-success { color: var(--success) !important; }
.is-warning { color: var(--warning) !important; }
.bar { display: flex; height: 14px; border-radius: 999px; overflow: hidden; gap: 2px; margin-bottom: 18px; }
.legend { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 10px 32px; }
.legend-item { display: flex; align-items: center; gap: 8px; font-size: 13px; color: var(--muted); text-decoration: none; }
.legend-item strong { color: var(--ink); margin-left: auto; }
.swatch { width: 10px; height: 10px; border-radius: 3px; }
.alerts { list-style: none; margin: 0; padding: 0; }
.alerts li { border-bottom: 1px solid var(--line-2); }
.alerts li:last-child { border-bottom: 0; }
.alert-row { display: flex; gap: 12px; align-items: flex-start; padding: 12px 0; text-decoration: none; color: inherit; }
.alert-icon { width: 32px; height: 32px; border-radius: 8px; display: flex; align-items: center; justify-content: center; flex-shrink: 0; }
.alert-title { margin: 0; font-size: 14px; font-weight: 600; color: var(--ink); }
.alert-body { margin: 2px 0 0; font-size: 13px; color: var(--muted-2); }
.meter { display: flex; flex-direction: column; gap: 6px; }
.meter-top { display: flex; justify-content: space-between; font-size: 13px; color: var(--muted); gap: 12px; }
.meter-top strong { color: var(--ink); }
.meter-track { height: 8px; background: var(--line-2); border-radius: 999px; overflow: hidden; }
.meter-track > div { height: 100%; border-radius: 999px; }
</style>
