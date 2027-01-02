<script setup lang="ts">
// "Muammo bor" eslatmasi; `link` — sahifada boshqa nizo tugmasi bo‘lmasa (kutish va to‘lov holatlari, usta paneli).
import { Link } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import Icon from '@/components/ui/Icon.vue';

defineProps<{ orderId: number; link: boolean }>();
</script>

<template>
    <section class="card flex items-start gap-3 bg-sand-100">
        <span class="mt-0.5 text-oak"><Icon name="alert" /></span>
        <div class="flex min-w-0 flex-1 flex-col gap-2.5">
            <p class="muted text-[13.5px] leading-normal">{{ trans('track.problem_hint') }}</p>
            <Link v-if="link" :href="`/buyurtma/${orderId}/nizo`" class="btn btn-d h-11 self-start no-underline">{{ trans('track.problem') }}</Link>
        </div>
    </section>
</template>
