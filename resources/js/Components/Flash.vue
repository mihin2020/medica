<script setup>
import { ref, watch } from 'vue';
import { usePage } from '@inertiajs/vue3';
import Icon from './Icon.vue';

const page = usePage();
const visible = ref(null);
let timer;

watch(
    () => page.props.flash,
    (flash) => {
        const message = flash?.success || flash?.error;
        if (!message) return;
        visible.value = { type: flash.success ? 'success' : 'danger', message };
        clearTimeout(timer);
        // Les messages contenant un mot de passe provisoire restent affichés.
        if (!/mot de passe/i.test(message)) timer = setTimeout(() => (visible.value = null), 6000);
    },
    { immediate: true, deep: true },
);
</script>

<template>
    <Transition name="flash">
        <div v-if="visible" class="flash no-print" :class="`notice-${visible.type}`" role="status">
            <Icon :name="visible.type === 'success' ? 'check' : 'alert'" />
            <span style="flex: 1">{{ visible.message }}</span>
            <button type="button" class="flash-close" aria-label="Fermer" @click="visible = null"><Icon name="x" :size="16" /></button>
        </div>
    </Transition>
</template>

<style scoped>
.flash { position: fixed; right: 24px; bottom: 24px; z-index: 60; max-width: 460px; display: flex; gap: 12px; align-items: flex-start; padding: 14px 16px; border-radius: 10px; box-shadow: 0 12px 24px rgba(16, 24, 40, .15); font-size: 14px; font-weight: 500; }
.notice-success { background: #fff; border: 1px solid #ABEFC6; color: var(--success); }
.notice-danger { background: #fff; border: 1px solid #FDA29B; color: var(--danger); }
.flash-close { background: none; border: 0; color: inherit; cursor: pointer; padding: 2px; }
.flash-enter-active, .flash-leave-active { transition: all .2s ease; }
.flash-enter-from, .flash-leave-to { opacity: 0; transform: translateY(8px); }
@media (max-width: 600px) { .flash { left: 16px; right: 16px; bottom: 16px; } }
</style>
