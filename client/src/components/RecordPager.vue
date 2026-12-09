<script setup lang="ts">
defineProps<{ page: number; last: number; total: number; busy?: boolean }>()
defineEmits<{ change: [page: number] }>()
</script>
<template>
  <nav aria-label="Record pages" class="mt-5 flex flex-wrap items-center gap-3">
    <span class="muted text-xs">{{ total }} records · {{ page }} / {{ last }}</span
    ><button class="secondary" :disabled="busy || page <= 1" @click="$emit('change', page - 1)">
      Previous page</button
    ><button class="secondary" :disabled="busy || page >= last" @click="$emit('change', page + 1)">
      Next page
    </button>
  </nav>
</template>
