<script setup lang="ts">
import type { Answer, StudentQuestion } from '../lib/delivery'
const props = defineProps<{ question: StudentQuestion; modelValue: Answer; disabled: boolean }>(),
  emit = defineEmits<{ 'update:modelValue': [Answer] }>()
function choice(id: number) {
  const current = Array.isArray(props.modelValue) ? (props.modelValue as number[]) : []
  emit(
    'update:modelValue',
    props.question.allow_multiple
      ? current.includes(id)
        ? current.filter((i) => i !== id)
        : [...current, id]
      : [id],
  )
}
function selected(id: number) {
  return Array.isArray(props.modelValue) && (props.modelValue as number[]).includes(id)
}
function right(left: number): string {
  const pairs = Array.isArray(props.modelValue)
    ? (props.modelValue as { left_item_id: number; right_item_id: number }[])
    : []
  return String(pairs.find((p) => p.left_item_id === left)?.right_item_id ?? '')
}
function match(left: number, event: Event) {
  const value = (event.target as HTMLSelectElement).value
  const pairs = Array.isArray(props.modelValue)
    ? (props.modelValue as { left_item_id: number; right_item_id: number }[])
    : []
  const next = pairs.filter((p) => p.left_item_id !== left)
  if (value) next.push({ left_item_id: left, right_item_id: Number(value) })
  emit('update:modelValue', next)
}
function used(rightId: number, leftId: number) {
  return (
    !props.question.allow_right_reuse &&
    Array.isArray(props.modelValue) &&
    (props.modelValue as { left_item_id: number; right_item_id: number }[]).some(
      (p) => p.right_item_id === rightId && p.left_item_id !== leftId,
    )
  )
}
</script>
<template>
  <fieldset :disabled="disabled" class="space-y-4">
    <legend class="sr-only">Your answer to question {{ question.position }}</legend>
    <template v-if="question.type === 'mcq'"
      ><p class="muted text-xs">
        {{
          question.allow_multiple
            ? 'Select all options you intend to answer.'
            : 'Select one option.'
        }}
      </p>
      <label
        v-for="option in question.options"
        :key="option.id"
        class="!mb-0 flex cursor-pointer items-start gap-3 rounded-lg border border-slate-200 p-4"
        :for="`answer-${question.attempt_question_id}-option-${option.id}`"
        ><input
          :id="`answer-${question.attempt_question_id}-option-${option.id}`"
          :type="question.allow_multiple ? 'checkbox' : 'radio'"
          :name="`answer-${question.attempt_question_id}`"
          class="mt-1 !w-5 shrink-0"
          :checked="selected(option.id)"
          @change="choice(option.id)"
        /><span class="whitespace-pre-wrap break-words">{{ option.body }}</span></label
      ><button type="button" class="secondary" @click="emit('update:modelValue', [])">
        Clear selection
      </button></template
    >
    <div v-else-if="question.type === 'true_false'">
      <label :for="`boolean-${question.attempt_question_id}`">Your answer</label
      ><select
        :id="`boolean-${question.attempt_question_id}`"
        :value="modelValue === null ? '' : String(modelValue)"
        @change="
          emit(
            'update:modelValue',
            ($event.target as HTMLSelectElement).value === ''
              ? null
              : ($event.target as HTMLSelectElement).value === 'true',
          )
        "
      >
        <option value="">Unanswered</option>
        <option value="true">True</option>
        <option value="false">False</option>
      </select>
    </div>
    <template v-else-if="question.type === 'matching'"
      ><p class="muted text-xs">
        Partial answers are allowed.
        {{
          question.allow_right_reuse
            ? 'Right items may be reused.'
            : 'Use a right item at most once.'
        }}
      </p>
      <div v-for="left in question.left" :key="left.id">
        <label
          :for="`match-${question.attempt_question_id}-${left.id}`"
          class="whitespace-pre-wrap break-words"
          >{{ left.position }}. {{ left.body }}</label
        ><select
          :id="`match-${question.attempt_question_id}-${left.id}`"
          :value="right(left.id)"
          @change="match(left.id, $event)"
        >
          <option value="">Unanswered</option>
          <option
            v-for="item in question.right"
            :key="item.id"
            :value="item.id"
            :disabled="used(item.id, left.id)"
          >
            {{ item.position }}. {{ item.body }}
          </option>
        </select>
      </div></template
    >
    <div v-else>
      <label :for="`text-${question.attempt_question_id}`">{{
        question.type === 'essay' ? 'Essay response' : 'Short answer'
      }}</label
      ><textarea
        :id="`text-${question.attempt_question_id}`"
        :value="typeof modelValue === 'string' ? modelValue : ''"
        :rows="question.type === 'essay' ? 10 : 5"
        maxlength="100000"
        spellcheck="false"
        @input="emit('update:modelValue', ($event.target as HTMLTextAreaElement).value)"
      />
      <p class="muted mt-2 text-xs">
        {{ typeof modelValue === 'string' ? modelValue.length : 0 }} / 100000 characters. Whitespace
        is preserved.
      </p>
    </div>
  </fieldset>
</template>
