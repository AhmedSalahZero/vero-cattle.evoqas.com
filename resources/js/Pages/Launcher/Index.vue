<script setup>
/**
 * Launcher/Index.vue — the intro page shown after login
 * ─────────────────────────────────────────────────────────────────
 * One card per product the company has subscribed to (and that is valid today).
 * A company with a single valid product never sees this page.
 *
 * Component Plan
 *  1. Props     — company{id,name_en,name_ar}|null,
 *                 products[{key, href, ends_at, days_left}]
 *  2. Actions   — open a product (plain link: the ERP and Analysis & Planning are
 *                 separate page shells, so this must be a full page load) · language · sign out
 *  3. Cards     — product icon · name · description · validity line · "Open" button
 *  4. Filters   — none
 *  5. Permissions — none: the server only sends the products the company may use
 *  6. Mobile/RTL — cards wrap in an auto-fit grid; dir from <html>; text-start throughout
 *
 * Look: ERP design tokens (--cv-*) only — no hard-coded colours.
 */
import { computed, onMounted } from 'vue'
import { Head, router, usePage } from '@inertiajs/vue3'
import { useLocale } from '@/Composables/useLocale'
import { useTheme } from '@/Composables/useTheme'

const props = defineProps({
    company:  { type: Object, default: null },
    products: { type: Array,  default: () => [] },
})

const page = usePage()
const { locale, isRtl, toggle, n } = useLocale()
const L = (en, ar) => (isRtl.value ? ar : en)

// Same theme handling as the rest of the ERP: the user's saved theme drives <html data-theme>
useTheme()

const flash = computed(() => page.props.flash || {})

const CATALOG = {
    cattle_erp: {
        accent: 'green',
        title:  { en: 'Cattle ERP', ar: 'نظام إدارة المواشي (ERP)' },
        text:   {
            en: 'Farms, herd, feed, health, procurement, sales and full accounting.',
            ar: 'المزارع والقطيع والأعلاف والصحة والمشتريات والمبيعات والمحاسبة الكاملة.',
        },
    },
    cattle_ap: {
        accent: 'blue',
        title:  { en: 'Cattle Analysis & Planning', ar: 'تحليل وتخطيط المواشي' },
        text:   {
            en: 'Studies, scenarios and financial statements for your herd.',
            ar: 'دراسات وسيناريوهات وقوائم مالية لقطيعك.',
        },
    },
}

const cards = computed(() =>
    props.products
        .filter((p) => CATALOG[p.key])
        .map((p) => ({ ...p, ...CATALOG[p.key] })),
)

function validity(p) {
    if (!p.ends_at) return L('No expiry date', 'بدون تاريخ انتهاء')
    return L(`Valid until ${p.ends_at}`, `صالح حتى ${p.ends_at}`)
}

function switchLanguage() {
    toggle()
    router.post(route('language.toggle'), { language: locale.value }, { preserveScroll: true, preserveState: true })
}

function signOut() {
    router.post(route('logout'))
}
</script>

<template>
    <Head :title="L('Products', 'المنتجات')" />

    <div class="launcher" :dir="isRtl ? 'rtl' : 'ltr'">
        <header class="launcher-bar">
            <div class="launcher-brand">VERO</div>
            <div class="launcher-bar-actions">
                <span v-if="company" class="launcher-company">{{ n(company) }}</span>
                <button class="cv-btn cv-btn-ghost" type="button" @click="switchLanguage">
                    {{ locale === 'en' ? 'ع' : 'EN' }}
                </button>
                <button class="cv-btn cv-btn-ghost" type="button" @click="signOut">
                    {{ L('Sign out', 'خروج') }}
                </button>
            </div>
        </header>

        <main class="launcher-main">
            <div class="cv-page-hero-eyebrow">{{ L('Welcome', 'مرحباً') }}</div>
            <h1 class="launcher-title">{{ L('Choose where to work', 'اختر مكان عملك') }}</h1>
            <p class="launcher-sub">
                {{ L('These are the products your company subscribes to.', 'هذه هي المنتجات المشترك بها شركتك.') }}
            </p>

            <div v-if="flash.error" class="launcher-msg launcher-msg-error" role="alert">{{ flash.error }}</div>
            <div v-if="flash.success" class="launcher-msg launcher-msg-ok" role="status">{{ flash.success }}</div>

            <div v-if="cards.length" class="launcher-grid">
                <!-- Plain <a>, not <Link>: a full page load is needed to switch page shell -->
                <a v-for="c in cards" :key="c.key" :href="c.href"
                   class="cv-card launcher-card" :class="`launcher-card--${c.accent}`">
                    <div class="launcher-icon">
                        <!-- Herd silhouette for the ERP -->
                        <svg v-if="c.key === 'cattle_erp'" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                             stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M4 9c0-1.1.9-2 2-2h2L9 5h6l1 2h2a2 2 0 0 1 2 2v7a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V9z"/>
                            <circle cx="9" cy="12" r="1" fill="currentColor"/>
                            <circle cx="15" cy="12" r="1" fill="currentColor"/>
                            <path d="M9 16s1 1 3 1 3-1 3-1"/>
                        </svg>
                        <!-- Rising bars with a forecast line for Analysis & Planning -->
                        <svg v-else viewBox="0 0 24 24" fill="none" stroke="currentColor"
                             stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M4 20V10"/><path d="M10 20V6"/><path d="M16 20v-7"/>
                            <path d="M3 20h18"/>
                            <path d="M4 7l6-3 6 5 5-4" stroke-dasharray="2 2.5"/>
                        </svg>
                    </div>

                    <div class="launcher-card-body">
                        <h2 class="launcher-card-title">{{ isRtl ? c.title.ar : c.title.en }}</h2>
                        <p class="launcher-card-text">{{ isRtl ? c.text.ar : c.text.en }}</p>
                        <span class="cv-badge launcher-validity">{{ validity(c) }}</span>
                    </div>

                    <span class="cv-btn cv-btn-amber launcher-open">{{ L('Open', 'فتح') }}</span>
                </a>
            </div>

            <div v-else class="cv-card launcher-empty">
                <h2 class="launcher-card-title">{{ L('No active subscription', 'لا يوجد اشتراك فعّال') }}</h2>
                <p class="launcher-card-text">
                    {{ L('Your company has no product that is valid today. Please contact your administrator.',
                         'لا يوجد لدى شركتك منتج ساري اليوم. يرجى التواصل مع المسؤول.') }}
                </p>
            </div>
        </main>
    </div>
</template>

<style scoped>
/* Only layout of this one page — all colours come from the --cv- tokens. */
.launcher { min-height: 100vh; background: var(--cv-bg); color: var(--cv-text-primary); }
.launcher-bar {
    display: flex; align-items: center; justify-content: space-between; gap: 12px;
    padding: 12px clamp(16px, 4vw, 40px);
    background: var(--cv-bg-header); border-bottom: 1px solid var(--cv-border);
}
.launcher-brand { font-weight: 700; letter-spacing: .14em; color: var(--cv-green-bright); }
.launcher-bar-actions { display: flex; align-items: center; gap: 8px; }
.launcher-company { color: var(--cv-text-secondary); font-size: 14px; }
.launcher-main { max-width: 980px; margin: 0 auto; padding: clamp(24px, 6vw, 64px) clamp(16px, 4vw, 40px); }
.launcher-title { font-size: clamp(24px, 4vw, 34px); font-weight: 700; margin: 4px 0; text-align: start; }
.launcher-sub { color: var(--cv-text-secondary); margin-bottom: 28px; text-align: start; }
.launcher-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 20px; }
.launcher-card {
    display: flex; flex-direction: column; gap: 16px; padding: 24px;
    text-decoration: none; color: inherit; text-align: start;
    border-top: 3px solid var(--cv-border-md);
}
.launcher-card--green { border-top-color: var(--cv-green-bright); }
.launcher-card--blue  { border-top-color: var(--cv-blue-text); }
.launcher-icon { width: 48px; height: 48px; display: grid; place-items: center; border-radius: var(--cv-radius-md);
                 background: var(--cv-bg-card-alt); }
.launcher-icon svg { width: 26px; height: 26px; }
.launcher-card--green .launcher-icon { color: var(--cv-green-bright); }
.launcher-card--blue  .launcher-icon { color: var(--cv-blue-text); }
.launcher-card-body { flex: 1; display: flex; flex-direction: column; gap: 8px; }
.launcher-card-title { font-size: 20px; font-weight: 700; margin: 0; }
.launcher-card-text { color: var(--cv-text-secondary); margin: 0; line-height: 1.5; }
.launcher-validity { align-self: flex-start; }
.launcher-open { align-self: flex-start; }
.launcher-empty { padding: 24px; text-align: start; }
.launcher-msg { padding: 10px 14px; border-radius: var(--cv-radius-md); margin-bottom: 20px; text-align: start; }
.launcher-msg-error { background: var(--cv-danger-bg); color: var(--cv-danger-text); border: 1px solid var(--cv-danger-border); }
.launcher-msg-ok { background: var(--cv-success-bg); color: var(--cv-success-text); border: 1px solid var(--cv-success-border); }
</style>
