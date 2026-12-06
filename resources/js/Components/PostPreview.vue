<script setup>
import { computed } from 'vue';
import { useI18n } from '@/lib/i18n';

const props = defineProps({
    visible: { type: Boolean, default: false },
    title: { type: String, default: '' },
    description: { type: String, default: '' },
    html: { type: String, default: '' },
    coverUrl: { type: String, default: '' },
    coverAlt: { type: String, default: '' },
    categories: { type: Array, default: () => [] },
    pubDate: { type: String, default: '' },
    author: { type: String, default: '' },
    lang: { type: String, default: 'en' },
    frontendUrl: { type: String, default: '' },
});

const emit = defineEmits(['update:visible']);
const { t } = useI18n();

const escapeHtml = (value) =>
    String(value ?? '')
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#039;');

const readingMinutes = computed(() => {
    const text = String(props.html ?? '').replace(/<[^>]+>/g, ' ');
    const amount =
        props.lang === 'zh'
            ? (text.match(/\p{Script=Han}/gu) ?? []).length / 400
            : text.trim().split(/\s+/).filter(Boolean).length / 200;
    return Math.max(1, Math.round(amount));
});

const formattedDate = computed(() => {
    if (!props.pubDate) return '';
    const date = new Date(`${String(props.pubDate).slice(0, 10)}T00:00:00Z`);
    return date.toLocaleDateString(props.lang === 'zh' ? 'zh-CN' : 'en-US', {
        year: 'numeric',
        month: 'long',
        day: 'numeric',
        timeZone: 'UTC',
    });
});

const previewDocument = computed(() => {
    const lang = props.lang === 'zh' ? 'zh-CN' : 'en';
    const label = props.lang === 'zh' ? '分钟阅读' : 'min read';
    const categories = props.categories
        .map((category) => `<span class="category">${escapeHtml(category)}</span>`)
        .join('');
    const cover = props.coverUrl
        ? `<figure><img src="${escapeHtml(props.coverUrl)}" alt="${escapeHtml(props.coverAlt || props.title)}"></figure>`
        : '';

    return `<!doctype html>
<html lang="${lang}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<base href="${escapeHtml(props.frontendUrl)}/">
<style>
*{box-sizing:border-box}
body{margin:0;background:#f7f5f2;color:#334155;font-family:"Segoe UI",Roboto,Helvetica,Arial,sans-serif;-webkit-font-smoothing:antialiased}
.hero{background:#0f172a;color:#fff;padding:72px 24px 60px}
.hero-inner,.article,.cover-wrap{width:min(100% - 40px,1080px);margin:0 auto}
.eyebrow{font-size:11px;letter-spacing:.18em;text-transform:uppercase;color:#fca5a5;font-weight:700}
h1{font-size:clamp(2rem,5vw,4.5rem);line-height:1.08;letter-spacing:-.045em;font-weight:400;margin:18px 0 20px;max-width:960px}
.description{font-size:17px;line-height:1.75;color:#cbd5e1;max-width:820px}
.meta{display:flex;flex-wrap:wrap;gap:12px 22px;margin-top:28px;font-size:12px;color:#94a3b8}
.meta strong{color:#fff}
.categories{display:flex;flex-wrap:wrap;gap:8px;margin-bottom:16px}
.category{border:1px solid rgba(255,255,255,.2);background:rgba(255,255,255,.09);color:#fee2e2;border-radius:999px;padding:7px 12px;font-size:10px;letter-spacing:.13em;text-transform:uppercase;font-weight:700}
.cover-wrap{padding-top:32px}
figure{margin:0;background:#e2e8f0;border-radius:22px;overflow:hidden;box-shadow:0 30px 70px -48px rgba(15,23,42,.7)}
figure img{display:block;width:100%;height:auto}
.article{padding:44px 0 72px}
.article-inner{max-width:760px;margin:0 auto;font-size:17px;line-height:1.75;color:#475569}
.article-inner>:first-child{margin-top:0}
.article-inner p,.article-inner ul,.article-inner ol,.article-inner blockquote,.article-inner table,.article-inner pre{margin:1.25rem 0}
.article-inner h2,.article-inner h3,.article-inner h4{color:#0f172a;font-weight:500;letter-spacing:-.025em}
.article-inner h2{font-size:2rem;margin:2.8rem 0 1rem}
.article-inner h3{font-size:1.55rem;margin:2.2rem 0 .9rem}
.article-inner h4{font-size:1.2rem;margin:1.8rem 0 .75rem}
.article-inner strong{color:#1e293b;font-weight:600}
.article-inner [style*="color"] strong,.article-inner strong [style*="color"]{color:inherit}
.article-inner a{color:#c62a27;text-decoration:underline;text-underline-offset:3px}
.article-inner img{max-width:100%;height:auto;border-radius:16px;margin:2rem auto;display:block}
.article-inner img.img-left{float:left;max-width:45%;margin:.35rem 1.5rem 1rem 0}
.article-inner img.img-right{float:right;max-width:45%;margin:.35rem 0 1rem 1.5rem}
.article-inner blockquote{margin-left:0;padding:1.2rem 1.4rem;border-left:3px solid #c62a27;background:#fff;border-radius:0 14px 14px 0;font-style:italic}
.article-inner table{display:block;width:100%;overflow:auto;border-collapse:collapse}
.article-inner th,.article-inner td{border:1px solid #e2e8f0;padding:.7rem .85rem;text-align:left}
.article-inner th{background:#f8fafc;color:#334155}
.article-inner mark{border-radius:.2rem;padding:0 .15rem}
.article-inner::after{content:"";display:block;clear:both}
@media(max-width:640px){.hero{padding:52px 18px 40px}.hero-inner,.article,.cover-wrap{width:calc(100% - 28px)}.article{padding-top:30px}.article-inner{font-size:16px;line-height:1.72}.article-inner img.img-left,.article-inner img.img-right{float:none;max-width:100%;margin:1.5rem auto}}
</style>
</head>
<body>
<header class="hero">
  <div class="hero-inner">
    <div class="eyebrow">${t('Preview mode')}</div>
    <div class="categories">${categories}</div>
    <h1>${escapeHtml(props.title || t('Untitled'))}</h1>
    <p class="description">${escapeHtml(props.description)}</p>
    <div class="meta">
      <span>${t('Written by')} <strong>${escapeHtml(props.author)}</strong></span>
      <span>${escapeHtml(formattedDate.value)}</span>
      <span>${readingMinutes.value} ${label}</span>
    </div>
  </div>
</header>
${cover ? `<div class="cover-wrap">${cover}</div>` : ''}
<main class="article">
  <article class="article-inner">${props.html}</article>
</main>
</body>
</html>`;
});
</script>

<template>
    <Dialog
        :visible="visible"
        modal
        :show-header="false"
        :style="{ width: '96vw', maxWidth: '1400px', height: '94vh' }"
        :pt="{ content: { style: 'padding:0;height:calc(94vh - 1rem)' } }"
        @update:visible="(value) => emit('update:visible', value)"
    >
        <div class="flex h-full flex-col overflow-hidden rounded-2xl bg-slate-900">
            <div class="flex min-h-14 flex-wrap items-center gap-3 border-b border-white/10 px-4 py-2 text-white sm:px-5">
                <Tag :value="t('Preview mode')" severity="danger" />
                <span class="text-xs text-slate-400">{{ t('Current changes are not published.') }}</span>
                <div class="flex-1" />
                <Button :label="t('Close preview')" icon="pi pi-times" size="small" severity="secondary" outlined @click="emit('update:visible', false)" />
            </div>
            <iframe
                :srcdoc="previewDocument"
                :title="t('Article preview')"
                sandbox=""
                referrerpolicy="no-referrer"
                class="min-h-0 flex-1 border-0 bg-[#f7f5f2]"
            />
        </div>
    </Dialog>
</template>
