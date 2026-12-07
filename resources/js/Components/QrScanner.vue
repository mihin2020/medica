<script setup>
import { onBeforeUnmount, ref } from 'vue';
import jsQR from 'jsqr';
import Icon from '@/Components/Icon.vue';

/**
 * Lecture d'un QR code MEDICA FASO :
 *  - en direct avec la caméra (détecteur natif du navigateur, sinon jsQR) ;
 *  - ou à partir d'une photo / capture d'écran importée.
 * Émet « detected » avec le chemin interne (/qr/e/… ou /qr/o/…), quel que soit l'hôte encodé
 * dans l'étiquette : une étiquette imprimée avant un changement d'adresse reste lisible.
 */
const emit = defineEmits(['detected']);
defineProps({ illustrated: { type: Boolean, default: false } });

const video = ref(null);
const fileInput = ref(null);
const scanning = ref(false);
const status = ref('');
const error = ref('');
let stream = null;
let raf = null;
let detector = null;
const canvas = document.createElement('canvas');
const ctx = canvas.getContext('2d', { willReadFrequently: true });

const cameraSupported = typeof navigator !== 'undefined' && !!navigator.mediaDevices?.getUserMedia && window.isSecureContext;

const toPath = (text) => {
    try {
        const url = new URL(text.trim(), window.location.origin);
        const m = url.pathname.match(/\/qr\/(e|o)\/([A-Za-z0-9]{8,64})\/?$/);
        return m ? `/qr/${m[1]}/${m[2]}` : null;
    } catch {
        return null;
    }
};

const handle = (text) => {
    const path = toPath(text);
    if (!path) {
        error.value = 'Ce QR code n’est pas une étiquette MEDICA FASO. Scannez l’étiquette collée sur l’appareil ou l’affiche de l’établissement.';
        return false;
    }
    stop();
    status.value = 'QR code reconnu, ouverture du formulaire…';
    emit('detected', path);
    return true;
};

const decodeFrame = async (source, w, h) => {
    if (detector) {
        try {
            const codes = await detector.detect(source);
            if (codes.length) return codes[0].rawValue;
        } catch { detector = null; }
    }
    canvas.width = w;
    canvas.height = h;
    ctx.drawImage(source, 0, 0, w, h);
    const img = ctx.getImageData(0, 0, w, h);
    return jsQR(img.data, w, h, { inversionAttempts: 'attemptBoth' })?.data ?? null;
};

const initDetector = async () => {
    if ('BarcodeDetector' in window) {
        try {
            const formats = await window.BarcodeDetector.getSupportedFormats();
            if (formats.includes('qr_code')) detector = new window.BarcodeDetector({ formats: ['qr_code'] });
        } catch { detector = null; }
    }
};

const tick = async () => {
    if (!scanning.value || !video.value) return;
    const v = video.value;
    if (v.readyState >= 2 && v.videoWidth) {
        const scale = Math.min(1, 720 / v.videoWidth);
        const text = await decodeFrame(v, Math.round(v.videoWidth * scale), Math.round(v.videoHeight * scale));
        if (text && handle(text)) return;
    }
    raf = requestAnimationFrame(tick);
};

const start = async () => {
    error.value = '';
    status.value = '';
    if (!cameraSupported) {
        error.value = 'La caméra n’est pas accessible depuis cette adresse (connexion non sécurisée). Utilisez « Importer une photo » ou l’appareil photo de votre téléphone.';
        return;
    }
    try {
        await initDetector();
        stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' } }, audio: false });
        scanning.value = true;
        await new Promise((r) => requestAnimationFrame(r));
        video.value.srcObject = stream;
        await video.value.play();
        status.value = 'Placez le QR code dans le cadre.';
        raf = requestAnimationFrame(tick);
    } catch (e) {
        stop();
        error.value = e?.name === 'NotAllowedError'
            ? 'L’accès à la caméra a été refusé. Autorisez-le dans le navigateur, ou importez une photo du QR code.'
            : 'Impossible d’ouvrir la caméra sur cet appareil. Importez une photo du QR code.';
    }
};

const stop = () => {
    scanning.value = false;
    if (raf) cancelAnimationFrame(raf);
    stream?.getTracks().forEach((t) => t.stop());
    stream = null;
};

const pick = () => fileInput.value?.click();
const onFile = async (event) => {
    const file = event.target.files?.[0];
    event.target.value = '';
    if (!file) return;
    error.value = '';
    status.value = 'Lecture de l’image…';
    try {
        await initDetector();
        const bitmap = await createImageBitmap(file);
        const scale = Math.min(1, 1600 / Math.max(bitmap.width, bitmap.height));
        const text = await decodeFrame(bitmap, Math.round(bitmap.width * scale), Math.round(bitmap.height * scale));
        status.value = '';
        if (!text) {
            error.value = 'Aucun QR code lisible sur cette image. Prenez la photo de plus près, bien nette et sans reflet.';
            return;
        }
        handle(text);
    } catch {
        status.value = '';
        error.value = 'Cette image ne peut pas être lue. Essayez une photo au format JPG ou PNG.';
    }
};

onBeforeUnmount(stop);
</script>

<template>
    <div class="scanner">
        <div v-if="scanning" class="viewport">
            <video ref="video" playsinline muted />
            <div class="frame" aria-hidden="true"><span /><span /><span /><span /></div>
            <button type="button" class="btn btn-secondary btn-sm stop" @click="stop"><Icon name="x" :size="16" />Arrêter</button>
        </div>

        <button v-else-if="illustrated" type="button" class="finder" aria-label="Ouvrir la caméra pour scanner le QR code" @click="start">
            <span class="finder-frame" aria-hidden="true"><span /><span /><span /><span /></span>
            <span class="finder-qr" aria-hidden="true"><Icon name="qr" :size="64" /></span>
            <span class="finder-line" aria-hidden="true" />
            <span class="finder-hint">Touchez pour ouvrir la caméra</span>
        </button>

        <div v-if="!scanning" class="actions">
            <button type="button" class="btn btn-primary btn-lg" @click="start"><Icon name="scan" :size="20" />Scanner avec la caméra</button>
            <button type="button" class="btn btn-secondary btn-lg" @click="pick"><Icon name="image" :size="20" />Importer une photo du QR code</button>
        </div>
        <input ref="fileInput" type="file" accept="image/*" class="sr-only" aria-label="Photo ou capture du QR code" @change="onFile">

        <p v-if="status" class="status" role="status">{{ status }}</p>
        <p v-if="error" class="notice notice-danger small" role="alert" style="margin: 12px 0 0"><Icon name="alert" :size="16" /><span>{{ error }}</span></p>
    </div>
</template>

<style scoped>
.actions { display: grid; gap: 10px; }
.finder { position: relative; display: flex; flex-direction: column; align-items: center; justify-content: center; width: 100%; aspect-ratio: 16 / 10; margin-bottom: 14px; border: 0; border-radius: 16px; background: radial-gradient(circle at 50% 40%, #16485F 0%, var(--nav) 70%); color: #fff; cursor: pointer; overflow: hidden; font: inherit; }
.finder:focus-visible { outline: 3px solid var(--primary); outline-offset: 3px; }
.finder-frame { position: absolute; height: 60%; aspect-ratio: 1; top: 50%; left: 50%; transform: translate(-50%, -60%); }
.finder-frame span { position: absolute; width: 26px; height: 26px; border: 3px solid rgba(255, 255, 255, .9); border-radius: 5px; }
.finder-frame span:nth-child(1) { top: 0; left: 0; border-right: 0; border-bottom: 0; }
.finder-frame span:nth-child(2) { top: 0; right: 0; border-left: 0; border-bottom: 0; }
.finder-frame span:nth-child(3) { bottom: 0; left: 0; border-right: 0; border-top: 0; }
.finder-frame span:nth-child(4) { bottom: 0; right: 0; border-left: 0; border-top: 0; }
.finder-qr { opacity: .85; transform: translateY(-10%); }
.finder-line { position: absolute; left: 30%; right: 30%; height: 2px; top: 30%; background: #5BC0EB; box-shadow: 0 0 12px #5BC0EB; animation: sweep 2.4s ease-in-out infinite; }
.finder-hint { position: absolute; bottom: 12px; font-size: 13px; color: rgba(255, 255, 255, .8); }
@keyframes sweep { 0%, 100% { top: 24%; } 50% { top: 62%; } }
@media (prefers-reduced-motion: reduce) { .finder-line { animation: none; top: 43%; } }
.btn-lg { min-height: 52px; font-size: 15px; justify-content: center; }
.viewport { position: relative; border-radius: 16px; overflow: hidden; background: #000; aspect-ratio: 1 / 1; max-height: 70vh; }
.viewport video { width: 100%; height: 100%; object-fit: cover; display: block; }
.frame { position: absolute; inset: 18%; pointer-events: none; }
.frame span { position: absolute; width: 34px; height: 34px; border: 4px solid #fff; border-radius: 6px; }
.frame span:nth-child(1) { top: 0; left: 0; border-right: 0; border-bottom: 0; }
.frame span:nth-child(2) { top: 0; right: 0; border-left: 0; border-bottom: 0; }
.frame span:nth-child(3) { bottom: 0; left: 0; border-right: 0; border-top: 0; }
.frame span:nth-child(4) { bottom: 0; right: 0; border-left: 0; border-top: 0; }
.stop { position: absolute; bottom: 12px; left: 50%; transform: translateX(-50%); }
.status { margin: 12px 0 0; font-size: 14px; color: var(--muted); text-align: center; }
</style>
