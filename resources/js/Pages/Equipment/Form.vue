<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import Field from '@/Components/Field.vue';

const props = defineProps({
    equipment: Object, suggestedCode: String,
    categories: Array, organizations: Array, criticalities: Array, statuses: Array,
});
const editing = !!props.equipment;
const e = props.equipment ?? {};
const form = useForm({
    code: e.code ?? props.suggestedCode ?? '',
    name: e.name ?? '',
    category_id: e.category_id ?? '',
    organization_id: e.organization_id ?? (props.organizations.length === 1 ? props.organizations[0].id : ''),
    service: e.service ?? '',
    location: e.location ?? '',
    manufacturer: e.manufacturer ?? '',
    model: e.model ?? '',
    serial_number: e.serial_number ?? '',
    acquired_at: e.acquired_at ?? '',
    installed_at: e.installed_at ?? '',
    supplier: e.supplier ?? '',
    warranty_ends_at: e.warranty_ends_at ?? '',
    maintenance_contract: e.maintenance_contract ?? '',
    criticality: e.criticality ?? 'medium',
    criticality_note: e.criticality_note ?? '',
    status: e.status ?? 'in_service',
});
const submit = () => {
    form.transform((d) => Object.fromEntries(Object.entries(d).map(([k, v]) => [k, v === '' ? null : v])));
    editing ? form.put(`/equipements/${e.code}`) : form.post('/equipements');
};
const back = editing ? `/equipements/${e.code}` : '/equipements';
</script>

<template>
    <AppLayout :title="editing ? `Modifier ${e.code}` : 'Ajouter un équipement'">
        <div class="page-head">
            <div>
                <h1 class="h1">{{ editing ? `Modifier la fiche · ${e.code}` : 'Ajouter un équipement' }}</h1>
                <p class="subtitle">Les champs marqués « facultatif » peuvent être complétés plus tard. Le QR code de l’appareil est créé automatiquement.</p>
            </div>
        </div>

        <form class="stack" style="max-width: 880px" novalidate @submit.prevent="submit">
            <section class="card">
                <h2 class="h2" style="margin-bottom: 16px">Identification</h2>
                <div class="grid-2">
                    <Field label="Identifiant" for="code" :error="form.errors.code" help="Majuscules, chiffres et tirets (ex. EQ-0049).">
                        <input id="code" v-model="form.code" class="input mono" required @input="form.code = form.code.toUpperCase()">
                    </Field>
                    <Field label="Désignation" for="name" :error="form.errors.name">
                        <input id="name" v-model="form.name" class="input" required placeholder="ex. Analyseur d’hématologie">
                    </Field>
                    <Field label="Catégorie" for="category" :error="form.errors.category_id">
                        <select id="category" v-model="form.category_id" class="select" required>
                            <option value="" disabled>Choisir…</option>
                            <option v-for="c in categories" :key="c.id" :value="c.id">{{ c.name }}</option>
                        </select>
                    </Field>
                    <Field label="État" for="status" :error="form.errors.status">
                        <select id="status" v-model="form.status" class="select"><option v-for="s in statuses" :key="s.value" :value="s.value">{{ s.label }}</option></select>
                    </Field>
                    <Field label="Fabricant" for="manufacturer" optional :error="form.errors.manufacturer"><input id="manufacturer" v-model="form.manufacturer" class="input"></Field>
                    <Field label="Modèle" for="model" optional :error="form.errors.model"><input id="model" v-model="form.model" class="input"></Field>
                    <Field label="N° de série" for="serial" optional :error="form.errors.serial_number"><input id="serial" v-model="form.serial_number" class="input"></Field>
                </div>
            </section>

            <section class="card">
                <h2 class="h2" style="margin-bottom: 16px">Localisation</h2>
                <div class="grid-2">
                    <Field label="Établissement" for="org" :error="form.errors.organization_id">
                        <select id="org" v-model="form.organization_id" class="select" required>
                            <option value="" disabled>Choisir…</option>
                            <option v-for="o in organizations" :key="o.id" :value="o.id">{{ o.label }}</option>
                        </select>
                    </Field>
                    <Field label="Service utilisateur" for="service" optional :error="form.errors.service"><input id="service" v-model="form.service" class="input" placeholder="ex. Laboratoire"></Field>
                    <Field label="Emplacement précis" for="location" optional :error="form.errors.location"><input id="location" v-model="form.location" class="input" placeholder="ex. Salle 2, paillasse nord"></Field>
                </div>
            </section>

            <section class="card">
                <h2 class="h2" style="margin-bottom: 16px">Acquisition et maintenance</h2>
                <div class="grid-2">
                    <Field label="Date d’acquisition" for="acq" optional :error="form.errors.acquired_at"><input id="acq" v-model="form.acquired_at" type="date" class="input"></Field>
                    <Field label="Date d’installation" for="inst" optional :error="form.errors.installed_at"><input id="inst" v-model="form.installed_at" type="date" class="input"></Field>
                    <Field label="Fournisseur" for="supplier" :error="form.errors.supplier"><input id="supplier" v-model="form.supplier" class="input" required placeholder="ex. MEDICA FASO"></Field>
                    <Field label="Fin de garantie" for="warranty" optional :error="form.errors.warranty_ends_at"><input id="warranty" v-model="form.warranty_ends_at" type="date" class="input"></Field>
                    <Field label="Contrat de maintenance" for="contract" optional :error="form.errors.maintenance_contract"><input id="contract" v-model="form.maintenance_contract" class="input"></Field>
                </div>
            </section>

            <section class="card">
                <h2 class="h2" style="margin-bottom: 4px">Criticité</h2>
                <p class="small muted" style="margin: 0 0 16px">Elle intervient dans le calcul de la priorité des signalements.</p>
                <div class="choice-grid" role="radiogroup" aria-label="Criticité" style="margin-bottom: 16px">
                    <label v-for="c in criticalities" :key="c.value" class="choice" :class="{ 'is-selected': form.criticality === c.value }">
                        <input v-model="form.criticality" type="radio" class="sr-only" :value="c.value">
                        <span class="choice-title">{{ c.label }}</span>
                    </label>
                </div>
                <Field label="Justification" for="cnote" optional :error="form.errors.criticality_note">
                    <input id="cnote" v-model="form.criticality_note" class="input" placeholder="ex. Indispensable aux examens urgents">
                </Field>
            </section>

            <div class="row" style="justify-content: flex-end; gap: 10px">
                <Link :href="back" class="btn btn-secondary">Annuler</Link>
                <button type="submit" class="btn btn-primary" :disabled="form.processing">{{ form.processing ? 'Enregistrement…' : (editing ? 'Enregistrer' : 'Ajouter l’équipement') }}</button>
            </div>
        </form>
    </AppLayout>
</template>
