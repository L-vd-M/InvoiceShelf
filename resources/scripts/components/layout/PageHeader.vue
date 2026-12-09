<template>
  <div class="flex flex-wrap justify-between gap-y-3">
    <div class="min-w-0">
      <h3 class="text-2xl font-bold text-left text-heading">
        {{ title }}
      </h3>
      <slot />
    </div>
    <div class="flex flex-wrap items-center gap-y-2">
      <slot name="actions" />
    </div>
  </div>
</template>

<script setup lang="ts">
interface Props {
  title: string
}

defineProps<Props>()
</script>
