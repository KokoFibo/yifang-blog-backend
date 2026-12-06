<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { gsap } from 'gsap';
import { useI18n } from '@/lib/i18n';

const props = defineProps({
    imageUrl: { type: String, default: '' },
    subtitleEn: { type: String, default: '' },
    subtitleZh: { type: String, default: '' },
    textColor: { type: String, default: '#ffffff' },
    desktopFontSize: { type: Number, default: 56 },
    tabletFontSize: { type: Number, default: 42 },
    mobileFontSize: { type: Number, default: 28 },
    fontWeight: { type: String, default: 'bold' },
    textAlign: { type: String, default: 'center' },
    verticalPosition: { type: String, default: 'center' },
    maxWidth: { type: Number, default: 80 },
    lineHeight: { type: Number, default: 120 },
    letterSpacing: { type: Number, default: 0 },
    outlineColor: { type: String, default: '#000000' },
    outlineWidth: { type: Number, default: 0 },
    shadowEnabled: { type: Boolean, default: true },
    shadowIntensity: { type: Number, default: 60 },
    animationType: { type: String, default: 'fade-up' },
    animationDuration: { type: Number, default: 800 },
    animationDelay: { type: Number, default: 200 },
    animationEasing: { type: String, default: 'power2.out' },
    imageFocus: { type: String, default: 'center' },
    snowEnabled: { type: Boolean, default: false },
});

const { t } = useI18n();
const language = ref('en');
const subtitle = ref();
const snowLayer = ref();
let replayTimer;

const subtitleText = computed(() => {
    if (language.value === 'zh') return props.subtitleZh || props.subtitleEn;
    return props.subtitleEn || props.subtitleZh;
});

const isZh = computed(() => language.value === 'zh');
const words = computed(() =>
    isZh.value ? Array.from(subtitleText.value) : subtitleText.value.split(/\s+/).filter(Boolean),
);

const containerStyle = computed(() => ({
    alignItems:
        props.verticalPosition === 'top'
            ? 'flex-start'
            : props.verticalPosition === 'bottom'
              ? 'flex-end'
              : 'center',
    justifyContent:
        props.textAlign === 'left'
            ? 'flex-start'
            : props.textAlign === 'right'
              ? 'flex-end'
              : 'center',
}));

const textStyle = computed(() => ({
    color: props.textColor,
    '--hero-mobile-size': `${props.mobileFontSize}px`,
    '--hero-tablet-size': `${props.tabletFontSize}px`,
    '--hero-desktop-size': `${props.desktopFontSize}px`,
    fontWeight:
        ({
            regular: 400,
            medium: 500,
            bold: 700,
            extrabold: 800,
        })[props.fontWeight] ?? 700,
    textAlign: props.textAlign,
    maxWidth: `${props.maxWidth}%`,
    lineHeight: `${props.lineHeight}%`,
    letterSpacing: `${props.letterSpacing}px`,
    WebkitTextStroke:
        props.outlineWidth > 0
            ? `${props.outlineWidth}px ${props.outlineColor}`
            : undefined,
    paintOrder: 'stroke fill',
    textShadow: props.shadowEnabled
        ? `0 4px 18px rgba(0,0,0,${props.shadowIntensity / 100})`
        : 'none',
}));

const imageStyle = computed(() => ({
    objectPosition:
        props.imageFocus === 'top'
            ? 'center top'
            : props.imageFocus === 'bottom'
              ? 'center bottom'
              : 'center center',
}));

function clearSnow() {
    if (!snowLayer.value) return;
    gsap.killTweensOf(snowLayer.value.querySelectorAll('.preview-snowflake'));
    snowLayer.value.replaceChildren();
}

function startSnow() {
    clearSnow();
    if (!snowLayer.value || !props.snowEnabled) return;
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;

    const height = snowLayer.value.clientHeight || 400;
    for (let i = 0; i < 55; i++) {
        const flake = document.createElement('span');
        const size = 2 + Math.random() * 4;
        flake.className =
            'preview-snowflake pointer-events-none absolute rounded-full bg-white/85';
        flake.style.width = `${size}px`;
        flake.style.height = `${size}px`;
        flake.style.left = `${Math.random() * 100}%`;
        flake.style.top = '-10px';
        snowLayer.value.appendChild(flake);
        gsap.set(flake, { opacity: 0.35 + Math.random() * 0.5 });
        gsap.to(flake, {
            y: height + 20,
            x: `+=${-35 + Math.random() * 70}`,
            rotation: Math.random() * 360,
            duration: 5 + Math.random() * 7,
            delay: Math.random() * 6,
            repeat: -1,
            ease: 'none',
        });
    }
}

async function playAnimation() {
    window.clearTimeout(replayTimer);
    await nextTick();
    const element = subtitle.value;
    if (!element) return;

    clearSnow();
    gsap.killTweensOf(element);
    gsap.killTweensOf(element.querySelectorAll('.preview-word'));
    gsap.set(element, {
        clearProps: 'opacity,transform,filter,clipPath',
    });
    startSnow();

    if (props.animationType === 'none') return;
    const duration = props.animationDuration / 1000;
    const delay = props.animationDelay / 1000;
    const ease = props.animationEasing;

    if (props.animationType === 'word-reveal') {
        gsap.fromTo(
            element.querySelectorAll('.preview-word'),
            { opacity: 0, y: 20 },
            { opacity: 1, y: 0, duration, delay, ease, stagger: 0.06 },
        );
        return;
    }

    if (props.animationType === 'typewriter') {
        gsap.fromTo(
            element,
            { clipPath: 'inset(0 100% 0 0)' },
            { clipPath: 'inset(0 0% 0 0)', duration, delay, ease: 'none' },
        );
        return;
    }

    const from = {
        'fade-in': { opacity: 0 },
        'fade-up': { opacity: 0, y: 42 },
        'fade-down': { opacity: 0, y: -42 },
        'slide-left': { opacity: 0, x: -72 },
        'slide-right': { opacity: 0, x: 72 },
        'zoom-in': { opacity: 0, scale: 0.82 },
        'blur-reveal': { opacity: 0, filter: 'blur(14px)' },
    }[props.animationType] ?? { opacity: 0, y: 24 };

    gsap.fromTo(
        element,
        from,
        {
            opacity: 1,
            x: 0,
            y: 0,
            scale: 1,
            filter: 'blur(0px)',
            duration,
            delay,
            ease,
        },
    );
}

watch(
    () => [
        props.imageUrl,
        subtitleText.value,
        props.textColor,
        props.desktopFontSize,
        props.tabletFontSize,
        props.mobileFontSize,
        props.fontWeight,
        props.textAlign,
        props.verticalPosition,
        props.maxWidth,
        props.lineHeight,
        props.letterSpacing,
        props.outlineColor,
        props.outlineWidth,
        props.shadowEnabled,
        props.shadowIntensity,
        props.animationType,
        props.animationDuration,
        props.animationDelay,
        props.animationEasing,
        props.imageFocus,
        props.snowEnabled,
    ],
    () => {
        window.clearTimeout(replayTimer);
        replayTimer = window.setTimeout(playAnimation, 120);
    },
);

onMounted(playAnimation);
onBeforeUnmount(() => {
    window.clearTimeout(replayTimer);
    clearSnow();
});

defineExpose({ play: playAnimation });
</script>

<template>
    <div class="overflow-hidden rounded-xl border border-slate-200 bg-slate-950">
        <div class="flex flex-wrap items-center gap-2 border-b border-white/10 bg-slate-900 px-3 py-2 text-white">
            <span class="text-xs font-semibold">{{ t('Live preview') }}</span>
            <SelectButton
                v-model="language"
                :options="[
                    { label: 'EN', value: 'en' },
                    { label: '中文', value: 'zh' },
                ]"
                option-label="label"
                option-value="value"
                :allow-empty="false"
                size="small"
            />
            <div class="flex-1" />
            <Button :label="t('Replay')" icon="pi pi-refresh" size="small" text severity="secondary" @click="playAnimation" />
        </div>
        <div class="relative aspect-video overflow-hidden bg-slate-900">
            <img
                v-if="imageUrl"
                :src="imageUrl"
                alt=""
                class="absolute inset-0 h-full w-full object-cover"
                :style="imageStyle"
            />
            <div v-else class="absolute inset-0 grid place-items-center text-sm text-slate-500">
                {{ t('Choose a hero image to preview.') }}
            </div>
            <div ref="snowLayer" class="pointer-events-none absolute inset-0 overflow-hidden"></div>
            <div class="pointer-events-none absolute inset-0 flex p-6 sm:p-9" :style="containerStyle">
                <p
                    ref="subtitle"
                    class="hero-preview-subtitle whitespace-pre-wrap"
                    :class="isZh ? 'break-words' : ''"
                    :style="textStyle"
                >
                    <template v-if="animationType === 'word-reveal'">
                        <span
                            v-for="(word, index) in words"
                            :key="`${word}-${index}`"
                            class="preview-word inline-block"
                            :class="isZh ? '' : 'mr-[0.25em]'"
                        >
                            {{ word }}
                        </span>
                    </template>
                    <template v-else>{{ subtitleText }}</template>
                </p>
            </div>
        </div>
    </div>
</template>

<style scoped>
.hero-preview-subtitle {
    font-size: var(--hero-mobile-size);
}

@media (min-width: 768px) {
    .hero-preview-subtitle {
        font-size: var(--hero-tablet-size);
    }
}

@media (min-width: 1024px) {
    .hero-preview-subtitle {
        font-size: var(--hero-desktop-size);
    }
}
</style>
