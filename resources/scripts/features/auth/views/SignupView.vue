<template>
  <div v-if="isLoading" class="mt-12 text-center">
    <BaseSpinner class="w-8 h-8 text-primary-400 mx-auto" />
  </div>

  <div v-else-if="!config?.enabled" class="mt-12 text-center">
    <h2 class="text-lg font-semibold text-heading mb-2">Sign up is closed</h2>
    <p class="text-sm text-muted mb-4">New accounts are not open right now.</p>
    <router-link to="/login" class="text-sm text-primary-400 hover:text-primary-500">
      Go to Login
    </router-link>
  </div>

  <div v-else-if="done" class="mt-12 text-center">
    <h2 class="text-lg font-semibold text-heading mb-2">Check your email</h2>
    <p class="text-sm text-muted mb-4">
      We sent a link to <strong class="text-heading">{{ form.email }}</strong>.
      Confirm your address, then log in.
    </p>
    <BaseButton variant="primary-outline" :loading="isResending" @click="resend">
      Send the link again
    </BaseButton>
  </div>

  <div v-else class="mt-12">
    <div class="mb-8">
      <h1 class="text-2xl font-semibold text-heading">Create your account</h1>
    </div>

    <form @submit.prevent="submit">
      <BaseInputGroup label="Your name" :error="errors.name" class="mb-4" required>
        <BaseInput v-model="form.name" :invalid="!!errors.name" focus />
      </BaseInputGroup>

      <BaseInputGroup label="Email" :error="errors.email" class="mb-4" required>
        <BaseInput v-model="form.email" type="email" :invalid="!!errors.email" />
      </BaseInputGroup>

      <BaseInputGroup label="Company name" :error="errors.company_name" class="mb-4" required>
        <BaseInput v-model="form.company_name" :invalid="!!errors.company_name" />
      </BaseInputGroup>

      <BaseInputGroup label="Country" :error="errors.country_id" class="mb-4" required>
        <select v-model="form.country_id" class="w-full rounded-md border border-line-default px-3 py-2 text-sm">
          <option :value="null" disabled>Select a country</option>
          <option v-for="c in countries" :key="c.id" :value="c.id">{{ c.name }}</option>
        </select>
      </BaseInputGroup>

      <BaseInputGroup label="Currency" :error="errors.currency" class="mb-4" required>
        <select v-model="form.currency" class="w-full rounded-md border border-line-default px-3 py-2 text-sm">
          <option :value="null" disabled>Select a currency</option>
          <option v-for="c in config?.currencies" :key="c.id" :value="c.id">{{ c.code }} - {{ c.name }}</option>
        </select>
      </BaseInputGroup>

      <BaseInputGroup label="Password" :error="errors.password" class="mb-4" required>
        <BaseInput v-model="form.password" type="password" :invalid="!!errors.password" />
      </BaseInputGroup>

      <BaseInputGroup label="Confirm password" class="mb-4" required>
        <BaseInput v-model="form.password_confirmation" type="password" />
      </BaseInputGroup>

      <!-- Honeypot: hidden from people, bots fill it. -->
      <div class="absolute -left-[9999px]" aria-hidden="true">
        <input v-model="form.website" type="text" name="website" tabindex="-1" autocomplete="off" />
      </div>

      <label class="flex items-start gap-2 text-sm mb-1">
        <input v-model="form.accept_terms" type="checkbox" class="mt-1" />
        <span>
          I accept the
          <a v-if="config?.terms_url" :href="config.terms_url" target="_blank" rel="noopener" class="text-primary-400">terms</a>
          <span v-else>terms</span>
          <template v-if="config?.privacy_url">
            and
            <a :href="config.privacy_url" target="_blank" rel="noopener" class="text-primary-400">privacy notice</a>
          </template>
        </span>
      </label>
      <p v-if="errors.accept_terms" class="text-sm text-red-500 mb-2">{{ errors.accept_terms }}</p>

      <div class="mt-5 mb-8">
        <router-link to="/login" class="text-sm text-primary-400 hover:text-body">
          Already have an account? Log in
        </router-link>
      </div>

      <BaseButton :loading="isSubmitting" :disabled="isSubmitting" type="submit" class="w-full justify-center">
        Create account
      </BaseButton>
    </form>
  </div>
</template>

<script setup lang="ts">
import { ref, reactive, onMounted } from 'vue'
import { authService, type SignupConfig, type SignupPayload } from '../../../api/services/auth.service'
import { settingService } from '../../../api/services/setting.service'

const isLoading = ref(true)
const isSubmitting = ref(false)
const isResending = ref(false)
const done = ref(false)
const config = ref<SignupConfig | null>(null)
const countries = ref<{ id: number; name: string }[]>([])
const errors = reactive<Record<string, string>>({})

const form = reactive<SignupPayload>({
  name: '',
  email: '',
  password: '',
  password_confirmation: '',
  company_name: '',
  country_id: null,
  currency: null,
  accept_terms: false,
  website: '',
})

onMounted(async () => {
  try {
    config.value = await authService.getSignupConfig()
    if (config.value.enabled) {
      const res = await settingService.getCountries()
      countries.value = (res as { data: { id: number; name: string }[] }).data
    }
  } finally {
    isLoading.value = false
  }
})

async function notify(message: string, type: 'error' | 'success' = 'error'): Promise<void> {
  const { useNotificationStore } = await import('../../../stores/notification.store')
  useNotificationStore().showNotification({ type, message })
}

async function submit(): Promise<void> {
  Object.keys(errors).forEach((k) => delete errors[k])
  if (form.password !== form.password_confirmation) {
    errors.password = 'Passwords do not match'
    return
  }
  isSubmitting.value = true
  try {
    await authService.signup({ ...form })
    done.value = true
  } catch (err: unknown) {
    const res = (err as { response?: { data?: { errors?: Record<string, string[]> } } }).response
    if (res?.data?.errors) {
      for (const [k, v] of Object.entries(res.data.errors)) errors[k] = v[0]
    } else {
      const { handleApiError } = await import('../../../utils/error-handling')
      await notify(handleApiError(err).message)
    }
  } finally {
    isSubmitting.value = false
  }
}

async function resend(): Promise<void> {
  isResending.value = true
  try {
    await authService.resendSignupVerification(form.email)
    await notify('If the address is waiting for confirmation, a new link is on its way.', 'success')
  } finally {
    isResending.value = false
  }
}
</script>
