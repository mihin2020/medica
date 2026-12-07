<script setup>
import { useForm } from '@inertiajs/vue3';
import PublicLayout from '@/Layouts/PublicLayout.vue';
import Icon from '@/Components/Icon.vue';
import Badge from '@/Components/Badge.vue';

const props = defineProps({ token: String, request: Object, steps: Array, advice: Array, messages: Array });
const form = useForm({ body: '', website: '' });
const send = () => form.post(`/suivi/${props.token}/messages`, { preserveScroll: true, onSuccess: () => form.reset('body') });
</script>

<template>
    <PublicLayout :title="`Suivi · ${request.number}`">
        <section class="card head">
            <div class="row" style="justify-content: space-between; gap: 8px">
                <p class="mono strong" style="margin: 0">{{ request.number }}</p>
                <Badge :tone="request.status.tone">{{ request.status.label }}</Badge>
            </div>
            <h1 class="h2" style="margin: 8px 0 4px">{{ request.equipment?.name ?? 'Question' }}</h1>
            <p class="xs muted" style="margin: 0">{{ request.organization }} · envoyée {{ request.sent_at }}</p>
            <p class="small" style="margin: 8px 0 0; color: var(--ink-2)">{{ request.summary }}</p>
        </section>

        <div v-if="request.awaiting_info" class="notice notice-warning" style="margin-top: 12px">
            <Icon name="message" :size="18" /><span>Le technicien a besoin d’une précision : répondez-lui en bas de cette page.</span>
        </div>

        <section class="card" style="margin-top: 12px">
            <h2 class="h3" style="margin: 0 0 12px">Avancement</h2>
            <ol class="steps">
                <li v-for="(s, i) in steps" :key="i" :class="{ done: s.done, current: s.current }">
                    <span class="dot"><Icon v-if="s.done" name="check" :size="12" /></span>
                    <div>
                        <p class="strong" style="margin: 0">{{ s.label }}</p>
                        <p v-if="s.at || s.note" class="xs muted" style="margin: 2px 0 0">{{ [s.at, s.note].filter(Boolean).join(' · ') }}</p>
                    </div>
                </li>
            </ol>
        </section>

        <section v-if="advice.length" class="card" style="margin-top: 12px">
            <h2 class="h3" style="margin: 0 0 8px"><Icon name="lightbulb" :size="16" style="color: var(--warning); vertical-align: -3px" /> En attendant le technicien</h2>
            <ul class="advice"><li v-for="(a, i) in advice" :key="i">{{ a }}</li></ul>
        </section>

        <section class="card" style="margin-top: 12px">
            <h2 class="h3" style="margin: 0 0 12px">Échanges avec le technicien</h2>
            <div v-if="messages.length" class="msgs">
                <div v-for="(m, i) in messages" :key="i" class="msg" :class="{ staff: m.is_staff }">
                    <p class="xs muted" style="margin: 0 0 4px">{{ m.author }} · {{ m.when }}</p>
                    <p style="margin: 0">{{ m.body }}</p>
                </div>
            </div>
            <p v-else class="small muted">Aucun message pour l’instant.</p>

            <form v-if="request.is_open" class="stack" style="gap: 10px; margin-top: 12px" @submit.prevent="send">
                <label for="body" class="sr-only">Votre message</label>
                <textarea id="body" v-model="form.body" class="textarea" rows="3" :placeholder="request.awaiting_info ? 'Votre réponse au technicien…' : 'Ajouter une précision…'" required />
                <input v-model="form.website" type="text" class="hp" tabindex="-1" autocomplete="off" aria-hidden="true">
                <p v-if="form.errors.body" class="error">{{ form.errors.body }}</p>
                <button type="submit" class="btn btn-primary btn-block" :disabled="form.processing"><Icon name="send" />Envoyer</button>
            </form>
            <p v-else class="small muted" style="margin: 12px 0 0">Cette demande est clôturée.</p>
        </section>

        <p class="xs muted" style="text-align: center; margin-top: 16px">Ajoutez cette page à vos favoris pour suivre votre demande. Vous êtes aussi prévenu par SMS.</p>
    </PublicLayout>
</template>

<style scoped>
.steps { list-style: none; margin: 0; padding: 0; }
.steps li { position: relative; display: flex; gap: 12px; padding-bottom: 16px; color: var(--muted-2); }
.steps li:not(:last-child)::before { content: ''; position: absolute; left: 10px; top: 22px; bottom: 0; width: 2px; background: var(--line); }
.steps li.done:not(:last-child)::before { background: var(--primary); }
.steps .dot { width: 22px; height: 22px; border-radius: 50%; border: 2px solid var(--line); background: #fff; display: flex; align-items: center; justify-content: center; flex-shrink: 0; }
.steps li.done .dot { background: var(--primary); border-color: var(--primary); color: #fff; }
.steps li.current .dot { background: var(--warning); border-color: var(--warning); }
.steps li:not(.done) .strong { color: var(--muted-2); font-weight: 500; }
.advice { margin: 0; padding-left: 18px; font-size: 14px; color: var(--ink-2); display: flex; flex-direction: column; gap: 4px; }
.msgs { display: flex; flex-direction: column; gap: 8px; }
.msg { padding: 10px 12px; border-radius: 10px; background: var(--bg-soft); font-size: 14px; margin-right: 32px; }
.msg.staff { background: var(--primary-soft); margin: 0 0 0 32px; }
.hp { position: absolute; left: -10000px; width: 1px; height: 1px; opacity: 0; }
</style>
