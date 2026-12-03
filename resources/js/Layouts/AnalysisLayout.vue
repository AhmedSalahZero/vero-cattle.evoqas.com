<script setup>
/**
 * AnalysisLayout.vue
 * ─────────────────────────────────────────────────────────────────
 * Page frame of Cattle Analysis & Planning.
 * The look comes ONLY from financial-studio.css (copied unchanged from the
 * approved V8 prototype): dark-blue top bar, tabs, light content area.
 *
 * Component Plan
 *  1. Props     — active (which tab is on), company (name shown in the bar),
 *                 multiple (company has more than one product),
 *                 launcherUrl (back to the intro page)
 *  2. Actions   — switch tab · back to Products · language · theme · user menu (name, email, sign out)
 *  3. Layout    — .top bar (brand · tabs · actions) + .wrap/.page content
 *  4. Filters   — none
 *  5. Permissions — none here; every page checks its own
 *  6. Mobile/RTL — .tabbar scrolls sideways; dir comes from <html>; text uses logical alignment
 */
import { computed, ref, onMounted, onBeforeUnmount } from 'vue'
import { Link, router, usePage } from '@inertiajs/vue3'
import { useLocale } from '@/Composables/useLocale'

const props = defineProps({
    active:      { type: String, default: 'home' },
    company:     { type: Object, default: null },
    multiple:    { type: Boolean, default: false },
    launcherUrl: { type: String, default: '/launcher' },
})

const page = usePage()
const { locale, isRtl, toggle } = useLocale()

const L = (en, ar) => (isRtl.value ? ar : en)

const companyName = computed(() => {
    if (!props.company) return ''
    return isRtl.value
        ? (props.company.name_ar || props.company.name_en)
        : (props.company.name_en || props.company.name_ar)
})

const flash = computed(() => page.props.flash || {})

// ── Language: change instantly, then remember it on the user ──────
function switchLanguage() {
    toggle()
    router.post(route('language.toggle'), { language: locale.value }, { preserveScroll: true, preserveState: true })
}

// ── Theme: change instantly, then remember it on the user ─────────
function switchTheme() {
    const el   = document.documentElement
    const next = el.getAttribute('data-theme') === 'dark' ? 'light' : 'dark'
    el.setAttribute('data-theme', next)
    router.post(route('theme.toggle'), { theme: next }, { preserveScroll: true, preserveState: true })
}

// ── User menu: name + sign out, same idea as the ERP header ───────
const user = computed(() => page.props.auth?.user ?? null)
const userInitials = computed(() => {
    const name = user.value?.name ?? 'U'
    return name.trim().split(/\s+/).map(w => w[0]).slice(0, 2).join('').toUpperCase()
})

const menuOpen = ref(false)
const menuRoot = ref(null)
const toggleMenu = () => { menuOpen.value = !menuOpen.value }
const closeMenu  = () => { menuOpen.value = false }
const onOutside  = (e) => { if (menuRoot.value && !menuRoot.value.contains(e.target)) closeMenu() }
onMounted(() => document.addEventListener('click', onOutside))
onBeforeUnmount(() => document.removeEventListener('click', onOutside))

// The server answers a logout with a full page load to the login page (it lives in the other page shell).
function signOut() {
    closeMenu()
    router.post(route('logout'))
}
</script>

<template>
    <div>
        <header class="top">
            <div class="wrap">
                <div class="brand">
                    <span class="logo">FS</span>
                    <span>{{ L('Cattle Analysis & Planning', 'تحليل وتخطيط المواشي') }}</span>
                </div>

                <nav class="tabbar" :aria-label="L('Sections', 'الأقسام')">
                    <Link as="button" :href="route('ap.home')" :class="{ on: active === 'home' }">
                        {{ L('Overview', 'نظرة عامة') }}
                    </Link>
                    <Link as="button" :href="route('ap.reports')" :class="{ on: active === 'reports' }">
                        {{ L('Reports', 'التقارير') }}
                    </Link>
 
                    <Link as="button" :href="route('ap.pivot')" :class="{ on: active === 'pivot' }">
                        {{ L('More Analysis', 'تحليل إضافي') }}
                    </Link>
                    <Link as="button" :href="route('ap.studies')" :class="{ on: active === 'studies' }">
                        {{ L('Financial Studies', 'الدراسات المالية') }}
                    </Link>
                    <Link as="button" :href="route('ap.data.index')" :class="{ on: active === 'data' }">
                        {{ L('Data', 'البيانات') }}
                    </Link>
                    <Link as="button" :href="route('ap.settings')" :class="{ on: active === 'settings' }">
                        {{ L('Data source', 'مصدر البيانات') }}
                    </Link>
                </nav>

                <div class="topr">
                    <div v-if="companyName" class="vbadge">
                        <b>{{ companyName }}</b>
                        <span>{{ L('Company', 'الشركة') }}</span>
                    </div>

                    <!-- Back to the intro page: a full page load, because the ERP and this product are separate page shells -->
                    <a v-if="multiple" :href="launcherUrl" class="btn btn-line sm">
                        {{ L('Products', 'المنتجات') }}
                    </a>

                    <button class="btn btn-ghost" type="button" @click="switchLanguage"
                            :title="L('العربية', 'English')">
                        {{ locale === 'en' ? 'ع' : 'EN' }}
                    </button>
                    <button class="btn btn-ghost" type="button" @click="switchTheme"
                            :title="L('Light / dark', 'فاتح / داكن')">
                        ◐
                    </button>
                    <div ref="menuRoot" class="umenu">
                        <button class="utrigger" type="button" :aria-expanded="menuOpen" aria-haspopup="menu"
                                @click.stop="toggleMenu" @keydown.escape="closeMenu">
                            <span class="uavatar" aria-hidden="true">{{ userInitials }}</span>
                            <span class="uname">{{ user?.name ?? '—' }}</span>
                            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                 stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <polyline points="6 9 12 15 18 9" />
                            </svg>
                        </button>

                        <div v-if="menuOpen" class="udrop" role="menu">
                            <div class="uhead">
                                <span class="uavatar" aria-hidden="true">{{ userInitials }}</span>
                                <div>
                                    <div class="uhead-name">{{ user?.name ?? '—' }}</div>
                                    <div class="uhead-mail">{{ user?.email ?? '' }}</div>
                                </div>
                            </div>
                            <div class="usep"></div>
                            <button type="button" class="uitem danger" role="menuitem" @click.stop="signOut">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                     stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4" />
                                    <polyline points="16 17 21 12 16 7" />
                                    <line x1="21" y1="12" x2="9" y2="12" />
                                </svg>
                                {{ L('Sign out', 'تسجيل الخروج') }}
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </header>

        <main class="wrap page">
            <div v-if="flash.success" class="note ok" role="status">{{ flash.success }}</div>
            <div v-if="flash.error" class="note bad" role="alert">{{ flash.error }}</div>

            <slot />
        </main>
    </div>
</template>

<style scoped>
/* Only what is new here (the user menu). Colours come from the V8 tokens in financial-studio.css. */
.umenu { position: relative; }
.utrigger {
    display: inline-flex; align-items: center; gap: 8px; cursor: pointer;
    background: rgba(255,255,255,.1); border: 1px solid rgba(255,255,255,.3); color: #fff;
    border-radius: 999px; padding: 3px 10px 3px 3px; font: inherit; font-size: 12.5px; font-weight: 600;
}
.utrigger:hover { background: rgba(255,255,255,.18); }
.uavatar {
    width: 26px; height: 26px; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center;
    background: var(--blue); color: #fff; font-size: 11px; font-weight: 700; flex-shrink: 0;
}
.uname { max-width: 140px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.udrop {
    position: absolute; inset-inline-end: 0; top: calc(100% + 8px); min-width: 220px; z-index: 50;
    background: var(--card); color: var(--ink); border: 1px solid var(--line-2);
    border-radius: 12px; box-shadow: var(--shadow-pop); padding: 6px; text-align: start;
}
.uhead { display: flex; align-items: center; gap: 10px; padding: 8px; }
.uhead-name { font-size: 13px; font-weight: 600; color: var(--ink); }
.uhead-mail { font-size: 11.5px; color: var(--faint); }
.usep { height: 1px; background: var(--line); margin: 4px 0; }
.uitem {
    display: flex; align-items: center; gap: 8px; width: 100%; padding: 8px; border: 0; background: transparent;
    color: var(--ink); font: inherit; font-size: 13px; border-radius: 8px; cursor: pointer; text-align: start;
}
.uitem:hover { background: var(--surface-3); }
.uitem.danger { color: var(--red); }
@media (max-width: 640px) { .uname { display: none; } .utrigger { padding-inline-end: 6px; } }
</style>
