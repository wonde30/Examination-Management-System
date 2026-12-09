<script setup lang="ts">
defineProps<{ code: string; title: string; body: string }>()
</script>
<template>
  <section class="panel mx-auto mt-12 max-w-xl text-center">
    <p class="eyebrow">{{ code }}</p>
    <h1 tabindex="-1">{{ title }}</h1>
    <p class="muted my-5">{{ body }}</p>
    <RouterLink class="primary" to="/">Return to overview</RouterLink>
    <p class="muted mt-5 text-xs">
      For a connection failure, refresh the browser after verifying the API configuration.
    </p>
  </section>
</template>
