<script setup lang="ts">
import { computed, ref, watch } from "vue";
import { get, qs, upload } from "@/lib/http";
import { useNotify } from "@/composables/useNotify";
import { bytes } from "@/lib/format";
import { useI18n } from "@/lib/i18n";

export interface PickedImage {
  id: number;
  url: string;
  previewUrl?: string;
  alt: string;
  align: "left" | "center" | "right";
  /** untuk gambar di dalam artikel */
  inlineUrl: string;
  inlineWidth: number;
  inlineHeight: number;
  inlineSrcset: string | null;
  /** untuk sampul */
  srcset: string | null;
  ogUrl: string | null;
}

const props = defineProps<{
  visible: boolean;
  mode: "inline" | "cover" | "og";
  /** nama dasar file (ASCII) dari slug artikel; kosong = belum bisa mengunggah */
  baseSlug: string;
  defaultAlt?: string;
  uploadContext?: "editor" | "media" | "hero";
  /** file yang ditempel/diseret ke editor (membuka dialog langsung di tab unggah) */
  initialFile?: File | null;
}>();
const emit = defineEmits<{ (e: "update:visible", v: boolean): void; (e: "pick", img: PickedImage): void }>();

const notify = useNotify();
const { t } = useI18n();
const tab = ref("0");
const file = ref<File | null>(null);
const preview = ref("");
const alt = ref("");
const align = ref<"left" | "center" | "right">("center");
const busy = ref(false);
const fileInput = ref<HTMLInputElement>();

const library = ref<any[]>([]);
const loadingLib = ref(false);
const q = ref("");
const selected = ref<any>(null);

const titles = computed(() => ({ inline: t("Insert image"), cover: t("Cover image"), og: t("OG image (social media)") }));
const needsAlt = computed(() => props.mode !== "og");
const alignOptions = computed(() => [
  { l: `◧ ${t("Left")}`, v: "left" },
  { l: `▣ ${t("Center")}`, v: "center" },
  { l: `◨ ${t("Right")}`, v: "right" },
]);

watch(
  () => props.visible,
  (v) => {
    if (!v) return;
    tab.value = "0";
    file.value = null;
    preview.value = "";
    selected.value = null;
    alt.value = props.defaultAlt ?? "";
    align.value = "center";
    if (props.initialFile) setFile(props.initialFile);
  }
);

function setFile(f: File) {
  if (!f.type.startsWith("image/")) return notify.warn(t("File must be an image."));
  file.value = f;
  if (preview.value) URL.revokeObjectURL(preview.value);
  preview.value = URL.createObjectURL(f);
}
function onPick(e: Event) {
  const f = (e.target as HTMLInputElement).files?.[0];
  if (f) setFile(f);
  (e.target as HTMLInputElement).value = "";
}
function onDrop(e: DragEvent) {
  const f = e.dataTransfer?.files?.[0];
  if (f) setFile(f);
}

async function loadLibrary() {
  loadingLib.value = true;
  try {
    library.value = (await get(`/ajax/media${qs({ q: q.value, limit: 36, kind: props.mode === "og" ? "og" : undefined })}`)).items;
  } catch (e) {
    notify.err(e);
  } finally {
    loadingLib.value = false;
  }
}
watch(tab, (t) => t === "1" && !library.value.length && loadLibrary());
let timer: number | undefined;
watch(q, () => {
  window.clearTimeout(timer);
  timer = window.setTimeout(loadLibrary, 300);
});

/** Pilih varian <=1200px dari srcset untuk gambar di dalam artikel. */
function inlineFrom(m: any) {
  const parts = String(m.srcset ?? "")
    .split(/,\s*/)
    .map((p) => p.trim().split(" "))
    .filter((p) => p.length === 2)
    .map(([url, w]) => ({ url, w: parseInt(w, 10) }));
  const width = m.width ?? 0;
  const v1200 = width > 1200 ? parts.find((p) => p.w === 1200) : undefined;
  const inlineWidth = v1200 ? 1200 : width;
  const set = parts.filter((p) => p.w <= inlineWidth && (v1200 || p.url !== m.url));
  if (!v1200 && m.url) set.push({ url: m.url, w: width });
  return {
    inlineUrl: v1200 ? v1200.url : m.url,
    inlineWidth,
    inlineHeight: m.height && width ? Math.round((inlineWidth * m.height) / width) : 0,
    inlineSrcset: set.length > 1 ? set.map((p) => `${p.url} ${p.w}w`).join(", ") : null,
  };
}

function finish(m: any, inline?: Partial<PickedImage>) {
  emit("pick", {
    id: m.id,
    url: m.url,
    previewUrl: m.preview_url ?? m.url,
    alt: alt.value.trim(),
    align: align.value,
    inlineUrl: inline?.inlineUrl ?? m.url,
    inlineWidth: inline?.inlineWidth ?? m.width ?? 0,
    inlineHeight: inline?.inlineHeight ?? m.height ?? 0,
    inlineSrcset: inline?.inlineSrcset ?? null,
    srcset: m.srcset ?? null,
    ogUrl: m.og_url ?? null,
  });
  emit("update:visible", false);
}

async function doUpload() {
  if (!file.value) return;
  if (!props.baseSlug) return notify.warn(t("Enter the article title first so the image filename follows the title."));
  if (needsAlt.value && !alt.value.trim()) return notify.warn(t("Enter alt text for SEO."));
  busy.value = true;
  try {
    const fd = new FormData();
    fd.append("file", file.value);
    fd.append("kind", props.mode);
    fd.append("slug", props.baseSlug);
    fd.append("alt", alt.value);
    fd.append("context", props.uploadContext ?? "editor");
    const m = await upload("/ajax/media", fd);
    const saved = Math.max(0, Math.round((1 - m.bytes_out / m.bytes_in) * 100));
    notify.ok(`${bytes(m.bytes_in)} → ${bytes(m.bytes_out)} WebP (${saved}% ${t("saved")})`, t("Image uploaded"));
    finish(m, { inlineUrl: m.inline_url, inlineWidth: m.inline_width, inlineHeight: m.inline_height, inlineSrcset: m.inline_srcset });
  } catch (e) {
    notify.err(e);
  } finally {
    busy.value = false;
  }
}

function useSelected() {
  const m = selected.value;
  if (!m) return;
  if (needsAlt.value && !alt.value.trim()) alt.value = m.alt ?? "";
  if (needsAlt.value && !alt.value.trim()) return notify.warn(t("Enter alt text for SEO."));
  finish(m, props.mode === "inline" ? inlineFrom(m) : undefined);
}
</script>

<template>
  <Dialog :visible="visible" modal :header="titles[mode]" :style="{ width: '54rem', maxWidth: '96vw' }" @update:visible="(v) => emit('update:visible', v)">
    <Tabs v-model:value="tab">
      <TabList>
        <Tab value="0"><i class="pi pi-upload mr-2" />{{ t("Upload new") }}</Tab>
        <Tab value="1"><i class="pi pi-images mr-2" />{{ t("Library") }}</Tab>
      </TabList>
      <TabPanels class="!px-0 !pb-0">
        <TabPanel value="0">
          <Message v-if="!baseSlug" severity="warn" :closable="false" class="mb-4"><span class="text-xs">{{ t("Choose an article title first: the file name follows the title.") }}</span></Message>
          <div
            class="flex min-h-[12rem] cursor-pointer flex-col items-center justify-center rounded-xl border-2 border-dashed border-slate-200 bg-slate-50 p-4 text-center transition hover:border-brand/50"
            @click="fileInput?.click()"
            @dragover.prevent
            @drop.prevent="onDrop"
          >
            <img v-if="preview" :src="preview" alt="" class="max-h-48 rounded-lg" />
            <template v-else>
              <i class="pi pi-cloud-upload mb-2 text-3xl text-slate-300" />
              <p class="text-[13px] font-semibold text-slate-600">{{ t("Click or drag an image here") }}</p>
              <p class="hint mt-1">{{ t("JPG, PNG, WebP, GIF, AVIF · max 12 MB · converted to WebP") }}</p>
            </template>
          </div>
          <input ref="fileInput" type="file" accept="image/jpeg,image/png,image/webp,image/gif,image/avif" class="hidden" @change="onPick" />

          <div class="mt-4 space-y-4">
            <div v-if="needsAlt">
              <label class="field-label">{{ t("Alt text (image description and file name)") }}</label>
              <InputText v-model="alt" class="w-full" maxlength="200" :placeholder="t('e.g. Product assembly diagram')" />
            </div>
            <div v-if="mode === 'inline'">
              <label class="field-label">{{ t("Position") }}</label>
              <SelectButton v-model="align" :options="alignOptions" option-label="l" option-value="v" :allow-empty="false" />
            </div>
            <p v-if="mode === 'og'" class="hint">{{ t("Image cropped automatically to 1200×630 px.") }}</p>
          </div>
          <div class="mt-5 flex justify-end"><Button :label="mode === 'inline' ? t('Upload & insert') : t('Upload & use')" icon="pi pi-check" :disabled="!file" :loading="busy" @click="doUpload" /></div>
        </TabPanel>

        <TabPanel value="1">
          <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
            <IconField><InputIcon class="pi pi-search" /><InputText v-model="q" :placeholder="t('Search…')" class="w-full sm:w-64" /></IconField>
            <span v-if="mode === 'og'" class="hint">{{ t("Showing previously uploaded OG images.") }}</span>
          </div>
          <div v-if="loadingLib" class="grid grid-cols-3 gap-3 sm:grid-cols-4 md:grid-cols-6"><Skeleton v-for="n in 12" :key="n" height="5.5rem" /></div>
          <p v-else-if="!library.length" class="py-10 text-center text-slate-400">{{ t("No images yet.") }}</p>
          <div v-else class="grid max-h-[22rem] grid-cols-3 gap-3 overflow-y-auto pr-1 sm:grid-cols-4 md:grid-cols-6">
            <button
              v-for="m in library"
              :key="m.id"
              class="aspect-[4/3] cursor-pointer overflow-hidden rounded-lg ring-2 transition"
              :class="selected?.id === m.id ? 'ring-brand' : 'ring-transparent hover:ring-slate-300'"
              @click="(selected = m), (alt = alt || m.alt || '')"
            >
              <img :src="m.preview_url ?? m.url" :srcset="m.preview_srcset ?? undefined" :alt="m.alt ?? ''" loading="lazy" class="h-full w-full object-cover" />
            </button>
          </div>
          <div v-if="selected" class="mt-4 space-y-4 border-t border-slate-100 pt-4">
            <div v-if="needsAlt">
              <label class="field-label">{{ t("Alt text") }}</label>
              <InputText v-model="alt" class="w-full" maxlength="200" />
            </div>
            <div v-if="mode === 'inline'">
              <label class="field-label">{{ t("Position") }}</label>
              <SelectButton v-model="align" :options="alignOptions" option-label="l" option-value="v" :allow-empty="false" />
            </div>
          </div>
          <div class="mt-5 flex justify-end"><Button :label="t('Use this image')" icon="pi pi-check" :disabled="!selected" @click="useSelected" /></div>
        </TabPanel>
      </TabPanels>
    </Tabs>
  </Dialog>
</template>
