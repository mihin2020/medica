<script setup>
defineProps({
    tone: { type: String, default: 'neutral' },
    dot: { type: Boolean, default: false },
});
</script>

<template>
    <span class="badge" :class="`tone-${tone}`"><span v-if="dot" class="dot" /><slot /></span>
</template>
