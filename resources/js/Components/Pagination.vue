<script setup>
import { Link } from '@inertiajs/vue3';

defineProps({
    paginator: { type: Object, required: true },
    noun: { type: String, default: 'éléments' },
});
</script>

<template>
    <div class="table-foot">
        <span v-if="paginator.total">
            {{ paginator.from }}–{{ paginator.to }} sur {{ paginator.total }} {{ noun }}
        </span>
        <span v-else>Aucun résultat</span>
        <div class="row" style="gap: 8px">
            <Link
                v-if="paginator.prev_page_url"
                :href="paginator.prev_page_url"
                class="btn btn-secondary btn-sm"
                preserve-scroll
            >Précédent</Link>
            <span v-else class="btn btn-secondary btn-sm is-disabled" aria-disabled="true">Précédent</span>
            <Link
                v-if="paginator.next_page_url"
                :href="paginator.next_page_url"
                class="btn btn-secondary btn-sm"
                preserve-scroll
            >Suivant</Link>
            <span v-else class="btn btn-secondary btn-sm is-disabled" aria-disabled="true">Suivant</span>
        </div>
    </div>
</template>
