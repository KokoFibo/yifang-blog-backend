<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { useConfirm } from 'primevue/useconfirm';
import { marked } from 'marked';
import RichEditor from '@/Components/RichEditor.vue';
import MediaDialog from '@/Components/MediaDialog.vue';
import PostPreview from '@/Components/PostPreview.vue';
import { useNotify } from '@/composables/useNotify';
import { get, post, qs } from '@/lib/http';
import { autoDescription, slugForLang, slugifyHan, zhSlug } from '@/lib/seo-text';
import { fmtDateTime, htmlToText, isAscii, previewUrl, todayISO } from '@/lib/format';
import { useI18n } from '@/lib/i18n';

const props = defineProps({
    post: { type: Object, default: null },
    defaults: { type: Object, default: () => ({}) },
    sibling: { type: Object, default: null },
    translated: { type: Boolean, default: false },
    categories: { type: Array, default: () => [] },
    abilities: { type: Object, required: true },
});

const page = usePage();
const notify = useNotify();
const confirm = useConfirm();
const { t } = useI18n();

const frontendUrl = computed(() => page.props.app.frontendUrl);
const isNew = computed(() => !props.post);
const lang = computed(() => props.post?.lang ?? props.defaults.lang ?? 'en');
const isZh = computed(() => lang.value === 'zh');
const langName = computed(() => (isZh.value ? t('Chinese') : t('English')));
const wasPublished = computed(() => props.post?.status === 'published');
const blocked = computed(() => !props.abilities.publish && wasPublished.value); // penulis tidak boleh mengubah artikel terbit
const otherLanguage = computed(() => (isZh.value ? 'en' : 'zh'));
const otherLanguageName = computed(() => (otherLanguage.value === 'zh' ? t('Chinese') : t('English')));
const languageTarget = computed(() => {
    if (props.sibling) {
        return {
            href: `/posts/${props.sibling.id}/edit`,
            label: t('Open {language}', { language: otherLanguageName.value }),
        };
    }
    if (!isNew.value) {
        const key = props.post?.translation_key || props.defaults.translation_key;
        if (key) {
            return {
                href: `/posts/create?lang=${otherLanguage.value}&key=${encodeURIComponent(key)}`,
                label: t('Create {language}', { language: otherLanguageName.value }),
            };
        }
    }

    return null;
});

// ------------------------------------------------------------------ form
const blank = () => ({
    slug: '',
    translation_key: '',
    title: '',
    description: '',
    body: '',
    status: 'draft',
    pub_date: todayISO(),
    author_name: 'Yifang Admin',
    cover_url: '',
    cover_alt: '',
    cover_srcset: '',
    cover_og_url: '',
    og_url: '',
    tags: [],
});

const form = useForm(blank());
const editor = ref();
const coverPreview = ref('');
const ogPreview = ref('');
const slugAuto = ref(true);
const slugSuggestion = ref('');
const saving = ref(false);
let skipGuard = false;

function load() {
    const p = props.post;
    let data;
    if (p) {
        data = {
            slug: p.slug,
            translation_key: p.translation_key ?? '',
            title: p.title,
            description: p.description ?? '',
            body: p.format === 'md' ? marked.parse(p.body ?? '', { async: false }) : (p.body ?? ''),
            status: p.status,
            pub_date: p.pub_date,
            author_name: p.author_name,
            cover_url: p.cover_url ?? '',
            cover_alt: p.cover_alt ?? '',
            cover_srcset: p.cover_srcset ?? '',
            cover_og_url: p.cover_og_url ?? '',
            og_url: p.og_url ?? '',
            tags: [...(p.tags ?? [])],
        };
    } else {
        const { lang: _ignored, ...rest } = props.defaults ?? {};
        data = { ...blank(), ...rest };
    }
    slugAuto.value = !p && !data.slug;
    slugSuggestion.value = '';
    form.defaults(data);
    form.reset();
    form.clearErrors();
    coverPreview.value = p?.cover_preview_url || data.cover_url || '';
    ogPreview.value = p?.og_preview_url || p?.cover_og_preview_url || data.og_url || data.cover_og_url || '';
}
load();

// Muat ulang hanya bila artikel berganti atau berhasil disimpan (bukan saat validasi gagal)
watch(
    () => (props.post ? `${props.post.id}:${props.post.updated_at}` : `new:${props.defaults.lang}:${props.defaults.translation_key}:${props.defaults.slug}`),
    load
);

// ------------------------------------------------------------------ slug
watch(
    () => form.title,
    (t) => {
        if (isNew.value && slugAuto.value) form.slug = slugForLang(t, lang.value);
    }
);

let slugTimer;
watch(
    () => form.slug,
    () => {
        window.clearTimeout(slugTimer);
        slugTimer = window.setTimeout(checkSlug, 450);
    }
);
async function checkSlug() {
    const base = form.slug.trim();
    if (!base) return (slugSuggestion.value = '');
    try {
        const r = await get(`/ajax/posts/slug${qs({ lang: lang.value, base, except_id: props.post?.id })}`);
        if (r.changed && slugAuto.value && isNew.value) form.slug = r.slug;
        else slugSuggestion.value = r.changed ? r.slug : '';
    } catch {
        /* pengecekan slug hanya bantuan; server tetap memvalidasi saat simpan */
    }
}
function useSuggestedSlug() {
    form.slug = slugSuggestion.value;
    slugSuggestion.value = '';
}
function onSlugInput() {
    slugAuto.value = false;
}

// ------------------------------------------------------------------ teks & SEO
const bodyText = computed(() => htmlToText(form.body));
const hanCount = computed(() => (bodyText.value.match(/\p{Script=Han}/gu) ?? []).length);
const wordCount = computed(() => bodyText.value.split(/\s+/).filter(Boolean).length);
const readMinutes = computed(() => Math.max(1, Math.round(isZh.value ? hanCount.value / 400 : wordCount.value / 200)));

const checks = computed(() => {
    const t = form.title.trim().length;
    const d = form.description.trim().length;
    return [
        { ok: isZh.value ? t >= 10 && t <= 32 : t >= 30 && t <= 65, label: isZh.value ? 'Title: 10-32 characters' : 'Title: 30-65 characters', now: `${t}` },
        { ok: isZh.value ? d >= 60 && d <= 110 : d >= 120 && d <= 160, label: isZh.value ? 'Description: 60-110 characters' : 'Description: 120-160 characters', now: `${d}` },
        { ok: !!form.slug && (isZh.value || form.slug.length <= 60), label: isZh.value ? 'Slug is filled' : 'Concise slug (≤ 60 characters)', now: `${form.slug.length}` },
        { ok: !!form.cover_url && !!form.cover_alt.trim(), label: 'Cover image + alt text' },
        { ok: form.tags.length > 0, label: 'At least 1 category' },
        { ok: isZh.value ? hanCount.value >= 500 : wordCount.value >= 300, label: isZh.value ? 'At least 500 characters' : 'At least 300 words', now: isZh.value ? `${hanCount.value}` : `${wordCount.value}` },
        { ok: /<h[23][\s>]/i.test(form.body), label: 'Contains a subheading (H2/H3)' },
    ];
});
const score = computed(() => Math.round((checks.value.filter((c) => c.ok).length / checks.value.length) * 100));
const scoreTone = computed(() => (score.value >= 80 ? 'text-emerald-600' : score.value >= 50 ? 'text-amber-600' : 'text-red-600'));

function autoDesc() {
    const d = autoDescription(bodyText.value, form.title, lang.value);
    if (!d) return notify.warn(t('Add article content before generating a description.'));
    form.description = d;
}
const aiBusy = ref(false);
async function aiDesc() {
    if (!form.title.trim() || bodyText.value.length < 50) return notify.warn(t('Add a title and article content first.'));
    aiBusy.value = true;
    try {
        const r = await post('/ajax/ai/description', { title: form.title, body: bodyText.value, lang: lang.value, category: form.tags[0] ?? '' });
        form.description = r.description;
    } catch (e) {
        notify.err(e, t('AI suggestion failed'));
    } finally {
        aiBusy.value = false;
    }
}

// ------------------------------------------------------------------ kategori
const categoryList = ref([...(props.categories ?? [])]);
const newCategory = reactive({ open: false, name_en: '', name_zh: '', busy: false, translating: null });
watch(
    () => props.categories,
    (value) => (categoryList.value = [...(value ?? [])]),
    { deep: true }
);
const tagOptions = computed(() => {
    const col = isZh.value ? 'name_zh' : 'name_en';
    return [...new Set([...categoryList.value.map((c) => c[col]).filter(Boolean), ...form.tags])];
});
function openNewCategory() {
    Object.assign(newCategory, { open: true, name_en: '', name_zh: '', busy: false, translating: null });
}
async function translateNewCategory(source, target) {
    const name = String(source === 'en' ? newCategory.name_en : newCategory.name_zh).trim();
    if (!name) return notify.warn(t('Enter a category name first.'));
    newCategory.translating = source;
    try {
        const result = await post('/ajax/ai/category', { name, source, target });
        if (target === 'zh') newCategory.name_zh = result.name;
        else newCategory.name_en = result.name;
    } catch (e) {
        notify.err(e, t('Category translation failed'));
    } finally {
        newCategory.translating = null;
    }
}
async function createCategory() {
    const en = newCategory.name_en.trim();
    const zh = newCategory.name_zh.trim();
    if (!en || !zh) return notify.warn(t('English and Chinese category names are required.'));
    if (form.tags.length >= 8) return notify.warn(t('Maximum 8 categories.'));

    newCategory.busy = true;
    try {
        const category = await post('/ajax/categories', { name_en: en, name_zh: zh });
        categoryList.value = [...categoryList.value, category];
        const localized = isZh.value ? category.name_zh : category.name_en;
        if (!form.tags.includes(localized)) form.tags = [...form.tags, localized];
        newCategory.open = false;
        notify.ok(t('Category created with both translations.'));
    } catch (e) {
        notify.err(e, t('Could not create category'));
    } finally {
        newCategory.busy = false;
    }
}

// ------------------------------------------------------------------ gambar
const media = reactive({ open: false, mode: 'cover', file: null });
const preview = reactive({ open: false, html: '' });
const baseSlug = computed(() => (isAscii(form.slug) ? form.slug : form.translation_key || props.sibling?.translation_key || ''));
const ogIsCustom = computed(
    () => !!form.og_url && ![form.cover_og_url, form.cover_url].filter(Boolean).includes(form.og_url)
);
const effectiveOgUrl = computed(() => (ogIsCustom.value ? form.og_url : form.cover_og_url || form.cover_url));

function openMedia(mode, file = null) {
    media.mode = mode;
    media.file = file;
    media.open = true;
}
function onPick(img) {
    if (media.mode === 'cover') {
        form.cover_url = img.url;
        coverPreview.value = img.previewUrl || img.url;
        form.cover_alt = img.alt || form.cover_alt;
        form.cover_srcset = img.srcset ?? '';
        form.cover_og_url = img.ogUrl ?? '';
    } else if (media.mode === 'og') {
        form.og_url = img.url;
        ogPreview.value = img.previewUrl || img.url;
    } else {
        editor.value?.insertImage({
            src: img.inlineUrl,
            alt: img.alt,
            width: img.inlineWidth || null,
            height: img.inlineHeight || null,
            srcset: img.inlineSrcset,
            sizes: img.inlineSrcset ? '(max-width: 768px) 100vw, 800px' : null,
            class: `img-${img.align}`,
        });
    }
}
function clearCover() {
    Object.assign(form, { cover_url: '', cover_alt: '', cover_srcset: '', cover_og_url: '' });
    coverPreview.value = '';
    ogPreview.value = '';
}
function openPreview() {
    preview.html = editor.value?.getHTML() ?? form.body;
    preview.open = true;
}

// ------------------------------------------------------------------ simpan
function submit(status) {
    const next = status ?? form.status;
    form.transform((d) => ({ ...d, status: next, lang: lang.value, format: 'html', body: editor.value?.getHTML() ?? d.body }));

    const opts = {
        preserveScroll: true,
        onStart: () => (saving.value = true),
        onFinish: () => (saving.value = false),
        onSuccess: () => load(),
        onError: (errs) => notify.warn(Object.values(errs)[0] ?? t('Check the form fields.'), t('Could not save')),
    };

    if (isNew.value) form.post('/posts', opts);
    else form.put(`/posts/${props.post.id}`, opts);
}

function removePost() {
    confirm.require({
        header: t('Delete article?'),
        message: `"${props.post.title}" ${t('The translation pair will not be deleted.')}`,
        icon: 'pi pi-trash',
        rejectProps: { label: t('Cancel'), severity: 'secondary', outlined: true },
        acceptProps: { label: t('Delete'), severity: 'danger' },
        accept: () => router.delete(`/posts/${props.post.id}`),
    });
}

// ------------------------------------------------------------------ terjemahan AI (English -> Chinese)
const translating = ref(false);
const TRANSLATION_KEY = 'yifang.translation';

async function translate() {
    if (isNew.value) return notify.warn(t('Save the article as a draft before translating.'));
    if (form.isDirty) return notify.warn(t('Save your changes before translating.'));
    const body = editor.value?.getHTML() ?? form.body;
    if (!form.title.trim() || htmlToText(body).length < 50) return notify.warn(t('Add a title and article content first.'));

    translating.value = true;
    try {
        const r = await post('/ajax/ai/translate', {
            title: form.title,
            description: form.description,
            body,
            image_alt: form.cover_alt,
            categories: form.tags,
        });
        // Kategori: pakai nama Chinese yang sudah ada di daftar kategori bila tersedia
        const cats = form.tags
            .map((t, i) => props.categories.find((c) => c.name_en === t)?.name_zh || r.categories?.[i] || '')
            .filter(Boolean);
        sessionStorage.setItem(
            TRANSLATION_KEY,
            JSON.stringify({
                key: props.post.translation_key,
                result: { ...r, categories: cats },
                source: {
                    pub_date: form.pub_date,
                    author_name: form.author_name,
                    cover_url: form.cover_url,
                    cover_srcset: form.cover_srcset,
                    cover_og_url: form.cover_og_url,
                    og_url: form.og_url,
                },
            })
        );
        skipGuard = true;
        router.visit(
            props.sibling
                ? `/posts/${props.sibling.id}/edit?translated=1`
                : `/posts/create?lang=zh&key=${encodeURIComponent(props.post.translation_key)}&translated=1`
        );
    } catch (e) {
        notify.err(e, t('Translation failed'));
    } finally {
        translating.value = false;
    }
}

function confirmTranslate() {
    if (!props.sibling) return translate();
    confirm.require({
        header: t('Translate again?'),
        message: t('The new translation will replace the Chinese version. You can review it before saving.'),
        icon: 'pi pi-sparkles',
        rejectProps: { label: t('Cancel'), severity: 'secondary', outlined: true },
        acceptProps: { label: t('Translate') },
        accept: translate,
    });
}

function importTranslation() {
    let t = null;
    try {
        t = JSON.parse(sessionStorage.getItem(TRANSLATION_KEY) || 'null');
    } catch {
        /* abaikan */
    }
    sessionStorage.removeItem(TRANSLATION_KEY);
    const key = props.post?.translation_key ?? props.defaults.translation_key;
    if (!t || t.key !== key) return;

    const r = t.result;
    slugAuto.value = false; // jangan biarkan watcher judul menimpa slug
    form.title = r.title;
    form.description = r.description;
    form.body = r.body;
    if (r.image_alt) form.cover_alt = r.image_alt;
    if (r.categories?.length) form.tags = r.categories;

    if (isNew.value) {
        form.slug = slugifyHan(r.slug ?? '') || zhSlug(r.title);
        const s = t.source ?? {};
        if (s.pub_date) form.pub_date = s.pub_date;
        if (s.author_name) form.author_name = s.author_name;
        if (!form.cover_url && s.cover_url) {
            form.cover_url = s.cover_url;
            form.cover_srcset = s.cover_srcset ?? '';
            form.cover_og_url = s.cover_og_url ?? '';
            form.og_url = s.og_url ?? '';
        }
    }
    notify.info(t('The AI translation has been inserted. Review it, then save.'), t('Translation ready'));
}

// ------------------------------------------------------------------ penjaga perubahan belum disimpan
let removeBefore = null;
const beforeUnload = (e) => {
    if (form.isDirty && !skipGuard) {
        e.preventDefault();
        e.returnValue = '';
    }
};
onMounted(() => {
    removeBefore = router.on('before', (event) => {
        if (skipGuard || !form.isDirty || event.detail.visit.method !== 'get') return;
        event.preventDefault();
        confirm.require({
            header: t('Unsaved draft'),
            message: t('You have unsaved changes. If you leave now, the draft will be lost.'),
            icon: 'pi pi-exclamation-triangle',
            rejectProps: { label: t('Stay'), severity: 'secondary', outlined: true },
            acceptProps: { label: t('Leave page'), severity: 'danger' },
            accept: () => {
                skipGuard = true;
                router.visit(event.detail.visit.url, { onFinish: () => (skipGuard = false) });
            },
        });
    });
    window.addEventListener('beforeunload', beforeUnload);
    if (props.translated) nextTick(importTranslation);
});
onBeforeUnmount(() => {
    removeBefore?.();
    window.removeEventListener('beforeunload', beforeUnload);
    window.clearTimeout(slugTimer);
});

const siteUrl = computed(() => `${frontendUrl.value}/${lang.value}/blogs/${form.slug}/`);
const statusTag = computed(() =>
    wasPublished.value ? { label: t('Published'), sev: 'success' } : { label: isNew.value ? t('New') : t('Draft'), sev: 'warn' }
);
</script>

<template>
    <Head :title="isNew ? t('New article') : t('Edit article')" />

    <!-- Bilah aksi -->
    <div class="sticky top-14 z-30 -mx-4 mb-6 flex min-h-[3.25rem] flex-wrap items-center gap-2 border-b border-slate-200/70 bg-white/90 px-4 py-1.5 backdrop-blur sm:-mx-6 sm:gap-3 sm:px-6 lg:-mx-8 lg:px-8">
        <Link href="/posts"><Button icon="pi pi-arrow-left" text severity="secondary" rounded :aria-label="t('Back')" /></Link>
        <div class="flex min-w-0 items-center gap-2">
            <Tag :value="langName" severity="secondary" />
            <Tag :value="statusTag.label" :severity="statusTag.sev" rounded />
            <span v-if="form.isDirty" class="inline-flex items-center gap-1.5 text-xs font-semibold text-amber-600" aria-live="polite">
                <i class="pi pi-circle-fill text-[6px]" />
                {{ t('Unsaved draft') }}
            </span>
        </div>
        <div class="flex-1" />

        <Button :label="t('Preview')" icon="pi pi-eye" size="small" severity="secondary" outlined @click="openPreview" />
        <Link v-if="languageTarget" :href="languageTarget.href">
            <Button :label="languageTarget.label" icon="pi pi-language" size="small" severity="secondary" outlined />
        </Link>

        <template v-if="!blocked">
            <Button
                v-if="wasPublished && abilities.publish"
                :label="t('Unpublish')"
                text
                severity="secondary"
                size="small"
                :disabled="saving"
                @click="submit('draft')"
            />
            <Button
                v-if="!wasPublished"
                :label="t('Save draft')"
                icon="pi pi-save"
                severity="secondary"
                outlined
                size="small"
                :loading="saving"
                @click="submit('draft')"
            />
            <Button
                v-if="abilities.publish"
                :label="wasPublished ? t('Update') : t('Publish')"
                :icon="wasPublished ? 'pi pi-check' : 'pi pi-send'"
                size="small"
                :loading="saving"
                @click="submit('published')"
            />
        </template>
    </div>

    <Message v-if="blocked" severity="warn" :closable="false" class="mb-5">{{ t('This article is published. Only users with publish permission can edit it.') }}</Message>
    <Message v-if="form.errors.status" severity="error" :closable="false" class="mb-5">{{ form.errors.status }}</Message>

    <div class="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_21rem]">
        <!-- Kolom utama -->
        <div class="min-w-0 space-y-4">
            <div>
                <InputText v-model="form.title" fluid :placeholder="t('Article title')" maxlength="200" class="!py-3 !text-xl !font-normal" :invalid="!!form.errors.title" :disabled="blocked" />
                <p v-if="form.errors.title" class="field-error">{{ form.errors.title }}</p>
            </div>

            <div>
                <div class="flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-sm" :class="form.errors.slug && 'border-red-300'">
                    <span class="shrink-0 text-slate-400">/{{ lang }}/blogs/</span>
                    <input v-model="form.slug" class="min-w-0 flex-1 bg-transparent py-1 font-mono text-[13px] font-semibold text-slate-700 outline-none" placeholder="article-slug" maxlength="160" :disabled="blocked" @input="onSlugInput" />
                    <span v-if="slugAuto && isNew" class="shrink-0 rounded-md bg-slate-100 px-1.5 py-0.5 text-[10px] font-bold uppercase text-slate-400">{{ t('Automatic') }}</span>
                </div>
                <p v-if="form.errors.slug" class="field-error">{{ form.errors.slug }}</p>
                <p v-else-if="slugSuggestion" class="hint">
                    {{ t('Slug is already used by another article.') }}
                    <button type="button" class="font-semibold text-brand hover:underline" @click="useSuggestedSlug">{{ t('Use “{slug}”', { slug: slugSuggestion }) }}</button>
                </p>
                <p v-else-if="!isNew && !blocked" class="hint">{{ t('If the slug changes, the old URL redirects automatically.') }}</p>
            </div>

            <RichEditor
                ref="editor"
                v-model="form.body"
                @request-image="openMedia('inline')"
                @image-files="(files) => openMedia('inline', files[0])"
                @notice="(m) => notify.info(m)"
            />
            <p v-if="form.errors.body" class="field-error">{{ form.errors.body }}</p>
            <p class="text-right text-xs text-slate-400">
                <template v-if="isZh">{{ hanCount }} {{ t('characters') }}</template>
                <template v-else>{{ wordCount }} {{ t('words') }}</template>
                · ± {{ readMinutes }} {{ t('min read') }}
            </p>
        </div>

        <!-- Sidebar -->
        <aside class="space-y-4">
            <!-- Penerbitan -->
            <section class="card card-pad space-y-4">
                <h3 class="section-title">{{ t('Publishing') }}</h3>
                <div>
                    <label class="field-label">{{ t('Published date') }}</label>
                    <InputText v-model="form.pub_date" type="date" fluid :invalid="!!form.errors.pub_date" :disabled="blocked" />
                    <p v-if="form.errors.pub_date" class="field-error">{{ form.errors.pub_date }}</p>
                </div>
                <div>
                    <label class="field-label">{{ t('Author') }}</label>
                    <InputText v-model="form.author_name" fluid maxlength="100" :disabled="blocked" />
                </div>
                <p v-if="post" class="text-xs text-slate-400">{{ t('Last saved {time}', { time: fmtDateTime(post.updated_at) }) }}</p>
                <div v-if="post" class="flex flex-wrap items-center gap-2 border-t border-slate-100 pt-3">
                    <a v-if="wasPublished" :href="siteUrl" target="_blank" rel="noopener"><Button :label="t('View on site')" icon="pi pi-external-link" size="small" severity="secondary" outlined /></a>
                    <Button v-if="abilities.delete" :label="t('Delete')" icon="pi pi-trash" size="small" severity="danger" text @click="removePost" />
                </div>
            </section>

            <!-- Sampul -->
            <section class="card card-pad space-y-3">
                <h3 class="section-title">{{ t('Cover image') }}</h3>
                <div v-if="form.cover_url" class="group relative overflow-hidden rounded-xl bg-slate-100">
                    <img :src="coverPreview || previewUrl(form.cover_url, frontendUrl)" :alt="form.cover_alt" class="aspect-[16/9] w-full object-cover" />
                    <div class="absolute inset-0 flex items-end justify-end gap-1.5 bg-gradient-to-t from-black/50 to-transparent p-2 opacity-0 transition group-hover:opacity-100">
                        <Button :label="t('Replace')" size="small" severity="secondary" @click="openMedia('cover')" />
                        <Button icon="pi pi-times" size="small" severity="danger" @click="clearCover" />
                    </div>
                </div>
                <button v-else type="button" class="grid aspect-[16/9] w-full place-items-center rounded-xl border-2 border-dashed border-slate-200 bg-slate-50 text-slate-400 transition hover:border-brand/40 hover:text-brand" :disabled="blocked" @click="openMedia('cover')">
                    <span class="text-center"><i class="pi pi-image mb-1.5 text-2xl" /><span class="block text-[13px] font-semibold">{{ t('Choose or upload a cover') }}</span></span>
                </button>
                <div v-if="form.cover_url">
                    <label class="field-label">{{ t('Cover alt text') }}</label>
                    <InputText v-model="form.cover_alt" fluid maxlength="250" :placeholder="t('Image description for SEO')" :disabled="blocked" />
                </div>
                <p v-if="form.errors.cover_url" class="field-error">{{ form.errors.cover_url }}</p>
                <p class="hint">{{ t('Cover and social images sync to the paired translation. Inline images inside the article body remain independent.') }}</p>
                <div class="border-t border-slate-100 pt-3">
                    <div class="flex items-center justify-between">
                        <span class="text-[13px] font-semibold text-slate-700">{{ t('Social image (OG)') }}</span>
                        <button type="button" class="text-xs font-semibold text-brand hover:underline" :disabled="blocked" @click="openMedia('og')">{{ ogIsCustom ? t('Replace') : t('Upload custom') }}</button>
                    </div>
                    <p class="hint">{{ ogIsCustom ? t('Custom social image. It stays unchanged when the cover changes.') : t('Automatic: follows the headline cover image.') }}</p>
                    <div v-if="effectiveOgUrl" class="mt-2 flex items-center gap-2">
                        <img :src="ogPreview || previewUrl(effectiveOgUrl, frontendUrl)" alt="" class="h-12 rounded-md object-cover" />
                        <button v-if="ogIsCustom" type="button" class="text-xs font-semibold text-slate-400 hover:text-red-600" @click="(form.og_url = ''), (ogPreview = coverPreview)">{{ t('Use headline image') }}</button>
                    </div>
                </div>
            </section>

            <!-- Kategori -->
            <section class="card card-pad space-y-3">
                <h3 class="section-title">{{ t('Categories') }}</h3>
                <MultiSelect v-model="form.tags" :options="tagOptions" filter display="chip" fluid :placeholder="t('Choose categories')" :selection-limit="8" :invalid="!!form.errors.tags" :disabled="blocked" />
                <Button :label="t('New category')" icon="pi pi-plus" size="small" severity="secondary" outlined fluid :disabled="blocked" @click="openNewCategory" />
                <p v-if="form.errors.tags" class="field-error">{{ form.errors.tags }}</p>
                <p v-else class="hint">{{ t('First category is used as the primary category. Categories sync to the paired translation.') }}</p>
            </section>

            <!-- Deskripsi -->
            <section class="card card-pad space-y-3">
                <div class="flex items-center justify-between">
                    <h3 class="section-title">{{ t('SEO description') }}</h3>
                    <span class="text-xs" :class="checks[1].ok ? 'text-emerald-600' : 'text-slate-400'">{{ form.description.length }}</span>
                </div>
                <Textarea v-model="form.description" fluid rows="4" auto-resize maxlength="300" :placeholder="t('Summary shown in search results.')" :invalid="!!form.errors.description" :disabled="blocked" />
                <p v-if="form.errors.description" class="field-error">{{ form.errors.description }}</p>
                <div class="flex flex-wrap gap-2">
                    <Button :label="t('From article content')" icon="pi pi-align-left" size="small" severity="secondary" outlined :disabled="blocked" @click="autoDesc" />
                    <Button v-if="abilities.ai" :label="t('AI suggestion')" icon="pi pi-sparkles" size="small" severity="secondary" outlined :loading="aiBusy" :disabled="blocked" @click="aiDesc" />
                </div>
            </section>

            <!-- Terjemahan -->
            <section class="card card-pad space-y-3">
                <h3 class="section-title">{{ t('Translation') }}</h3>
                <template v-if="sibling">
                    <Link :href="`/posts/${sibling.id}/edit`" class="flex items-center gap-3 rounded-xl border border-slate-200 p-3 transition hover:border-brand/40">
                        <span class="grid h-9 w-9 shrink-0 place-items-center rounded-lg bg-slate-100 text-[11px] font-normal text-slate-500">{{ sibling.lang === 'zh' ? '中文' : 'EN' }}</span>
                        <span class="min-w-0 flex-1">
                            <span class="block truncate text-[13px] font-semibold text-slate-800">{{ sibling.title }}</span>
                            <span class="text-xs text-slate-400">{{ sibling.status === 'published' ? t('Published') : t('Draft') }}</span>
                        </span>
                        <i class="pi pi-arrow-right text-xs text-slate-300" />
                    </Link>
                </template>
                <p v-else-if="!isNew" class="text-[13px] text-slate-500">{{ t('No {language} version yet.', { language: isZh ? t('English') : t('Chinese') }) }}</p>

                <template v-if="!isNew && !isZh">
                    <Button v-if="abilities.ai" :label="sibling ? t('Translate again with AI') : t('Translate to Chinese (AI)')" icon="pi pi-sparkles" size="small" fluid :loading="translating" @click="confirmTranslate" />
                    <p v-if="!abilities.ai && abilities.ai_configured === false" class="hint">{{ t('AI is not configured. Set GEMINI_API_KEY in .env.') }}</p>
                </template>
                <Link v-if="!sibling && !isNew && languageTarget" :href="languageTarget.href">
                    <Button :label="t('Create {language} manually', { language: otherLanguageName })" icon="pi pi-pencil" size="small" severity="secondary" outlined fluid />
                </Link>
                <p v-if="isNew" class="hint">{{ t('Save the article first to create the {language} version.', { language: otherLanguageName }) }}</p>
            </section>

            <!-- Checklist SEO -->
            <section class="card card-pad">
                <div class="mb-3 flex items-center justify-between">
                    <h3 class="section-title">{{ t('SEO score') }}</h3>
                    <span class="text-lg font-normal" :class="scoreTone">{{ score }}%</span>
                </div>
                <ProgressBar :value="score" :show-value="false" style="height: 6px" />
                <ul class="mt-4 space-y-2">
                    <li v-for="c in checks" :key="c.label" class="flex items-start gap-2.5 text-[13px]">
                        <i class="pi mt-0.5 text-xs" :class="c.ok ? 'pi-check-circle text-emerald-500' : 'pi-circle text-slate-300'" />
                        <span :class="c.ok ? 'text-slate-600' : 'text-slate-500'">{{ c.label }}<span v-if="c.now && !c.ok" class="text-slate-400"> · sekarang {{ c.now }}</span></span>
                    </li>
                </ul>
            </section>
        </aside>
    </div>

    <MediaDialog v-model:visible="media.open" :mode="media.mode" :base-slug="baseSlug" :default-alt="form.title" :initial-file="media.file" @pick="onPick" />
    <PostPreview
        v-model:visible="preview.open"
        :title="form.title"
        :description="form.description"
        :html="preview.html"
        :cover-url="coverPreview || form.cover_url"
        :cover-alt="form.cover_alt"
        :categories="form.tags"
        :pub-date="form.pub_date"
        :author="form.author_name"
        :lang="lang"
        :frontend-url="frontendUrl"
    />

    <Dialog v-model:visible="newCategory.open" modal :header="t('New category')" :style="{ width: '30rem', maxWidth: '96vw' }">
        <form class="space-y-4" @submit.prevent="createCategory">
            <p class="text-sm text-slate-500">{{ t('Both translations are saved in the same category record.') }}</p>
            <div>
                <div class="mb-1.5 flex items-center justify-between gap-3">
                    <label class="field-label !mb-0">{{ t('English name') }}</label>
                    <button v-if="abilities.ai" type="button" class="text-xs font-semibold text-brand hover:underline disabled:opacity-50" :disabled="newCategory.translating === 'en'" @click="translateNewCategory('en', 'zh')">
                        {{ newCategory.translating === 'en' ? t('Translating…') : t('Translate with AI') }}
                    </button>
                </div>
                <InputText v-model="newCategory.name_en" fluid maxlength="60" autofocus />
            </div>
            <div>
                <div class="mb-1.5 flex items-center justify-between gap-3">
                    <label class="field-label !mb-0">{{ t('Chinese name') }}</label>
                    <button v-if="abilities.ai" type="button" class="text-xs font-semibold text-brand hover:underline disabled:opacity-50" :disabled="newCategory.translating === 'zh'" @click="translateNewCategory('zh', 'en')">
                        {{ newCategory.translating === 'zh' ? t('Translating…') : t('Translate with AI') }}
                    </button>
                </div>
                <InputText v-model="newCategory.name_zh" fluid maxlength="60" />
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <Button type="button" :label="t('Cancel')" severity="secondary" outlined @click="newCategory.open = false" />
                <Button type="submit" :label="t('Create category')" icon="pi pi-check" :loading="newCategory.busy" />
            </div>
        </form>
    </Dialog>
</template>
