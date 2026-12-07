<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { client } from '@/scripts/api/client'
import { API } from '@/scripts/api/endpoints'

interface EmailLogRow {
  id: number
  to: string
  subject: string
  delivery_status: string | null
  delivery_detail: string | null
  created_at: string
}

const props = defineProps<{
  type: 'invoice' | 'estimate'
  documentId: number
}>()

const rows = ref<EmailLogRow[]>([])
const isLoading = ref(true)

const statusClass: Record<string, string> = {
  delivered: 'bg-alert-success-bg text-alert-success-text',
  sent: 'bg-surface-secondary text-muted',
  delayed: 'bg-alert-warning-bg text-alert-warning-text',
  bounced: 'bg-alert-error-bg text-alert-error-text',
  complained: 'bg-alert-error-bg text-alert-error-text',
  failed: 'bg-alert-error-bg text-alert-error-text',
  suppressed: 'bg-alert-error-bg text-alert-error-text',
}

function formatTime(value: string): string {
  return new Date(value).toLocaleString()
}

onMounted(async () => {
  try {
    const { data } = await client.get(API.EMAIL_LOGS, { params: { type: props.type, id: props.documentId } })
    rows.value = data.data
  } finally {
    isLoading.value = false
  }
})
</script>

<template>
  <div class="mt-6">
    <p v-if="isLoading" class="text-sm text-muted">{{ $t('revisions.loading') }}</p>
    <p v-else-if="!rows.length" class="text-sm text-muted">{{ $t('revisions.no_emails') }}</p>

    <ul v-else class="divide-y divide-line-default rounded border border-line-default">
      <li v-for="row in rows" :key="row.id" class="flex flex-wrap items-center gap-x-4 gap-y-1 px-4 py-3">
        <div class="min-w-0 flex-1">
          <p class="truncate text-sm font-medium text-heading">{{ row.subject }}</p>
          <p class="truncate text-xs text-muted">{{ row.to }} · {{ formatTime(row.created_at) }}</p>
          <p v-if="row.delivery_detail" class="text-xs text-muted">{{ row.delivery_detail }}</p>
        </div>
        <span
          v-if="row.delivery_status"
          class="rounded px-2 py-1 text-xs font-medium"
          :class="statusClass[row.delivery_status] ?? 'bg-surface-secondary text-muted'"
        >
          {{ $t('revisions.email_status.' + row.delivery_status) }}
        </span>
        <span v-else class="text-xs text-muted">{{ $t('revisions.email_status.untracked') }}</span>
      </li>
    </ul>
  </div>
</template>
