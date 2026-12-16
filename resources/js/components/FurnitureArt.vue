<script setup lang="ts">
// Mebel turi kartasidagi illyustratsiya (Bosh-desktop preview SVG’lari). Noma’lum tur — shkaf.
defineProps<{ slug: string; width?: number; height?: number }>();
</script>

<template>
    <svg :width="width ?? 150" :height="height ?? 110" viewBox="0 0 150 110" aria-hidden="true">
        <template v-if="slug === 'oshxona'">
            <rect x="10" y="8" width="130" height="34" rx="3" class="fill-ill-glass" />
            <path d="M53 8v34M96 8v34" class="stroke-ill-glass-line" stroke-width="2" />
            <rect x="10" y="62" width="130" height="46" rx="3" class="fill-ill-oak" />
            <rect x="6" y="56" width="138" height="8" rx="2" class="fill-walnut" />
            <path d="M53 64v44M96 64v44" class="stroke-ill-grain" stroke-width="2" />
            <rect x="62" y="48" width="26" height="8" rx="2" class="fill-ill-steel" />
        </template>
        <template v-else-if="slug === 'yotoqxona' || slug === 'bolalar-xonasi'">
            <rect x="96" y="10" width="46" height="98" rx="3" class="fill-ill-oak" />
            <path d="M119 10v98" class="stroke-ill-grain" stroke-width="2" />
            <rect x="8" y="52" width="80" height="40" rx="4" class="fill-ill-fasad" />
            <rect x="8" y="40" width="14" height="62" rx="3" class="fill-wood-frame" />
            <rect x="26" y="56" width="24" height="12" rx="4" class="fill-white" />
            <rect x="8" y="88" width="80" height="14" rx="3" class="fill-wood-frame" />
        </template>
        <template v-else-if="slug === 'ofis'">
            <rect x="12" y="10" width="56" height="98" rx="3" class="fill-ill-graphite" />
            <path d="M12 42h56M12 74h56" class="stroke-ill-graphite-line" stroke-width="2" />
            <rect x="78" y="58" width="64" height="8" rx="2" class="fill-ill-oak" />
            <rect x="82" y="66" width="6" height="42" class="fill-walnut" />
            <rect x="132" y="66" width="6" height="42" class="fill-walnut" />
            <rect x="96" y="36" width="30" height="20" rx="2" class="fill-ill-glass" />
        </template>
        <template v-else>
            <rect x="25" y="8" width="100" height="100" rx="3" class="fill-ill-oak" />
            <rect x="30" y="14" width="44" height="94" class="fill-ill-oak-light" />
            <rect x="76" y="14" width="44" height="94" class="fill-ill-glass" />
            <path d="M76 14l44 94" class="stroke-white" stroke-opacity=".5" stroke-width="6" />
            <rect x="25" y="4" width="100" height="6" rx="2" class="fill-wood-frame" />
        </template>
    </svg>
</template>
