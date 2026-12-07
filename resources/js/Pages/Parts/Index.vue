<script setup>
import { ref } from 'vue';
import { useForm, usePage } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import Icon from '@/Components/Icon.vue';
import Badge from '@/Components/Badge.vue';
import Modal from '@/Components/Modal.vue';
import Field from '@/Components/Field.vue';

const props = defineProps({ parts: Array, stats: Object, equipmentOptions: Array });
const can = usePage().props.auth.can;
const stateBadge = { ok: ['success', 'Suffisant'], low: ['warning', 'Stock bas'], out: ['danger', 'Rupture'] };
const open = ref(null);

const partModal = ref(false);
const editing = ref(null);
const part = useForm({ reference: '', name: '', quantity: 0, min_threshold: 1, equipment_ids: [] });
const openPart = (p = null) => {
    editing.value = p;
    part.clearErrors();
    if (p) Object.assign(part, { reference: p.reference ?? '', name: p.name, quantity: p.quantity, min_threshold: p.min_threshold, equipment_ids: [...p.equipment_ids] });
    else part.reset();
    partModal.value = true;
};
const savePart = () => {
    const opts = { preserveScroll: true, onSuccess: () => (partModal.value = false) };
    part.transform((d) => ({ ...d, reference: d.reference || null }));
    editing.value ? part.put(`/pieces/${editing.value.id}`, opts) : part.post('/pieces', opts);
};

const mvModal = ref(false);
const mvPart = ref(null);
const mv = useForm({ direction: 'in', quantity: 1, reason: '' });
const openMv = (p, direction) => { mvPart.value = p; mv.reset(); mv.clearErrors(); mv.direction = direction; mv.reason = direction === 'in' ? 'Réapprovisionnement' : ''; mvModal.value = true; };
const saveMv = () => mv.post(`/pieces/${mvPart.value.id}/mouvements`, { preserveScroll: true, onSuccess: () => (mvModal.value = false) });
</script>

<template>
    <AppLayout title="Pièces de rechange">
        <div class="page-head">
            <div>
                <h1 class="h1">Pièces de rechange</h1>
                <p class="subtitle">Stock, seuils d’alerte et mouvements tracés</p>
            </div>
            <div class="page-actions">
                <button v-if="can['parts.manage']" type="button" class="btn btn-primary" @click="openPart()"><Icon name="plus" />Ajouter une pièce</button>
            </div>
        </div>

        <div class="stats">
            <div class="card card-sm stat"><span class="stat-label">Références suivies</span><span class="stat-value">{{ stats.total }}</span></div>
            <div class="card card-sm stat"><span class="stat-label">Sous le seuil</span><span class="stat-value" :style="{ color: stats.low ? 'var(--warning)' : null }">{{ stats.low }}</span></div>
            <div class="card card-sm stat"><span class="stat-label">En rupture</span><span class="stat-value" :style="{ color: stats.out ? 'var(--danger)' : null }">{{ stats.out }}</span><span v-if="stats.out_names" class="xs muted">{{ stats.out_names }}</span></div>
        </div>

        <div class="table-wrap">
            <table class="table" style="min-width: 820px">
                <thead><tr><th>Référence</th><th>Désignation</th><th>Équipements</th><th>Disponible</th><th>Seuil</th><th>État</th><th /></tr></thead>
                <tbody>
                    <template v-for="p in parts" :key="p.id">
                        <tr class="is-link" @click="open = open === p.id ? null : p.id">
                            <td class="mono">{{ p.reference ?? '—' }}</td>
                            <td class="strong">{{ p.name }}</td>
                            <td class="small">{{ p.equipment || '—' }}</td>
                            <td class="strong">{{ p.quantity }}</td>
                            <td>{{ p.min_threshold }}</td>
                            <td><Badge :tone="stateBadge[p.state][0]">{{ stateBadge[p.state][1] }}</Badge></td>
                            <td style="white-space: nowrap; text-align: right" @click.stop>
                                <template v-if="can['parts.manage']">
                                    <button type="button" class="btn btn-secondary btn-sm" @click="openMv(p, 'in')">Entrée</button>
                                    <button type="button" class="btn btn-ghost btn-sm" :disabled="!p.quantity" @click="openMv(p, 'out')">Sortie</button>
                                    <button type="button" class="btn btn-ghost btn-sm btn-icon" aria-label="Modifier" @click="openPart(p)"><Icon name="edit" :size="16" /></button>
                                </template>
                            </td>
                        </tr>
                        <tr v-if="open === p.id" class="mv-row">
                            <td colspan="7">
                                <p class="xs muted strong" style="margin: 0 0 6px">DERNIERS MOUVEMENTS</p>
                                <ul v-if="p.movements.length" class="mvs">
                                    <li v-for="(m, i) in p.movements" :key="i"><strong :style="{ color: m.quantity > 0 ? 'var(--success)' : 'var(--danger)' }">{{ m.quantity > 0 ? '+' : '' }}{{ m.quantity }}</strong> · {{ m.reason }} · <span class="muted">{{ m.user ?? '—' }}, {{ m.when }}</span></li>
                                </ul>
                                <p v-else class="small muted" style="margin: 0">Aucun mouvement.</p>
                            </td>
                        </tr>
                    </template>
                    <tr v-if="!parts.length"><td colspan="7"><div class="empty"><p class="h3">Aucune pièce</p></div></td></tr>
                </tbody>
            </table>
        </div>
        <p class="xs muted" style="margin-top: 12px">Les pièces utilisées lors d’une intervention sont déduites automatiquement du stock. Une alerte est envoyée quand le seuil est franchi.</p>

        <Modal :show="partModal" :title="editing ? 'Modifier la pièce' : 'Ajouter une pièce'" @close="partModal = false">
            <form id="partform" class="stack" style="gap: 14px" @submit.prevent="savePart">
                <div class="grid-2">
                    <Field label="Désignation" for="pname" :error="part.errors.name"><input id="pname" v-model="part.name" class="input" required></Field>
                    <Field label="Référence" for="pref" optional :error="part.errors.reference"><input id="pref" v-model="part.reference" class="input"></Field>
                    <Field v-if="!editing" label="Quantité disponible" for="pqty" :error="part.errors.quantity"><input id="pqty" v-model.number="part.quantity" type="number" min="0" class="input"></Field>
                    <Field label="Seuil minimal" for="pmin" :error="part.errors.min_threshold" help="Alerte quand le stock passe en dessous."><input id="pmin" v-model.number="part.min_threshold" type="number" min="0" class="input"></Field>
                </div>
                <p v-if="editing" class="xs muted" style="margin: 0">La quantité se modifie par une entrée ou une sortie de stock, pour garder la traçabilité.</p>
                <Field label="Équipements compatibles" for="peqs" optional help="Ctrl ou Maj pour en choisir plusieurs.">
                    <select id="peqs" v-model="part.equipment_ids" class="select" multiple size="6"><option v-for="e in equipmentOptions" :key="e.id" :value="e.id">{{ e.label }}</option></select>
                </Field>
            </form>
            <template #footer>
                <button type="button" class="btn btn-secondary" @click="partModal = false">Annuler</button>
                <button type="submit" form="partform" class="btn btn-primary" :disabled="part.processing">Enregistrer</button>
            </template>
        </Modal>

        <Modal :show="mvModal" :title="mv.direction === 'in' ? 'Entrée en stock' : 'Sortie de stock'" @close="mvModal = false">
            <p v-if="mvPart" class="small" style="margin: 0"><strong>{{ mvPart.name }}</strong> · stock actuel {{ mvPart.quantity }}</p>
            <div class="grid-2">
                <Field label="Quantité" for="mq" :error="mv.errors.quantity"><input id="mq" v-model.number="mv.quantity" type="number" min="1" class="input"></Field>
                <Field label="Motif" for="mr" :error="mv.errors.reason"><input id="mr" v-model="mv.reason" class="input" :placeholder="mv.direction === 'in' ? 'Réapprovisionnement' : 'ex. Pièce défectueuse à réception'"></Field>
            </div>
            <template #footer>
                <button type="button" class="btn btn-secondary" @click="mvModal = false">Annuler</button>
                <button type="button" class="btn btn-primary" :disabled="mv.processing" @click="saveMv">Enregistrer</button>
            </template>
        </Modal>
    </AppLayout>
</template>

<style scoped>
.stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 12px; margin-bottom: 20px; }
.stat { display: flex; flex-direction: column; gap: 4px; }
.mv-row td { background: var(--bg-soft); }
.mvs { list-style: none; margin: 0; padding: 0; font-size: 13px; display: flex; flex-direction: column; gap: 4px; }
</style>
