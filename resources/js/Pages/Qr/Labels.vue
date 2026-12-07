<script setup>
import { Head, Link } from '@inertiajs/vue3';
import Icon from '@/Components/Icon.vue';

defineProps({ title: String, back: String, poster: Object, labels: Array });
const print = () => window.print();
</script>

<template>
    <Head :title="title" />
    <div class="toolbar no-print">
        <Link :href="back" class="btn btn-secondary"><Icon name="arrowLeft" />Retour</Link>
        <div>
            <p class="strong" style="margin: 0">{{ title }}</p>
            <p class="xs muted" style="margin: 0">Imprimez sur papier autocollant, découpez et collez l’étiquette sur l’appareil, à un endroit visible et facile à nettoyer.</p>
        </div>
        <button type="button" class="btn btn-primary" @click="print"><Icon name="printer" />Imprimer</button>
    </div>

    <div class="sheet">
        <section v-if="poster" class="poster">
            <p class="poster-kicker">MEDICA FASO · Signalement de panne</p>
            <h1 class="poster-title">{{ poster.name }}</h1>
            <p class="poster-city">{{ poster.city }}</p>
            <div class="poster-qr" v-html="poster.svg" />
            <p class="poster-text">Un appareil ne fonctionne pas ? Scannez ce code avec l’appareil photo de votre téléphone, choisissez l’équipement et décrivez le problème. Aucun compte n’est nécessaire.</p>
            <p class="poster-url">{{ poster.url }}</p>
        </section>

        <div class="labels">
            <article v-for="l in labels" :key="l.code" class="label-card">
                <div class="label-qr" v-html="l.svg" />
                <div class="label-body">
                    <p class="label-kicker">En cas de panne, scannez</p>
                    <p class="label-name">{{ l.name }}</p>
                    <p class="label-code">{{ l.code }}<template v-if="l.serial_number"> · S/N {{ l.serial_number }}</template></p>
                    <p class="label-org">{{ l.organization }} · {{ l.city }}<template v-if="l.service"><br>{{ l.service }}</template></p>
                    <p class="label-brand">MEDICA FASO · maintenance biomédicale</p>
                </div>
            </article>
        </div>
        <p v-if="!labels.length" class="muted">Aucun équipement dans cet établissement.</p>
    </div>
</template>

<style scoped>
.toolbar { position: sticky; top: 0; z-index: 2; display: flex; align-items: center; gap: 16px; padding: 12px 24px; background: #fff; border-bottom: 1px solid var(--line); }
.toolbar > div { flex: 1; min-width: 0; }
.sheet { max-width: 210mm; margin: 24px auto; padding: 0 16px; }
.poster { background: #fff; border: 1px solid var(--line); border-radius: 12px; padding: 32px; text-align: center; margin-bottom: 24px; break-after: page; }
.poster-kicker { margin: 0; font-size: 13px; font-weight: 700; color: var(--primary); letter-spacing: .06em; text-transform: uppercase; }
.poster-title { margin: 12px 0 4px; font-size: 28px; color: var(--ink); }
.poster-city { margin: 0 0 20px; color: var(--muted); font-size: 16px; }
.poster-qr :deep(svg) { width: 260px; height: 260px; }
.poster-text { max-width: 420px; margin: 16px auto 8px; font-size: 15px; color: var(--ink-2); }
.poster-url { margin: 0; font-size: 11px; color: var(--muted-2); word-break: break-all; }
.labels { display: grid; grid-template-columns: repeat(auto-fill, minmax(88mm, 1fr)); gap: 12px; }
.label-card { display: flex; gap: 12px; align-items: center; background: #fff; border: 1.5px dashed var(--field); border-radius: 10px; padding: 12px; break-inside: avoid; }
.label-qr { flex-shrink: 0; }
.label-qr :deep(svg) { width: 30mm; height: 30mm; display: block; }
.label-body { min-width: 0; }
.label-body p { margin: 0; }
.label-kicker { font-size: 10px; font-weight: 700; color: var(--primary); text-transform: uppercase; letter-spacing: .05em; }
.label-name { font-size: 14px; font-weight: 700; color: var(--ink); margin-top: 2px !important; }
.label-code { font-size: 12px; font-family: ui-monospace, monospace; color: var(--ink-2); }
.label-org { font-size: 11px; color: var(--muted); margin-top: 4px !important; }
.label-brand { font-size: 9px; color: var(--muted-2); margin-top: 6px !important; }
@media print {
    .no-print { display: none !important; }
    .sheet { margin: 0; padding: 0; max-width: none; }
    .poster { border: 0; }
}
</style>
