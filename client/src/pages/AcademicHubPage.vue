<script setup lang="ts">
import { computed } from 'vue'
import { useAuth } from '../stores/auth'
import { resources, groups } from '../academic'
import { ArrowUpRight } from '@lucide/vue'
const props = defineProps<{ group: keyof typeof groups }>()
const auth = useAuth()
const available = computed(() =>
  resources.filter((r) => r.group === props.group && auth.can(r.permission + '.view')),
)
</script>
<template>
  <div class="page-heading">
    <div>
      <p class="eyebrow">Academic workspace</p>
      <h1 tabindex="-1">{{ groups[group].title }}</h1>
      <p class="muted mt-2">{{ groups[group].description }}</p>
    </div>
  </div>
  <ol v-if="group === 'enrollments'" class="panel mb-6 grid gap-3 text-sm sm:grid-cols-3">
    <li>
      <b>1. Program admission</b>
      <p class="muted">Record the student’s program.</p>
    </li>
    <li>
      <b>2. Section membership</b>
      <p class="muted">Choose the semester and section.</p>
    </li>
    <li>
      <b>3. Course enrollment</b>
      <p class="muted">Enroll in the matching offering.</p>
    </li>
  </ol>
  <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
    <RouterLink
      v-if="group === 'profiles' && auth.can('users.view', 'global')"
      to="/accounts"
      class="panel block hover:border-brand-700"
      ><h2 class="flex justify-between text-lg font-semibold">
        User accounts<ArrowUpRight :size="18" />
      </h2>
      <p class="muted mt-3">
        Create accounts, update account details and reset credentials.
      </p></RouterLink
    >
    <RouterLink
      v-for="r in available"
      :key="r.key"
      :to="`/academic/${r.key}`"
      class="panel block hover:border-brand-700"
      ><h2 class="flex justify-between gap-3 text-lg font-semibold">
        {{ r.title }}<ArrowUpRight :size="18" />
      </h2>
      <p class="muted mt-3">{{ r.description }}</p></RouterLink
    >
  </div>
</template>
