<script setup>
import { router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import Icon from '@/Components/Icon.vue';

const props = defineProps({ groups: Array, unread: Number, channels: Array, canEditChannels: Boolean });
const readAll = () => router.post('/notifications/tout-lire', {}, { preserveScroll: true });
const iconFor = {
    new_report: 'inbox', urgent_request: 'alert', not_covered: 'help', status_change: 'refresh', technician_reply: 'message',
    reporter_reply: 'message', preventive_due: 'calendar', recurring_failure: 'activity', low_stock: 'box',
};
const channelLabel = { platform: 'Plateforme', email: 'E-mail', sms: 'SMS' };
const form = useForm({ channels: props.channels.map((c) => ({ ...c })) });
const save = () => form.put('/notifications/canaux', { preserveScroll: true });
</script>

<template>
    <AppLayout title="Notifications">
        <div class="page-head">
            <div>
                <h1 class="h1">Notifications</h1>
                <p class="subtitle">{{ unread ? `${unread} non lue${unread > 1 ? 's' : ''}` : 'Tout est lu' }}</p>
            </div>
            <div class="page-actions">
                <button type="button" class="btn btn-secondary" :disabled="!unread" @click="readAll"><Icon name="check" />Tout marquer comme lu</button>
            </div>
        </div>

        <div class="grid-main">
            <div class="stack">
                <section v-for="g in groups" :key="g.label" class="card card-flush">
                    <p class="group-label">{{ g.label }}</p>
                    <a v-for="n in g.items" :key="n.id" :href="`/notifications/${n.id}/ouvrir`" class="notif" :class="{ unread: n.unread }" @click.prevent="router.visit(`/notifications/${n.id}/ouvrir`)">
                        <span class="n-icon" :class="`tone-${n.tone}`"><Icon :name="iconFor[n.event] ?? 'bell'" :size="16" /></span>
                        <div style="min-width: 0; flex: 1">
                            <p class="n-title">{{ n.title }}</p>
                            <p class="n-body">{{ n.body }}</p>
                            <p class="xs muted" style="margin: 4px 0 0">{{ n.when }}<template v-if="n.channels.length"> · {{ n.channels.map((c) => channelLabel[c] ?? c).join(', ') }}</template></p>
                        </div>
                        <span v-if="n.unread" class="n-dot" aria-label="Non lue" />
                    </a>
                </section>
                <div v-if="!groups.length" class="card empty"><p class="h3">Aucune notification</p></div>
            </div>

            <section class="card">
                <div class="card-head"><h2 class="h2">Canaux par événement</h2></div>
                <table class="table">
                    <thead><tr><th>Événement</th><th title="Plateforme">Plat.</th><th>E-mail</th><th>SMS</th></tr></thead>
                    <tbody>
                        <tr v-for="c in form.channels" :key="c.id">
                            <td class="small">{{ c.label }}</td>
                            <td v-for="k in ['platform', 'email', 'sms']" :key="k" style="text-align: center">
                                <input v-if="canEditChannels" v-model="c[k]" type="checkbox" class="checkbox" :aria-label="`${c.label} : ${channelLabel[k]}`">
                                <Icon v-else-if="c[k]" name="check" :size="16" style="color: var(--success)" />
                                <span v-else class="muted">—</span>
                            </td>
                        </tr>
                    </tbody>
                </table>
                <div v-if="canEditChannels" class="row" style="justify-content: flex-end; margin-top: 12px"><button type="button" class="btn btn-primary btn-sm" :disabled="form.processing || !form.isDirty" @click="save">Enregistrer</button></div>
                <p v-else class="xs muted" style="margin: 12px 0 0">Les canaux sont définis par l’administrateur.</p>
            </section>
        </div>
    </AppLayout>
</template>

<style scoped>
.group-label { margin: 0; padding: 14px 20px 6px; font-size: 12px; font-weight: 700; color: var(--muted-2); text-transform: uppercase; letter-spacing: .05em; }
.notif { display: flex; gap: 12px; align-items: flex-start; padding: 14px 20px; border-top: 1px solid var(--line-2); text-decoration: none; color: inherit; }
.notif:hover { background: var(--bg-soft); }
.notif.unread { background: #F5FAFC; }
.n-icon { width: 32px; height: 32px; border-radius: 8px; display: flex; align-items: center; justify-content: center; flex-shrink: 0; }
.n-title { margin: 0; font-size: 14px; font-weight: 600; color: var(--ink); }
.n-body { margin: 2px 0 0; font-size: 13px; color: var(--muted); }
.n-dot { width: 8px; height: 8px; border-radius: 50%; background: var(--primary); margin-top: 6px; flex-shrink: 0; }
</style>
