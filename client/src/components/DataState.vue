<script setup lang="ts">
defineProps<{ loading?: boolean; error?: string; empty?: boolean }>()
defineEmits<{ retry: [] }>()
</script>
<template>
  <div v-if="loading" role="status" aria-live="polite" class="panel space-y-3">
    <span class="sr-only">Loading records</span>
    <div
      v-for="n in 3"
      :key="n"
      class="h-10 animate-pulse motion-reduce:animate-none rounded bg-slate-100"
      aria-hidden="true"
    />
  </div>
  <div v-else-if="error" role="alert" class="panel border-red-200">
    <p class="font-medium text-red-800">{{ error }}</p>
    <button class="secondary mt-4" @click="$emit('retry')">Retry request</button>
  </div>
  <div v-else-if="empty" class="panel text-center">
    <p class="font-medium">No records to show</p>
    <p class="muted mt-2">
      Records will appear here when they are available within your permissions.
    </p>
  </div>
  <slot v-else />
</template>
