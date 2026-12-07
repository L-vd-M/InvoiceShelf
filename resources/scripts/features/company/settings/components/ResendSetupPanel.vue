<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useDebounceFn } from '@vueuse/core'
import { mailService } from '@/scripts/api/services/mail.service'
import type { ResendScope, ResendStatus } from '@/scripts/types/mail-config'

const props = defineProps<{
  scope: ResendScope
  fromMail: string
}>()

const { t } = useI18n()

const status = ref<ResendStatus | null>(null)
const isLoading = ref(false)
const busyAction = ref<'add' | 'verify' | 'tracking' | null>(null)
const errorMessage = ref('')

const emailLooksValid = computed(() => /^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(props.fromMail))
const domain = computed(() => status.value?.domain ?? null)
const displayDomain = computed(() => domain.value?.domain ?? props.fromMail.split('@')[1] ?? '')
const domainCheckFailed = computed(() => Boolean(status.value?.domain_error))

const domainLabel = computed(() => {
  if (!domain.value?.found) return t('settings.mail.resend_domain_not_added')
  return domain.value.verified
    ? t('settings.mail.resend_domain_verified')
    : t('settings.mail.resend_domain_pending')
})

const domainChipClass = computed(() => {
  if (domain.value?.verified) return 'bg-alert-success-bg text-alert-success-text'
  if (domain.value?.found) return 'bg-alert-warning-bg text-alert-warning-text'
  return 'bg-alert-error-bg text-alert-error-text'
})

function messageFrom(error: unknown): string {
  const response = (error as { response?: { data?: { errors?: Record<string, string[]>; message?: string } } }).response
  const first = response?.data?.errors ? Object.values(response.data.errors)[0]?.[0] : undefined
  return first ?? response?.data?.message ?? t('general.something_went_wrong')
}

async function load(): Promise<void> {
  if (!emailLooksValid.value) {
    status.value = null
    return
  }

  isLoading.value = true
  errorMessage.value = ''

  try {
    status.value = await mailService.getResendStatus(props.scope, props.fromMail)
  } catch (error) {
    errorMessage.value = messageFrom(error)
  } finally {
    isLoading.value = false
  }
}

async function run(action: 'add' | 'verify' | 'tracking'): Promise<void> {
  busyAction.value = action
  errorMessage.value = ''

  try {
    const call = {
      add: mailService.addResendDomain,
      verify: mailService.verifyResendDomain,
      tracking: mailService.enableResendTracking,
    }[action]

    status.value = await call(props.scope, props.fromMail)
  } catch (error) {
    errorMessage.value = messageFrom(error)
  } finally {
    busyAction.value = null
  }
}

const reload = useDebounceFn(load, 600)

onMounted(load)
watch(() => props.fromMail, reload)
</script>

<template>
  <div class="mt-6 rounded-lg border border-line-default p-4 md:col-span-2">
    <h3 class="text-sm font-semibold text-heading">
      {{ $t('settings.mail.resend_sender_domain') }}
    </h3>
    <p class="mt-1 text-sm text-muted">
      {{ $t('settings.mail.resend_sender_domain_desc') }}
    </p>

    <p v-if="!emailLooksValid" class="mt-3 text-sm text-muted">
      {{ $t('settings.mail.resend_enter_from_mail') }}
    </p>

    <p v-else-if="status && !status.has_key" class="mt-3 text-sm text-alert-warning-text">
      {{ $t('settings.mail.resend_save_key_first') }}
    </p>

    <template v-else-if="status">
      <div class="mt-3 flex flex-wrap items-center gap-3">
        <span class="text-sm font-medium text-heading break-all">{{ displayDomain }}</span>
        <span
          v-if="!domainCheckFailed"
          class="rounded px-2 py-1 text-xs font-medium"
          :class="domainChipClass"
        >
          {{ domainLabel }}
        </span>
        <span v-if="domain?.region" class="text-xs text-muted">{{ domain.region }}</span>
      </div>

      <p v-if="domain && !domain.verified" class="mt-2 text-sm text-alert-warning-text">
        {{ $t('settings.mail.resend_unverified_warning') }}
      </p>

      <div v-if="!domainCheckFailed" class="mt-3 flex flex-wrap gap-2">
        <BaseButton
          v-if="!domain?.found"
          type="button"
          variant="primary-outline"
          :loading="busyAction === 'add'"
          :disabled="busyAction !== null"
          @click="run('add')"
        >
          {{ $t('settings.mail.resend_add_domain') }}
        </BaseButton>
        <BaseButton
          v-else-if="!domain.verified"
          type="button"
          variant="primary-outline"
          :loading="busyAction === 'verify'"
          :disabled="busyAction !== null"
          @click="run('verify')"
        >
          {{ $t('settings.mail.resend_check_verification') }}
        </BaseButton>
      </div>

      <div v-if="domain?.found && !domain.verified && domain.records.length" class="mt-4">
        <p class="text-sm text-muted">{{ $t('settings.mail.resend_dns_hint') }}</p>
        <div class="mt-2 overflow-x-auto rounded border border-line-default">
          <table class="min-w-full text-left text-xs">
            <thead class="bg-surface-secondary text-muted">
              <tr>
                <th class="px-3 py-2">{{ $t('settings.mail.resend_dns_type') }}</th>
                <th class="px-3 py-2">{{ $t('settings.mail.resend_dns_name') }}</th>
                <th class="px-3 py-2">{{ $t('settings.mail.resend_dns_value') }}</th>
                <th class="px-3 py-2">{{ $t('settings.mail.resend_dns_status') }}</th>
              </tr>
            </thead>
            <tbody>
              <tr
                v-for="(record, index) in domain.records"
                :key="index"
                class="border-t border-line-default text-body"
              >
                <td class="px-3 py-2 whitespace-nowrap">{{ record.type }}</td>
                <td class="px-3 py-2 break-all">{{ record.name }}</td>
                <td class="px-3 py-2 break-all">{{ record.value }}</td>
                <td class="px-3 py-2 whitespace-nowrap">{{ record.status }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <p v-if="status.domain_error" class="mt-3 text-sm text-alert-error-text">
        {{ status.domain_error }}
      </p>

      <div class="mt-6 border-t border-line-default pt-4">
        <h3 class="text-sm font-semibold text-heading">
          {{ $t('settings.mail.resend_tracking') }}
        </h3>
        <p class="mt-1 text-sm text-muted">
          {{ $t('settings.mail.resend_tracking_desc') }}
        </p>

        <div class="mt-3 flex flex-wrap items-center gap-3">
          <span
            class="rounded px-2 py-1 text-xs font-medium"
            :class="
              status.tracking.enabled
                ? 'bg-alert-success-bg text-alert-success-text'
                : 'bg-surface-secondary text-muted'
            "
          >
            {{
              status.tracking.enabled
                ? $t('settings.mail.resend_tracking_on')
                : $t('settings.mail.resend_tracking_off')
            }}
          </span>
          <BaseButton
            v-if="!status.tracking.enabled"
            type="button"
            variant="primary-outline"
            :loading="busyAction === 'tracking'"
            :disabled="busyAction !== null"
            @click="run('tracking')"
          >
            {{ $t('settings.mail.resend_enable_tracking') }}
          </BaseButton>
        </div>
        <p class="mt-2 text-xs text-muted break-all">
          {{ $t('settings.mail.resend_webhook_url') }}: {{ status.tracking.webhook_url }}
        </p>
      </div>
    </template>

    <p v-if="errorMessage" class="mt-3 text-sm text-alert-error-text">{{ errorMessage }}</p>
    <p v-if="isLoading && !status" class="mt-3 text-sm text-muted">…</p>
  </div>
</template>
