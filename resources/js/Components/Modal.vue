<script setup>
import { onBeforeUnmount, onMounted, watch } from 'vue';
import Icon from './Icon.vue';

const props = defineProps({
    show: { type: Boolean, default: false },
    title: { type: String, required: true },
    width: { type: String, default: '560px' },
});
const emit = defineEmits(['close']);

const onKey = (e) => {
    if (e.key === 'Escape' && props.show) emit('close');
};
onMounted(() => document.addEventListener('keydown', onKey));
onBeforeUnmount(() => {
    document.removeEventListener('keydown', onKey);
    document.body.style.overflow = '';
});
watch(() => props.show, (v) => (document.body.style.overflow = v ? 'hidden' : ''));
</script>

<template>
    <Teleport to="body">
        <div v-if="show" class="modal-backdrop" @mousedown.self="emit('close')">
            <div class="modal" :style="{ maxWidth: width }" role="dialog" aria-modal="true" :aria-label="title">
                <div class="modal-head">
                    <h2 class="h2">{{ title }}</h2>
                    <button type="button" class="btn btn-ghost btn-icon" aria-label="Fermer" @click="emit('close')">
                        <Icon name="x" />
                    </button>
                </div>
                <div class="modal-body"><slot /></div>
                <div v-if="$slots.footer" class="modal-foot"><slot name="footer" /></div>
            </div>
        </div>
    </Teleport>
</template>

<style scoped>
.modal-backdrop { position: fixed; inset: 0; background: rgba(16, 24, 40, .45); display: flex; align-items: flex-start; justify-content: center; padding: 6vh 16px; z-index: 50; overflow-y: auto; }
.modal { background: #fff; border-radius: 14px; width: 100%; box-shadow: 0 20px 40px rgba(16, 24, 40, .2); }
.modal-head { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 16px 16px 8px 24px; }
.modal-body { padding: 8px 24px 20px; display: flex; flex-direction: column; gap: 16px; }
.modal-foot { display: flex; justify-content: flex-end; gap: 10px; padding: 16px 24px; border-top: 1px solid var(--line); flex-wrap: wrap; }
</style>
