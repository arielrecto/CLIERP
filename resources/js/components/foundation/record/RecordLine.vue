<script setup lang="ts">
import type { Component } from 'vue';

defineProps<{ icon: Component }>();
</script>

<template>
    <div class="flex items-start gap-3"><component :is="icon" class="mt-1 size-5 shrink-0 text-muted-foreground" /><span class="min-w-0"><slot /></span></div>
</template>
