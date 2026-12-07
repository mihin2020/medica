<script setup>
import AppLayout from '@/Layouts/AppLayout.vue';
import ReportWizard from '@/Components/ReportWizard.vue';

defineProps({ equipmentOptions: Array, selected: Number, symptoms: Array, impacts: Array, type: String });
</script>

<template>
    <AppLayout title="Signaler une anomalie">
        <div class="page-head">
            <div>
                <h1 class="h1">Signaler une anomalie</h1>
                <p class="subtitle">Votre demande est analysée automatiquement puis transmise au technicien. Vous suivez son avancement dans « Demandes ».</p>
            </div>
        </div>
        <ReportWizard mode="web" :equipment-options="equipmentOptions" :selected="selected" :symptoms="symptoms" :impacts="impacts" :initial-type="type" />
    </AppLayout>
</template>
