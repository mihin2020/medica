<script setup>
defineProps({ priority: { type: Object, required: true } });
</script>

<template>
    <span class="prio" :class="`prio-${priority.value}`"><span class="dot" />{{ priority.label }}</span>
</template>
