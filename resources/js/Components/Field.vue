<script setup>
defineProps({
    label: { type: String, default: null },
    for: { type: String, default: null },
    error: { type: String, default: null },
    help: { type: String, default: null },
    optional: { type: Boolean, default: false },
});
</script>

<template>
    <div class="field" :class="{ 'has-error': error }">
        <label v-if="label" class="label" :for="$props.for">
            {{ label }} <span v-if="optional" class="opt">(facultatif)</span>
        </label>
        <slot />
        <p v-if="help && !error" class="help">{{ help }}</p>
        <p v-if="error" class="error" role="alert">{{ error }}</p>
    </div>
</template>
