import { client } from '../client'
import { API } from '../endpoints'
import type { CreateGiftVoucherPayload, GiftVoucher } from '@/scripts/types/domain/gift-voucher'
import type { ApiResponse } from '@/scripts/types/api'

export interface GiftVoucherListParams {
  status?: string
  search?: string
  page?: number
  limit?: number
}

export interface GiftVoucherListResponse {
  data: GiftVoucher[]
  meta: { current_page: number; last_page: number; per_page: number; total: number }
}

export const giftVoucherService = {
  async list(params?: GiftVoucherListParams): Promise<GiftVoucherListResponse> {
    const { data } = await client.get(API.GIFT_VOUCHERS, { params })
    return data
  },

  async create(payload: CreateGiftVoucherPayload): Promise<ApiResponse<GiftVoucher>> {
    const { data } = await client.post(API.GIFT_VOUCHERS, payload)
    return data
  },

  async claim(id: number, note?: string): Promise<ApiResponse<GiftVoucher>> {
    const { data } = await client.post(`${API.GIFT_VOUCHERS}/${id}/claim`, { note })
    return data
  },

  async unclaim(id: number): Promise<ApiResponse<GiftVoucher>> {
    const { data } = await client.post(`${API.GIFT_VOUCHERS}/${id}/unclaim`)
    return data
  },

  async void(id: number): Promise<ApiResponse<GiftVoucher>> {
    const { data } = await client.post(`${API.GIFT_VOUCHERS}/${id}/void`)
    return data
  },

  async send(id: number, to?: string): Promise<ApiResponse<GiftVoucher>> {
    const { data } = await client.post(`${API.GIFT_VOUCHERS}/${id}/send`, { to })
    return data
  },

  async openPdf(id: number): Promise<void> {
    const { data } = await client.get(`${API.GIFT_VOUCHERS}/${id}/pdf`, { responseType: 'blob' })
    window.open(URL.createObjectURL(data), '_blank')
  },
}
