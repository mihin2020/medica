<script setup>
import { computed, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import Modal from '@/Components/Modal.vue';
import Field from '@/Components/Field.vue';

/**
 * Ajout ou modification d'un document. En modification, le fichier est facultatif :
 * un nouveau fichier remplace l'ancien et son texte est ré-indexé.
 */
const props = defineProps({
    show: Boolean,
    document: { type: Object, default: null }, // { id, equipment_id, type, title, version, note, has_file }
    equipment: { type: Array, default: () => [] },
    types: { type: Array, required: true },
    fixedEquipmentId: { type: String, default: null },
});
const emit = defineEmits(['close']);

const blank = () => ({ equipment_id: props.fixedEquipmentId ?? '', type: 'service_manual', title: '', version: '', note: '', file: null });
const form = useForm(blank());
const editing = computed(() => !!props.document);

watch(() => props.show, (open) => {
    if (!open) return;
    form.clearErrors();
    const d = props.document;
    Object.assign(form, d
        ? { equipment_id: d.equipment_id ?? '', type: d.type?.value ?? d.type, title: d.title, version: d.version ?? '', note: d.note ?? '', file: null }
        : blank());
});

const submit = () => {
    const opts = { forceFormData: true, preserveScroll: true, onSuccess: () => emit('close') };
    form.transform((d) => ({ ...d, version: d.version || null, note: d.note || null, ...(editing.value ? { _method: 'put' } : {}), ...(d.file ? {} : { file: undefined }) }));
    editing.value ? form.post(`/documents/${props.document.id}`, opts) : form.post('/documents', opts);
};
</script>

<template>
    <Modal :show="show" :title="editing ? 'Modifier le document' : 'Ajouter un document'" @close="emit('close')">
        <form id="docform" class="stack" style="gap: 14px" @submit.prevent="submit">
            <Field v-if="!fixedEquipmentId" label="Équipement" for="deq" :error="form.errors.equipment_id">
                <select id="deq" v-model="form.equipment_id" class="select" required>
                    <option value="" disabled>Choisir…</option>
                    <option v-for="e in equipment" :key="e.id" :value="e.id">{{ e.code }} · {{ e.name }}</option>
                </select>
            </Field>
            <Field label="Type de document" for="dtype" :error="form.errors.type">
                <select id="dtype" v-model="form.type" class="select"><option v-for="t in types" :key="t.value" :value="t.value">{{ t.label }}</option></select>
            </Field>
            <Field label="Titre" for="dtitle" :error="form.errors.title"><input id="dtitle" v-model="form.title" class="input" required></Field>
            <div class="grid-2">
                <Field label="Version" for="dver" optional :error="form.errors.version"><input id="dver" v-model="form.version" class="input"></Field>
                <Field label="Remarque" for="dnote" optional :error="form.errors.note"><input id="dnote" v-model="form.note" class="input" placeholder="ex. signé"></Field>
            </div>
            <Field
                :label="editing ? 'Remplacer le fichier' : 'Fichier'"
                for="dfile"
                :optional="editing"
                :help="editing ? (document.has_file ? 'Laissez vide pour garder le fichier actuel. Un nouveau PDF est ré-indexé pour la recherche et l’assistant.' : 'Aucun fichier déposé pour l’instant : ajoutez le PDF d’origine.') : 'PDF de préférence : son texte sera indexé pour la recherche et l’assistant (50 Mo max.).'"
                :error="form.errors.file"
            >
                <input id="dfile" type="file" class="input" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx" :required="!editing" @change="form.file = $event.target.files[0] ?? null">
            </Field>
            <progress v-if="form.progress" :value="form.progress.percentage" max="100" style="width: 100%">{{ form.progress.percentage }} %</progress>
        </form>
        <template #footer>
            <button type="button" class="btn btn-secondary" @click="emit('close')">Annuler</button>
            <button type="submit" form="docform" class="btn btn-primary" :disabled="form.processing">{{ form.processing ? 'Envoi…' : editing ? 'Enregistrer' : 'Ajouter' }}</button>
        </template>
    </Modal>
</template>
