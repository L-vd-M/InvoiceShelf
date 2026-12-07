import { client } from '../client'
import { API } from '../endpoints'
import type {
  MailConfig,
  MailDriver,
  ResendScope,
  ResendStatus,
  TestMailPayload,
} from '@/scripts/types/mail-config'

const resendBase = (scope: ResendScope): string =>
  scope === 'company' ? API.COMPANY_MAIL_RESEND : API.MAIL_RESEND

export const mailService = {
  async getDrivers(): Promise<MailDriver[]> {
    const { data } = await client.get(API.MAIL_DRIVERS)
    return data
  },

  async getConfig(): Promise<MailConfig> {
    const { data } = await client.get(API.MAIL_CONFIG)
    return data
  },

  async saveConfig(payload: MailConfig): Promise<{ success?: string; error?: string }> {
    const { data } = await client.post(API.MAIL_CONFIG, payload)
    return data
  },

  async testEmail(payload: TestMailPayload): Promise<{ success?: boolean; error?: string }> {
    const { data } = await client.post(API.MAIL_TEST, payload)
    return data
  },

  async getResendStatus(scope: ResendScope, fromMail: string): Promise<ResendStatus> {
    const { data } = await client.get(`${resendBase(scope)}/status`, { params: { from_mail: fromMail } })
    return data
  },

  async addResendDomain(scope: ResendScope, fromMail: string): Promise<ResendStatus> {
    const { data } = await client.post(`${resendBase(scope)}/domain`, { from_mail: fromMail })
    return data
  },

  async verifyResendDomain(scope: ResendScope, fromMail: string): Promise<ResendStatus> {
    const { data } = await client.post(`${resendBase(scope)}/domain/verify`, { from_mail: fromMail })
    return data
  },

  async enableResendTracking(scope: ResendScope, fromMail: string): Promise<ResendStatus> {
    const { data } = await client.post(`${resendBase(scope)}/tracking`, { from_mail: fromMail })
    return data
  },
}
