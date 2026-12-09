export interface GiftVoucher {
  id: number
  voucher_number: string
  redeem_code: string
  status: 'ACTIVE' | 'CLAIMED' | 'VOID'
  display_status: 'ACTIVE' | 'CLAIMED' | 'VOID' | 'EXPIRED'
  is_expired: boolean
  amount: number
  quantity: number
  item_id: number | null
  item_name: string | null
  recipient_name: string | null
  recipient_email: string | null
  sender_name: string | null
  heading: string | null
  message: string | null
  theme_color: string
  expires_at: string | null
  sent_at: string | null
  sent_to: string | null
  claimed_at: string | null
  claimed_note: string | null
  public_url: string
}

export interface CreateGiftVoucherPayload {
  item_id?: number | null
  quantity?: number
  amount?: number
  recipient_name?: string | null
  recipient_email?: string | null
  sender_name?: string | null
  heading?: string | null
  message?: string | null
  theme_color?: string
  expires_at?: string | null
}
