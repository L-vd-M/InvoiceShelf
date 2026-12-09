<template>
  <BasePage>
    <BasePageHeader :title="$t('gift_vouchers.title')">
      <BaseBreadcrumb>
        <BaseBreadcrumbItem :title="$t('general.home')" to="dashboard" />
        <BaseBreadcrumbItem :title="$t('gift_vouchers.title')" to="#" active />
      </BaseBreadcrumb>
      <template #actions>
        <BaseButton variant="primary" @click="showForm = !showForm">
          {{ $t('gift_vouchers.new') }}
        </BaseButton>
      </template>
    </BasePageHeader>

    <form
      v-if="showForm"
      class="mt-6 grid gap-4 p-4 bg-surface border border-line-default rounded-md sm:grid-cols-2"
      @submit.prevent="create"
    >
      <label class="block text-sm">
        {{ $t('gift_vouchers.service') }}
        <select v-model="form.item_id" class="field" @change="onItemChange">
          <option :value="null">{{ $t('gift_vouchers.none_selected') }}</option>
          <option v-for="item in items" :key="item.id" :value="item.id">
            {{ item.name }}
          </option>
        </select>
      </label>
      <label v-if="form.item_id" class="block text-sm">
        {{ $t('gift_vouchers.quantity') }}
        <input v-model.number="form.quantity" type="number" min="1" step="1" class="field" />
      </label>
      <label v-else class="block text-sm">
        {{ $t('gift_vouchers.amount') }}
        <input v-model.number="amountMajor" type="number" min="1" step="0.01" class="field" />
      </label>
      <label class="block text-sm">
        {{ $t('gift_vouchers.recipient_name') }}
        <input v-model="form.recipient_name" type="text" class="field" />
      </label>
      <label class="block text-sm">
        {{ $t('gift_vouchers.recipient_email') }}
        <input v-model="form.recipient_email" type="email" class="field" />
      </label>
      <label class="block text-sm">
        {{ $t('gift_vouchers.sender_name') }}
        <input v-model="form.sender_name" type="text" class="field" />
      </label>
      <label class="block text-sm">
        {{ $t('gift_vouchers.heading') }}
        <input v-model="form.heading" type="text" maxlength="120" class="field" />
      </label>
      <label class="block text-sm sm:col-span-2">
        {{ $t('gift_vouchers.message') }}
        <textarea v-model="form.message" rows="3" maxlength="1000" class="field" />
      </label>
      <label class="block text-sm">
        {{ $t('gift_vouchers.expires_on') }}
        <input v-model="form.expires_at" type="date" class="field" />
      </label>
      <label class="block text-sm">
        {{ $t('gift_vouchers.colour') }}
        <input v-model="form.theme_color" type="color" class="field h-10 p-1" />
      </label>
      <p v-if="errorMessage" class="text-sm text-red-600 sm:col-span-2">{{ errorMessage }}</p>
      <div class="flex gap-3 sm:col-span-2">
        <BaseButton variant="primary" type="submit">{{ $t('gift_vouchers.create') }}</BaseButton>
        <BaseButton variant="primary-outline" type="button" @click="showForm = false">
          {{ $t('gift_vouchers.cancel') }}
        </BaseButton>
      </div>
    </form>

    <div class="flex flex-wrap items-center gap-2 mt-6">
      <button
        v-for="tab in tabs"
        :key="tab.key"
        type="button"
        class="px-3 py-1 text-sm rounded-full border border-line-default"
        :class="status === tab.key ? 'bg-primary-500 text-white' : 'bg-surface text-muted'"
        @click="setStatus(tab.key)"
      >
        {{ $t(tab.label) }}
      </button>
      <input
        v-model="search"
        type="search"
        class="field sm:ml-auto sm:w-64"
        :placeholder="$t('gift_vouchers.search')"
        @input="onSearch"
      />
    </div>

    <div class="mt-4 bg-surface border border-line-default rounded-md overflow-x-auto">
      <table class="w-full text-sm phone-cards">
        <thead>
          <tr class="text-left text-muted border-b border-line-default">
            <th class="p-3">{{ $t('gift_vouchers.number') }}</th>
            <th class="p-3">{{ $t('gift_vouchers.code') }}</th>
            <th class="p-3">{{ $t('gift_vouchers.value') }}</th>
            <th class="p-3">{{ $t('gift_vouchers.recipient') }}</th>
            <th class="p-3">{{ $t('gift_vouchers.expires') }}</th>
            <th class="p-3">{{ $t('gift_vouchers.status') }}</th>
            <th class="p-3" />
          </tr>
        </thead>
        <tbody>
          <tr v-if="!rows.length && !isLoading">
            <td colspan="7" class="p-6 text-center text-muted">{{ $t('gift_vouchers.none') }}</td>
          </tr>
          <tr v-for="row in rows" :key="row.id" class="border-b border-line-default">
            <td :data-label="$t('gift_vouchers.number')" class="p-3 font-medium text-heading">
              {{ row.voucher_number }}
            </td>
            <td :data-label="$t('gift_vouchers.code')" class="p-3 font-mono">{{ row.redeem_code }}</td>
            <td :data-label="$t('gift_vouchers.value')" class="p-3">
              <span v-if="row.item_name">{{ row.quantity }} &times; {{ row.item_name }}</span>
              <BaseFormatMoney v-else :amount="row.amount" :currency="currency" />
            </td>
            <td :data-label="$t('gift_vouchers.recipient')" class="p-3">
              {{ row.recipient_name || row.recipient_email || '-' }}
              <span v-if="row.sent_at" class="block text-xs text-muted">✉ {{ row.sent_to }}</span>
            </td>
            <td :data-label="$t('gift_vouchers.expires')" class="p-3">{{ row.expires_at || '-' }}</td>
            <td :data-label="$t('gift_vouchers.status')" class="p-3">
              <span class="px-2 py-0.5 text-xs rounded-full bg-surface-secondary border border-line-default">
                {{ row.display_status }}
              </span>
            </td>
            <td class="p-3 text-right whitespace-nowrap">
              <template v-if="row.status === 'ACTIVE' && !row.is_expired">
                <button class="act" type="button" @click="claim(row)">{{ $t('gift_vouchers.claim') }}</button>
                <button class="act" type="button" @click="send(row)">{{ $t('gift_vouchers.send') }}</button>
              </template>
              <button v-if="row.status === 'CLAIMED'" class="act" type="button" @click="unclaim(row)">
                {{ $t('gift_vouchers.unclaim') }}
              </button>
              <button class="act" type="button" @click="giftVoucherService.openPdf(row.id)">
                {{ $t('gift_vouchers.print') }}
              </button>
              <button class="act" type="button" @click="copyLink(row)">{{ $t('gift_vouchers.copy_link') }}</button>
              <button v-if="row.status === 'ACTIVE'" class="act text-red-600" type="button" @click="voidIt(row)">
                {{ $t('gift_vouchers.void') }}
              </button>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <div v-if="lastPage > 1" class="flex justify-end mt-4 gap-3">
      <BaseButton variant="primary-outline" :disabled="page <= 1" @click="go(page - 1)">
        {{ $t('gift_vouchers.previous') }}
      </BaseButton>
      <span class="self-center text-sm text-muted">{{ page }} / {{ lastPage }}</span>
      <BaseButton variant="primary-outline" :disabled="page >= lastPage" @click="go(page + 1)">
        {{ $t('gift_vouchers.next') }}
      </BaseButton>
    </div>
  </BasePage>
</template>

<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import { giftVoucherService } from '@/scripts/api/services/gift-voucher.service'
import { itemService } from '@/scripts/api/services/item.service'
import { useNotificationStore } from '@/scripts/stores/notification.store'
import type { GiftVoucher } from '@/scripts/types/domain/gift-voucher'

interface ItemOption {
  id: number
  name: string
  price: number
}

const notificationStore = useNotificationStore()

const tabs = [
  { key: '', label: 'gift_vouchers.all' },
  { key: 'ACTIVE', label: 'gift_vouchers.active' },
  { key: 'CLAIMED', label: 'gift_vouchers.claimed' },
  { key: 'EXPIRED', label: 'gift_vouchers.expired' },
  { key: 'VOID', label: 'gift_vouchers.voided' },
]

const rows = ref<GiftVoucher[]>([])
const items = ref<ItemOption[]>([])
const currency = ref<any>(undefined)
const page = ref(1)
const lastPage = ref(1)
const isLoading = ref(false)
const status = ref('')
const search = ref('')
const showForm = ref(false)
const errorMessage = ref('')
const amountMajor = ref<number | null>(null)

const form = reactive({
  item_id: null as number | null,
  quantity: 1,
  recipient_name: '',
  recipient_email: '',
  sender_name: '',
  heading: '',
  message: '',
  expires_at: '',
  theme_color: '#4f46e5',
})

let searchTimer: ReturnType<typeof setTimeout> | undefined

async function load(): Promise<void> {
  isLoading.value = true
  try {
    const res = await giftVoucherService.list({
      page: page.value,
      limit: 15,
      status: status.value || undefined,
      search: search.value || undefined,
    })
    rows.value = res.data
    lastPage.value = res.meta?.last_page ?? 1
  } finally {
    isLoading.value = false
  }
}

function setStatus(key: string): void {
  status.value = key
  go(1)
}

function onSearch(): void {
  clearTimeout(searchTimer)
  searchTimer = setTimeout(() => go(1), 300)
}

function go(p: number): void {
  page.value = p
  load()
}

function onItemChange(): void {
  form.quantity = 1
}

function errorOf(e: unknown, fallback: string): string {
  const err = e as { response?: { data?: { message?: string } } }
  return err.response?.data?.message ?? fallback
}

async function create(): Promise<void> {
  errorMessage.value = ''
  try {
    const res = await giftVoucherService.create({
      item_id: form.item_id,
      quantity: form.item_id ? form.quantity : undefined,
      amount: form.item_id ? undefined : Math.round((amountMajor.value ?? 0) * 100),
      recipient_name: form.recipient_name || null,
      recipient_email: form.recipient_email || null,
      sender_name: form.sender_name || null,
      heading: form.heading || null,
      message: form.message || null,
      expires_at: form.expires_at || null,
      theme_color: form.theme_color,
    })
    notificationStore.showNotification({ type: 'success', message: res.data.voucher_number })
    showForm.value = false
    amountMajor.value = null
    go(1)
  } catch (e) {
    errorMessage.value = errorOf(e, 'Could not create the voucher')
  }
}

async function act(fn: () => Promise<unknown>, ok?: string): Promise<void> {
  try {
    await fn()
    if (ok) notificationStore.showNotification({ type: 'success', message: ok })
    await load()
  } catch (e) {
    notificationStore.showNotification({ type: 'error', message: errorOf(e, 'Action failed') })
  }
}

function claim(row: GiftVoucher): void {
  act(() => giftVoucherService.claim(row.id))
}

function unclaim(row: GiftVoucher): void {
  act(() => giftVoucherService.unclaim(row.id))
}

function voidIt(row: GiftVoucher): void {
  act(() => giftVoucherService.void(row.id))
}

function send(row: GiftVoucher): void {
  const to = row.recipient_email ?? window.prompt('Email address') ?? ''
  if (!to) return
  act(() => giftVoucherService.send(row.id, to), 'Voucher sent')
}

async function copyLink(row: GiftVoucher): Promise<void> {
  await navigator.clipboard.writeText(row.public_url)
  notificationStore.showNotification({ type: 'success', message: row.public_url })
}

onMounted(async () => {
  load()
  const res = await itemService.list({ limit: 100 } as never)
  items.value = res.data as unknown as ItemOption[]
})
</script>

<style scoped>
.field {
  display: block;
  width: 100%;
  margin-top: 0.25rem;
  padding: 0.5rem 0.75rem;
  border: 1px solid var(--color-line-default, #d1d5db);
  border-radius: 0.375rem;
  background: var(--color-surface, #fff);
}
.act {
  margin-left: 0.75rem;
  color: var(--color-primary-500, #4f46e5);
}
.act:hover {
  text-decoration: underline;
}
</style>
