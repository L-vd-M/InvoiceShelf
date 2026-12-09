import type { RouteRecordRaw } from 'vue-router'

const GiftVoucherIndexView = () => import('./views/GiftVoucherIndexView.vue')

export const giftVoucherRoutes: RouteRecordRaw[] = [
  {
    path: 'gift-vouchers',
    name: 'gift-vouchers.index',
    component: GiftVoucherIndexView,
    meta: {
      requiresAuth: true,
      ability: 'view-invoice',
      title: 'gift_vouchers.title',
    },
  },
]
