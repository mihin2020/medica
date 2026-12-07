<script setup>
import PublicLayout from '@/Layouts/PublicLayout.vue';
import ReportWizard from '@/Components/ReportWizard.vue';
import Icon from '@/Components/Icon.vue';

defineProps({ token: String, organization: Object, equipment: Object, equipmentOptions: Array, symptoms: Array, impacts: Array, identity: Object });
</script>

<template>
    <PublicLayout :title="equipment ? `Signaler · ${equipment.name}` : `Signaler · ${organization.name}`">
        <div class="where">
            <Icon name="mapPin" :size="18" />
            <div>
                <p class="strong" style="margin: 0">{{ organization.name }} · {{ organization.city }}</p>
                <p class="xs muted" style="margin: 0">
                    <template v-if="equipment">{{ equipment.name }} · {{ equipment.code }}<template v-if="equipment.service"> · {{ equipment.service }}</template></template>
                    <template v-else>Choisissez l’appareil concerné ci-dessous</template>
                </p>
            </div>
        </div>
        <p v-if="identity" class="xs muted" style="margin: 0 0 12px">Connecté en tant que {{ identity.name }} : vos coordonnées sont préremplies.</p>
        <ReportWizard mode="public" :token="token" :equipment="equipment" :equipment-options="equipmentOptions" :symptoms="symptoms" :impacts="impacts" :identity="identity" />
    </PublicLayout>
</template>

<style scoped>
.where { display: flex; gap: 10px; align-items: center; padding: 12px 14px; margin-bottom: 16px; background: #fff; border: 1px solid var(--line); border-radius: 12px; }
.where > :first-child { color: var(--primary); flex-shrink: 0; }
</style>
