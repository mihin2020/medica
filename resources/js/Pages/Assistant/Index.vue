<script setup>
import { computed, nextTick, onMounted, ref, watch } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import Icon from '@/Components/Icon.vue';
import { renderAnswer } from '@/utils';

const props = defineProps({
    enabled: Boolean, equipment: Array, selected: String, initialQuestion: String, documentsCount: Number, recent: Array,
});

const scope = ref(props.selected ?? '');
const documented = computed(() => props.equipment.filter((e) => e.documents > 0));
const undocumented = computed(() => props.equipment.filter((e) => !e.documents));
const current = computed(() => props.equipment.find((e) => e.code === scope.value) ?? null);
const question = ref(props.initialQuestion ?? '');
const messages = ref([]); // { role: 'user'|'assistant', text, mode, sources, notice, error, open }
const loading = ref(false);
const thread = ref(null);
const input = ref(null);

const suggestions = computed(() => current.value
    ? [
        `L’appareil ${current.value.name.toLowerCase()} ne s’allume pas : que vérifier ?`,
        'Quelle est la procédure de maintenance préventive ?',
        'Que signifie le code erreur affiché ?',
        'Comment nettoyer et décontaminer l’appareil ?',
    ]
    : [
        'Que vérifier si un appareil ne s’allume pas ?',
        'Comment remplacer un fusible d’alimentation ?',
        'Quelle est la périodicité de la maintenance préventive ?',
        'Comment décontaminer un appareil avant intervention ?',
    ]);

const xsrf = () => decodeURIComponent((document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/) || [])[1] ?? '');
const scrollDown = async () => { await nextTick(); thread.value?.scrollTo({ top: thread.value.scrollHeight, behavior: 'smooth' }); };
const autosize = () => { const el = input.value; if (!el) return; el.style.height = 'auto'; el.style.height = `${Math.min(el.scrollHeight, 180)}px`; };
watch(question, () => nextTick(autosize));

const history = () => {
    const pairs = [];
    for (let i = 0; i < messages.value.length - 1; i++) {
        const a = messages.value[i]; const b = messages.value[i + 1];
        if (a.role === 'user' && b.role === 'assistant' && b.mode === 'ai') pairs.push({ question: a.text, answer: b.text });
    }
    return pairs.slice(-3);
};

const ask = async (text = question.value) => {
    const q = text.trim();
    if (q.length < 3 || loading.value) return;
    const past = history();
    messages.value.push({ role: 'user', text: q, scope: current.value?.code ?? null });
    question.value = '';
    loading.value = true;
    scrollDown();
    try {
        const res = await fetch('/assistant/question', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': xsrf(), 'X-Requested-With': 'XMLHttpRequest' },
            body: JSON.stringify({ question: q, equipment: scope.value || null, history: past }),
        });
        if (res.status === 429) throw new Error('Trop de questions en peu de temps : patientez une minute avant de réessayer.');
        if (res.status === 419) throw new Error('Votre session a expiré : rechargez la page.');
        if (!res.ok) {
            const body = await res.json().catch(() => ({}));
            throw new Error(body.errors ? Object.values(body.errors).flat()[0] : 'L’assistant n’a pas pu répondre. Réessayez.');
        }
        const data = await res.json();
        messages.value.push({ role: 'assistant', text: data.answer, mode: data.mode, sources: data.sources ?? [], notice: data.notice, open: data.mode === 'extract' ? true : null });
    } catch (e) {
        messages.value.push({ role: 'assistant', error: true, text: e.message || 'Erreur de connexion. Réessayez.', sources: [] });
    } finally {
        loading.value = false;
        scrollDown();
        nextTick(() => input.value?.focus());
    }
};

const onKey = (e) => {
    if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) { e.preventDefault(); ask(); }
};

// Clic sur une citation [n] : ouvre et met en évidence la source correspondante.
const highlighted = ref(null);
const onAnswerClick = (e, i) => {
    const n = e.target.closest?.('[data-cite]')?.dataset.cite;
    if (!n) return;
    messages.value[i].open = true;
    highlighted.value = `${i}-${n}`;
    nextTick(() => document.getElementById(`src-${i}-${n}`)?.scrollIntoView({ behavior: 'smooth', block: 'nearest' }));
    setTimeout(() => (highlighted.value = null), 2200);
};
const copied = ref(null);
const copy = async (m, i) => {
    const sources = (m.sources ?? []).map((s) => `[${s.n}] ${s.title}, page ${s.page}`).join('\n');
    try { await navigator.clipboard.writeText(`${m.text}\n\nSources :\n${sources}`); copied.value = i; setTimeout(() => (copied.value = null), 1500); } catch { /* presse-papiers indisponible */ }
};

const reopen = (r) => {
    messages.value.push({ role: 'user', text: r.question, scope: r.equipment });
    messages.value.push({ role: 'assistant', text: r.answer, mode: r.mode, sources: r.sources ?? [], open: null });
    scrollDown();
};
const reset = () => { messages.value = []; nextTick(() => input.value?.focus()); };
const changeScope = () => router.replace({ url: `/assistant${scope.value ? '?equipement=' + scope.value : ''}`, preserveState: true, preserveScroll: true });

onMounted(() => {
    autosize();
    if (props.initialQuestion) ask(props.initialQuestion);
    else input.value?.focus();
});
</script>

<template>
    <AppLayout title="Assistant documentaire">
        <div class="page-head">
            <div>
                <h1 class="h1">Assistant documentaire</h1>
                <p class="subtitle">Posez une question : la réponse est construite uniquement à partir des manuels et procédures déposés sur la plateforme, avec les pages citées.</p>
            </div>
            <div class="page-actions">
                <button v-if="messages.length" type="button" class="btn btn-secondary" @click="reset"><Icon name="plus" />Nouvelle conversation</button>
            </div>
        </div>

        <div class="layout">
            <section class="card card-flush chat">
                <header class="chat-head">
                    <label for="scope" class="scope-label"><Icon name="monitor" :size="16" />Appareil</label>
                    <select id="scope" v-model="scope" class="select scope" @change="changeScope">
                        <option value="">Toute la documentation ({{ documentsCount }} document{{ documentsCount > 1 ? 's' : '' }})</option>
                        <optgroup v-if="documented.length" label="Avec documentation propre">
                            <option v-for="e in documented" :key="e.code" :value="e.code">{{ e.code }} · {{ e.name }} · {{ e.organization }} ({{ e.documents }} doc.)</option>
                        </optgroup>
                        <optgroup v-if="undocumented.length" label="Documentation générale de la catégorie uniquement">
                            <option v-for="e in undocumented" :key="e.code" :value="e.code">{{ e.code }} · {{ e.name }} · {{ e.organization }}</option>
                        </optgroup>
                    </select>
                    <span class="engine" :class="enabled ? 'on' : 'off'" :title="enabled ? 'Réponses rédigées par l’IA à partir des extraits' : 'Clé d’API non renseignée : l’assistant affiche les extraits pertinents'">
                        <span class="engine-dot" />{{ enabled ? 'IA active' : 'Mode extraits' }}
                    </span>
                </header>

                <div ref="thread" class="thread" aria-live="polite">
                    <div v-if="!messages.length" class="welcome">
                        <span class="welcome-ico"><Icon name="sparkles" :size="26" /></span>
                        <p class="h2" style="margin: 14px 0 6px">Comment puis-je vous aider ?</p>
                        <p class="small muted" style="margin: 0 auto; max-width: 460px">
                            <template v-if="current">Je réponds à partir de la documentation de <strong>{{ current.name }}</strong> ({{ current.code }}) et des documents généraux de sa catégorie.</template>
                            <template v-else>Choisissez un appareil pour des réponses plus précises, ou interrogez toute la documentation.</template>
                        </p>
                        <div class="suggests">
                            <button v-for="s in suggestions" :key="s" type="button" class="suggest" @click="ask(s)"><Icon name="message" :size="16" />{{ s }}</button>
                        </div>
                    </div>

                    <template v-for="(m, i) in messages" :key="i">
                        <div v-if="m.role === 'user'" class="msg user">
                            <div class="bubble">{{ m.text }}</div>
                        </div>
                        <div v-else class="msg bot">
                            <span class="avatar-bot" :class="{ err: m.error }"><Icon :name="m.error ? 'alert' : 'sparkles'" :size="16" /></span>
                            <div class="bot-body">
                                <p v-if="m.error" class="notice notice-danger small" style="margin: 0"><Icon name="alert" :size="16" /><span>{{ m.text }}</span></p>
                                <template v-else>
                                    <p v-if="m.notice" class="notice notice-warning small" style="margin: 0 0 10px"><Icon name="info" :size="16" /><span>{{ m.notice }}</span></p>
                                    <div class="answer" @click="onAnswerClick($event, i)" v-html="renderAnswer(m.text, m.sources.length)" />
                                    <div v-if="m.sources.length" class="sources">
                                        <button type="button" class="sources-toggle" :aria-expanded="!!m.open" @click="m.open = !m.open">
                                            <Icon name="book" :size="14" />{{ m.sources.length }} source{{ m.sources.length > 1 ? 's' : '' }} dans la documentation
                                            <Icon name="chevronDown" :size="14" :style="{ transform: m.open ? 'rotate(180deg)' : 'none', transition: 'transform .15s' }" />
                                        </button>
                                        <div v-if="!m.open" class="src-chips">
                                            <Link v-for="s in m.sources" :key="s.n" :href="`/documents/${s.document_id}?page=${s.page}`" class="src-chip"><span class="n">{{ s.n }}</span>{{ s.title }} · p. {{ s.page }}</Link>
                                        </div>
                                        <div v-else class="src-list">
                                            <article v-for="s in m.sources" :id="`src-${i}-${s.n}`" :key="s.n" class="src" :class="{ flash: highlighted === `${i}-${s.n}` }">
                                                <div class="src-head">
                                                    <span class="n">{{ s.n }}</span>
                                                    <div style="min-width: 0; flex: 1">
                                                        <p class="strong small" style="margin: 0">{{ s.title }} · page {{ s.page }}</p>
                                                        <p class="xs muted" style="margin: 2px 0 0">{{ s.type }}<template v-if="s.equipment"> · {{ s.equipment }} ({{ s.equipment_code }})</template><template v-else> · document général</template><template v-if="s.section"> · {{ s.section }}</template></p>
                                                    </div>
                                                    <Link :href="`/documents/${s.document_id}?page=${s.page}`" class="btn btn-ghost btn-sm">Ouvrir<Icon name="external" :size="14" /></Link>
                                                </div>
                                                <p class="src-text">{{ s.excerpt }}</p>
                                            </article>
                                        </div>
                                    </div>
                                    <div class="bot-foot">
                                        <span class="xs muted">{{ m.mode === 'ai' ? 'Réponse générée par l’IA à partir des extraits cités : vérifiez sur le document source.' : m.mode === 'extract' ? 'Extraits de la documentation, sans reformulation.' : '' }}</span>
                                        <button v-if="m.mode === 'ai'" type="button" class="btn btn-ghost btn-sm" @click="copy(m, i)"><Icon :name="copied === i ? 'check' : 'paperclip'" :size="14" />{{ copied === i ? 'Copié' : 'Copier' }}</button>
                                    </div>
                                </template>
                            </div>
                        </div>
                    </template>

                    <div v-if="loading" class="msg bot">
                        <span class="avatar-bot"><Icon name="sparkles" :size="16" /></span>
                        <div class="typing"><span /><span /><span /><em>Recherche dans la documentation…</em></div>
                    </div>
                </div>

                <form class="composer" @submit.prevent="ask()">
                    <label for="question" class="sr-only">Votre question</label>
                    <textarea
                        id="question"
                        ref="input"
                        v-model="question"
                        rows="1"
                        class="input"
                        :placeholder="current ? `Votre question sur ${current.name}…` : 'Votre question (ex. code erreur E-14, remplacement du fusible…)'"
                        maxlength="1000"
                        :disabled="loading"
                        @keydown="onKey"
                    />
                    <button type="submit" class="btn btn-primary send" :disabled="loading || question.trim().length < 3" aria-label="Envoyer la question"><Icon name="send" :size="18" /></button>
                </form>
                <p class="xs muted composer-help">Entrée pour envoyer · Maj + Entrée pour aller à la ligne. L’assistant ne consulte pas Internet.</p>
            </section>

            <aside class="side">
                <section class="card card-sm">
                    <p class="h3" style="margin: 0 0 8px">Comment ça marche ?</p>
                    <ol class="how">
                        <li>Votre question est cherchée dans les pages indexées des documents de la plateforme.</li>
                        <li>{{ enabled ? 'L’IA rédige la réponse uniquement à partir de ces pages, en citant chaque source.' : 'Les passages les plus pertinents vous sont présentés.' }}</li>
                        <li>Cliquez sur un numéro de source pour vérifier la page d’origine.</li>
                    </ol>
                    <p class="xs muted" style="margin: 10px 0 0">En cas de risque pour une personne, arrêtez l’appareil et prévenez votre responsable avant toute manipulation.</p>
                </section>
                <section v-if="recent.length" class="card card-sm">
                    <p class="h3" style="margin: 0 0 8px">Vos questions récentes</p>
                    <button v-for="r in recent" :key="r.id" type="button" class="recent" @click="reopen(r)">
                        <span class="recent-q">{{ r.question }}</span>
                        <span class="xs muted">{{ r.when }}<template v-if="r.equipment"> · {{ r.equipment }}</template></span>
                    </button>
                </section>
            </aside>
        </div>
    </AppLayout>
</template>

<style scoped>
.layout { display: grid; grid-template-columns: minmax(0, 1fr) 300px; gap: 20px; align-items: start; }
.chat { display: flex; flex-direction: column; height: calc(100vh - 300px); min-height: 480px; }
.chat-head { display: flex; align-items: center; gap: 10px; padding: 12px 16px; border-bottom: 1px solid var(--line); flex-wrap: wrap; }
.scope-label { display: inline-flex; align-items: center; gap: 6px; font-size: 13px; font-weight: 600; color: var(--muted); }
.scope { flex: 1 1 260px; width: auto; min-width: 0; }
.engine { display: inline-flex; align-items: center; gap: 6px; font-size: 12px; font-weight: 600; padding: 4px 10px; border-radius: 999px; white-space: nowrap; }
.engine.on { background: var(--success-soft); color: var(--success); }
.engine.off { background: var(--warning-soft); color: var(--warning); }
.engine-dot { width: 7px; height: 7px; border-radius: 50%; background: currentColor; }

.thread { flex: 1; overflow-y: auto; padding: 20px 16px; display: flex; flex-direction: column; gap: 18px; }
.welcome { margin: auto; text-align: center; padding: 20px 8px; max-width: 620px; }
.welcome-ico { width: 56px; height: 56px; border-radius: 16px; background: linear-gradient(135deg, var(--primary-soft), #EBE9FE); color: var(--primary); display: inline-flex; align-items: center; justify-content: center; }
.suggests { display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 8px; margin-top: 20px; }
.suggest { display: flex; gap: 8px; align-items: flex-start; text-align: left; padding: 12px 14px; border: 1px solid var(--line); border-radius: 12px; background: var(--white); font: inherit; font-size: 13px; color: var(--ink-2); cursor: pointer; }
.suggest:hover { border-color: var(--primary); background: var(--primary-soft); }
.suggest :deep(svg) { color: var(--primary); flex-shrink: 0; margin-top: 1px; }

.msg { display: flex; gap: 10px; }
.msg.user { justify-content: flex-end; }
.bubble { max-width: 78%; background: var(--primary); color: #fff; padding: 10px 14px; border-radius: 16px 16px 4px 16px; font-size: 14px; line-height: 1.5; white-space: pre-wrap; overflow-wrap: anywhere; }
.avatar-bot { width: 30px; height: 30px; border-radius: 10px; background: var(--primary-soft); color: var(--primary); display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0; }
.avatar-bot.err { background: var(--danger-soft); color: var(--danger); }
.bot-body { flex: 1; min-width: 0; max-width: 760px; }
.answer { font-size: 14px; line-height: 1.65; color: var(--ink); }
.answer :deep(p) { margin: 0 0 8px; }
.answer :deep(ol), .answer :deep(ul) { margin: 0 0 8px; padding-left: 22px; }
.answer :deep(ol) { list-style: decimal; }
.answer :deep(ul) { list-style: disc; }
.answer :deep(li) { margin: 3px 0; }
.answer :deep(.cite) { display: inline-flex; align-items: center; justify-content: center; min-width: 18px; height: 18px; padding: 0 5px; margin: 0 1px; border: 0; border-radius: 6px; background: var(--primary-soft); color: var(--primary-ink); font: 700 11px/1 inherit; vertical-align: 2px; cursor: pointer; }
.answer :deep(.cite:hover) { background: var(--primary); color: #fff; }

.sources { margin-top: 8px; }
.sources-toggle { display: inline-flex; align-items: center; gap: 6px; border: 0; background: none; padding: 4px 0; font: inherit; font-size: 13px; font-weight: 600; color: var(--muted); cursor: pointer; }
.src-chips { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 6px; }
.src-chip { display: inline-flex; align-items: center; gap: 6px; padding: 4px 10px 4px 4px; border: 1px solid var(--line); border-radius: 999px; font-size: 12px; color: var(--ink-2); text-decoration: none; background: var(--white); max-width: 100%; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.src-chip:hover { border-color: var(--primary); }
.n { min-width: 20px; height: 20px; border-radius: 6px; background: var(--primary-soft); color: var(--primary-ink); font-size: 11px; font-weight: 700; display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0; }
.src-list { display: grid; gap: 8px; margin-top: 8px; }
.src { border: 1px solid var(--line); border-radius: 12px; padding: 10px 12px; background: var(--bg-soft); transition: box-shadow .2s, border-color .2s; }
.src.flash { border-color: var(--primary); box-shadow: 0 0 0 3px var(--primary-soft); }
.src-head { display: flex; gap: 10px; align-items: flex-start; }
.src-text { margin: 8px 0 0; font-size: 13px; color: var(--ink-2); line-height: 1.55; }
.bot-foot { display: flex; justify-content: space-between; align-items: center; gap: 8px; margin-top: 8px; flex-wrap: wrap; }

.typing { display: inline-flex; align-items: center; gap: 4px; padding: 8px 0; }
.typing span { width: 7px; height: 7px; border-radius: 50%; background: var(--primary); opacity: .35; animation: blink 1.2s infinite; }
.typing span:nth-child(2) { animation-delay: .2s; }
.typing span:nth-child(3) { animation-delay: .4s; }
.typing em { margin-left: 8px; font-style: normal; font-size: 13px; color: var(--muted); }
@keyframes blink { 0%, 80%, 100% { opacity: .25; } 40% { opacity: 1; } }

.composer { display: flex; gap: 8px; align-items: flex-end; padding: 12px 16px 4px; border-top: 1px solid var(--line); }
.composer textarea { flex: 1; resize: none; min-height: 46px; max-height: 180px; line-height: 1.5; padding-top: 11px; }
.send { width: 46px; height: 46px; padding: 0; justify-content: center; flex-shrink: 0; }
.composer-help { margin: 0; padding: 0 16px 12px; }

.side { display: grid; gap: 16px; position: sticky; top: 80px; }
.how { margin: 0; padding-left: 18px; list-style: decimal; display: grid; gap: 6px; font-size: 13px; color: var(--ink-2); }
.recent { display: flex; flex-direction: column; gap: 2px; width: 100%; text-align: left; padding: 8px 10px; border: 0; border-radius: 8px; background: none; font: inherit; cursor: pointer; }
.recent:hover { background: var(--bg-soft); }
.recent-q { font-size: 13px; color: var(--ink-2); overflow: hidden; text-overflow: ellipsis; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; }

@media (max-width: 1080px) { .layout { grid-template-columns: 1fr; } .side { position: static; } }
@media (max-width: 640px) { .chat { height: calc(100vh - 140px); min-height: 420px; } .bubble { max-width: 88%; } .suggests { grid-template-columns: 1fr; } }
</style>
