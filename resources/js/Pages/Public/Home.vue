<script setup>
import { Link, router } from '@inertiajs/vue3';
import PublicLayout from '@/Layouts/PublicLayout.vue';
import QrScanner from '@/Components/QrScanner.vue';
import Icon from '@/Components/Icon.vue';

const open = (path) => router.visit(path);

const steps = [
    { title: 'Scannez le QR code', text: 'collé sur l’appareil. L’établissement, la ville et l’appareil sont reconnus automatiquement.' },
    { title: 'Décrivez la panne', text: 'en choisissant les symptômes observés, puis répondez à quelques questions simples.' },
    { title: 'Suivez votre demande', text: 'grâce au lien privé reçu à la fin : un technicien est désigné et vous tient informé.' },
];
</script>

<template>
    <PublicLayout title="Signaler une panne" wide show-login>
        <div class="home">
            <section class="intro" aria-labelledby="home-title">
                <span class="eyebrow"><Icon name="alert" :size="14" />Signalement d’une panne</span>
                <h1 id="home-title" class="title">Un appareil en panne&nbsp;? Scannez son QR code.</h1>
            </section>

            <section class="card scan" aria-labelledby="scan-title">
                <h2 id="scan-title" class="scan-title">Scanner le QR code de l’appareil</h2>
                <p class="scan-sub">Avec la caméra, ou à partir d’une photo ou d’une capture d’écran.</p>
                <QrScanner illustrated @detected="open" />
                <div class="danger" role="note">
                    <Icon name="alert" :size="18" />
                    <p><strong>Fumée, odeur de brûlé, fuite ou décharge électrique&nbsp;?</strong> Débranchez l’appareil, éloignez-vous et prévenez votre responsable avant de signaler.</p>
                </div>
            </section>

            <section class="how" aria-labelledby="how-title">
                <h2 id="how-title" class="section-title">Comment ça marche</h2>
                <ol class="steps">
                    <li v-for="(s, i) in steps" :key="s.title">
                        <span class="step-n">{{ i + 1 }}</span>
                        <div><p class="step-title">{{ s.title }}</p><p class="step-text">{{ s.text }}</p></div>
                    </li>
                </ol>
            </section>
        </div>

        <div class="secondary">
            <section class="card help" aria-labelledby="find-title">
                <span class="tile-ico"><Icon name="qr" :size="20" /></span>
                <h2 id="find-title" class="h3 tile-title">Où trouver le QR code&nbsp;?</h2>
                <ul class="help-list">
                    <li><strong>Sur l’appareil</strong> : étiquette « En cas de panne, scannez », avec le nom et le code de l’appareil.</li>
                    <li><strong>À l’accueil du laboratoire</strong> : l’affiche de l’établissement permet de choisir l’appareil dans une liste.</li>
                    <li><strong>Pas d’étiquette&nbsp;?</strong> Demandez à votre responsable, ou connectez-vous pour signaler depuis votre compte.</li>
                </ul>
            </section>

            <section class="card login" aria-labelledby="login-title">
                <span class="tile-ico"><Icon name="users" :size="20" /></span>
                <h2 id="login-title" class="h3 tile-title">Vous avez un compte&nbsp;?</h2>
                <p class="small muted" style="margin: 0 0 12px">Techniciens, responsables et utilisateurs enregistrés : signalez sans QR code, suivez toutes vos demandes, consultez la documentation et l’assistant.</p>
                <Link href="/connexion" class="btn btn-secondary login-btn"><Icon name="login" :size="18" />Se connecter</Link>
            </section>
        </div>
    </PublicLayout>
</template>

<style scoped>
.home { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 460px); grid-template-areas: 'intro scan' 'how scan'; column-gap: 56px; row-gap: 28px; align-items: start; }
.intro { grid-area: intro; padding-top: 12px; }
.scan { grid-area: scan; padding: 22px; box-shadow: 0 12px 32px rgba(16, 42, 60, .08); }
.how { grid-area: how; }

.eyebrow { display: inline-flex; align-items: center; gap: 6px; padding: 5px 10px; border-radius: 999px; background: var(--danger-soft); color: var(--danger); font-size: 12px; font-weight: 700; letter-spacing: .02em; }
.title { margin: 14px 0 12px; font-size: 38px; line-height: 1.15; letter-spacing: -.02em; color: var(--ink); text-wrap: balance; }

.scan-title { margin: 0; font-size: 18px; color: var(--ink); }
.scan-sub { margin: 4px 0 16px; font-size: 14px; color: var(--muted); }
.danger { display: flex; gap: 10px; margin-top: 16px; padding: 12px; border-radius: 12px; background: #FFF7ED; color: #9A3412; }
.danger :deep(svg) { flex-shrink: 0; margin-top: 1px; }
.danger p { margin: 0; font-size: 13px; line-height: 1.5; }

.section-title { margin: 0 0 14px; font-size: 13px; font-weight: 700; text-transform: uppercase; letter-spacing: .06em; color: var(--muted); }
.steps { list-style: none; padding: 0; margin: 0; display: grid; gap: 16px; position: relative; }
.steps li { display: flex; gap: 14px; align-items: flex-start; position: relative; }
.steps li:not(:last-child)::after { content: ''; position: absolute; left: 15px; top: 34px; bottom: -14px; width: 2px; background: var(--line); }
.step-n { width: 32px; height: 32px; border-radius: 50%; background: var(--primary); color: #fff; font-weight: 700; font-size: 14px; display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0; }
.step-title { margin: 4px 0 2px; font-weight: 700; color: var(--ink); font-size: 15px; }
.step-text { margin: 0; font-size: 14px; line-height: 1.55; color: var(--muted); }

.secondary { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-top: 40px; }
.tile-ico { width: 40px; height: 40px; border-radius: 10px; background: var(--primary-soft); color: var(--primary); display: inline-flex; align-items: center; justify-content: center; }
.tile-title { margin: 12px 0 8px; }
.help-list { margin: 0; padding-left: 18px; list-style: disc; display: grid; gap: 6px; font-size: 14px; line-height: 1.5; color: var(--ink-2); }
.login { display: flex; flex-direction: column; align-items: flex-start; }
.login-btn { margin-top: auto; }

@media (max-width: 900px) {
    .home { grid-template-columns: 1fr; grid-template-areas: 'intro' 'scan' 'how'; row-gap: 22px; }
    .intro { padding-top: 0; }
    .title { font-size: 28px; }
    .secondary { grid-template-columns: 1fr; margin-top: 28px; gap: 16px; }
}
@media (max-width: 520px) {
    .title { font-size: 24px; margin: 10px 0 8px; }
    .scan { padding: 16px; }
    .scan-sub { margin-bottom: 12px; }
    .scan :deep(.finder) { aspect-ratio: 2 / 1; }
    .scan :deep(.finder-qr svg) { width: 44px; height: 44px; }
}
</style>
