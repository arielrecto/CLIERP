<script setup lang="ts">
import type { HTMLAttributes } from 'vue';

defineOptions({
    inheritAttrs: false,
});

type Props = {
    className?: HTMLAttributes['class'];
};

defineProps<Props>();
</script>

<template>
    <!-- The logo is transparent with dark-green and pink lettering; a cream plate keeps it readable in dark mode. -->
    <img
        src="/images/clierp-logo.png"
        alt="CLIERP"
        :class="['rounded-lg object-contain dark:bg-[#FDF9F2]', className]"
        v-bind="$attrs"
    />
</template>
