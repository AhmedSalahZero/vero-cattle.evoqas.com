<script setup>
import { ref } from 'vue'
import { Head, Link, useForm } from '@inertiajs/vue3'
import { useLocale } from '@/Composables/useLocale'

/**
 * Login — VERO Cattle (ERP + Analysis & Planning)
 * Split screen: brand and the two products on the photo, a clean white sign-in panel on the side.
 * Photo: public/images/cattle-bg.jpg · Logo: public/images/vero_cattle_mg_logo.png
 */
const showPassword = ref(false)
const { locale, isRtl, setLocale, t } = useLocale()

const tx = {
	en: {
		pageTitle: 'Sign in — VERO Cattle',
		brandSub: 'CATTLE ERP · ANALYSIS & PLANNING',
		headline1: 'One platform for your whole cattle business',
		headline2: 'Run the farm. Plan the future.',
		intro: 'From the daily work in the pens to the financial plan for the next two years, VERO Cattle keeps operations, accounts and decisions in one place.',
		erpTag: 'VERO ERP',
		erpTitle: 'Cattle Management',
		erpItems: ['Herd, lots, weights and breeding', 'Health, vaccination and feed', 'Procurement, inventory and sales', 'Full accounting and reports'],
		apTag: 'ANALYSIS & PLANNING',
		apTitle: 'Financial Studio',
		apItems: ['Monthly plans from purchase to sale', 'Income statement, balance sheet, cash flow', 'Low, base and high scenarios', 'Plan against actual, with variance'],
		welcomeBack: 'Welcome back',
		signInSubtitle: 'Sign in to continue to VERO Cattle',
		emailLabel: 'Email',
		emailPlaceholder: 'name@company.com',
		passwordLabel: 'Password',
		forgotPassword: 'Forgot password?',
		passwordPlaceholder: 'Password',
		showPassword: 'Show password',
		hidePassword: 'Hide password',
		rememberMe: 'Keep me signed in for 30 days',
		signIn: 'Sign in',
		noAccount: 'Need access? Contact your company administrator.',
		securityNote: 'Secure access. Your data is protected.',
		languageSwitch: 'العربية',
	},
	ar: {
		pageTitle: 'تسجيل الدخول — VERO Cattle',
		brandSub: 'نظام إدارة الماشية · التحليل والتخطيط',
		headline1: 'منصة واحدة لكل أعمال الماشية لديك',
		headline2: 'أدر المزرعة. وخطّط للمستقبل.',
		intro: 'من العمل اليومي في الحظائر إلى الخطة المالية للسنتين القادمتين، تجمع VERO Cattle العمليات والحسابات والقرارات في مكان واحد.',
		erpTag: 'نظام VERO ERP',
		erpTitle: 'إدارة الماشية',
		erpItems: ['القطيع والدفعات والأوزان والتناسل', 'الصحة والتحصين والأعلاف', 'المشتريات والمخزون والمبيعات', 'محاسبة وتقارير متكاملة'],
		apTag: 'التحليل والتخطيط',
		apTitle: 'الاستوديو المالي',
		apItems: ['خطط شهرية من الشراء حتى البيع', 'قائمة الدخل والميزانية والتدفقات النقدية', 'سيناريوهات منخفض وأساسي ومرتفع', 'المخطط مقابل الفعلي مع الانحرافات'],
		welcomeBack: 'مرحبًا بعودتك',
		signInSubtitle: 'سجّل الدخول للمتابعة إلى VERO Cattle',
		emailLabel: 'البريد الإلكتروني',
		emailPlaceholder: 'name@company.com',
		passwordLabel: 'كلمة المرور',
		forgotPassword: 'هل نسيت كلمة المرور؟',
		passwordPlaceholder: 'كلمة المرور',
		showPassword: 'إظهار كلمة المرور',
		hidePassword: 'إخفاء كلمة المرور',
		rememberMe: 'أبقني مسجلًا لمدة 30 يومًا',
		signIn: 'تسجيل الدخول',
		noAccount: 'تحتاج إلى حساب؟ تواصل مع مسؤول شركتك.',
		securityNote: 'دخول آمن. بياناتك محمية.',
		languageSwitch: 'English',
	},
}

const form = useForm({
	email: '',
	password: '',
	remember: false,
})

const submit = () => {
	form.post(route('login'), {
		onFinish: () => form.reset('password'),
	})
}
</script>

<template>
	<Head :title="t(tx, '').pageTitle" />
	<div class="lg-root" :dir="isRtl ? 'rtl' : 'ltr'">
		<button type="button" class="lg-lang" @click="setLocale(locale === 'en' ? 'ar' : 'en')">{{ t(tx, '').languageSwitch }}</button>

		<!-- ══ Brand panel ══ -->
		<section class="lg-hero">
			<div class="lg-hero-shade"></div>
			<div class="lg-hero-body">
				<header class="lg-brand">
					<span class="lg-brand-name">VERO</span>
					<span class="lg-brand-sub">{{ t(tx, '').brandSub }}</span>
					<span class="lg-brand-rule"></span>
				</header>

				<div class="lg-pitch">
					<h1 class="lg-h1">{{ t(tx, '').headline1 }}</h1>
					<p class="lg-h1-accent">{{ t(tx, '').headline2 }}</p>
					<p class="lg-intro">{{ t(tx, '').intro }}</p>
				</div>

				<div class="lg-products">
					<article class="lg-product">
						<div class="lg-product-head">
							<span class="lg-product-icon">
								<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M3 21V9l9-6 9 6v12" /><path d="M9 21v-7h6v7" /></svg>
							</span>
							<div>
								<span class="lg-product-tag">{{ t(tx, '').erpTag }}</span>
								<h3>{{ t(tx, '').erpTitle }}</h3>
							</div>
						</div>
						<ul>
							<li v-for="(it, i) in t(tx, '').erpItems" :key="i">{{ it }}</li>
						</ul>
					</article>
					<article class="lg-product lg-product--amber">
						<div class="lg-product-head">
							<span class="lg-product-icon">
								<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M4 20V10" /><path d="M10 20V4" /><path d="M16 20v-8" /><path d="M22 20H2" /></svg>
							</span>
							<div>
								<span class="lg-product-tag">{{ t(tx, '').apTag }}</span>
								<h3>{{ t(tx, '').apTitle }}</h3>
							</div>
						</div>
						<ul>
							<li v-for="(it, i) in t(tx, '').apItems" :key="i">{{ it }}</li>
						</ul>
					</article>
				</div>
			</div>
		</section>

		<!-- ══ Sign-in panel ══ -->
		<section class="lg-side">
			<div class="lg-form-wrap">
				<img src="/images/vero_cattle_mg_logo.png" alt="VERO Cattle" class="lg-logo" />

				<div class="lg-heading">
					<h2>{{ t(tx, '').welcomeBack }}</h2>
					<p>{{ t(tx, '').signInSubtitle }}</p>
				</div>

				<form class="lg-form" novalidate @submit.prevent="submit">
					<div class="lg-field">
						<label for="login-email">{{ t(tx, '').emailLabel }}</label>
						<input id="login-email" v-model="form.email" type="email" dir="ltr" autocomplete="username" required
							:placeholder="t(tx, '').emailPlaceholder" :class="{ 'lg-input--err': form.errors.email }" class="lg-input" />
						<p v-if="form.errors.email" class="lg-error">{{ form.errors.email }}</p>
					</div>

					<div class="lg-field">
						<div class="lg-field-row">
							<label for="login-password">{{ t(tx, '').passwordLabel }}</label>
							<Link :href="route('password.request')" class="lg-forgot">{{ t(tx, '').forgotPassword }}</Link>
						</div>
						<div class="lg-pw">
							<input id="login-password" v-model="form.password" :type="showPassword ? 'text' : 'password'" dir="ltr"
								autocomplete="current-password" required :placeholder="t(tx, '').passwordPlaceholder"
								:class="{ 'lg-input--err': form.errors.password }" class="lg-input" />
							<button type="button" class="lg-eye" :aria-label="showPassword ? t(tx, '').hidePassword : t(tx, '').showPassword" @click="showPassword = !showPassword">
								<svg v-if="!showPassword" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z" /><circle cx="12" cy="12" r="3" /></svg>
								<svg v-else width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94" /><path d="M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19" /><line x1="1" y1="1" x2="23" y2="23" /></svg>
							</button>
						</div>
						<p v-if="form.errors.password" class="lg-error">{{ form.errors.password }}</p>
					</div>

					<label class="lg-remember">
						<input id="login-remember" v-model="form.remember" type="checkbox" />
						<span>{{ t(tx, '').rememberMe }}</span>
					</label>

					<button type="submit" class="lg-submit" :disabled="form.processing">{{ t(tx, '').signIn }}</button>
				</form>

				<p class="lg-help">{{ t(tx, '').noAccount }}</p>
				<p class="lg-secure">
					<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2" ry="2" /><path d="M7 11V7a5 5 0 0 1 10 0v4" /></svg>
					{{ t(tx, '').securityNote }}
				</p>
			</div>
		</section>
	</div>
</template>

<style scoped>
.lg-root { display: flex; min-height: 100vh; font-family: 'Inter', 'Segoe UI', system-ui, sans-serif; background: #04120a; color: #fff; }
.lg-lang { position: fixed; top: 1rem; inset-inline-end: 1rem; z-index: 50; background: #fff; color: #14532d; border: 1px solid #cfe0d4; border-radius: 0.5rem; padding: 0.4rem 0.8rem; font-size: 0.75rem; font-weight: 700; cursor: pointer; box-shadow: 0 1px 4px rgba(0, 0, 0, 0.18); }
.lg-lang:hover { background: #f0f7f2; }

/* brand panel */
.lg-hero { position: relative; flex: 1 1 auto; min-width: 0; display: none; background: #06190e url('/images/cattle-bg.jpg') center / cover no-repeat; }
.lg-hero-shade { position: absolute; inset: 0; background: linear-gradient(180deg, rgba(3, 16, 8, 0.86) 0%, rgba(3, 16, 8, 0.45) 38%, rgba(3, 16, 8, 0.55) 70%, rgba(3, 16, 8, 0.92) 100%); }
.lg-hero-body { position: relative; z-index: 1; display: flex; flex-direction: column; justify-content: space-between; gap: 2rem; width: 100%; padding: 2.5rem 3rem; }
@media (min-width: 900px) { .lg-hero { display: flex; } }

.lg-brand { display: flex; flex-direction: column; align-items: flex-start; }
.lg-brand-name { font-size: 2.1rem; font-weight: 800; letter-spacing: 0.5em; line-height: 1; }
.lg-brand-sub { margin-top: 0.55rem; font-size: 0.68rem; font-weight: 700; letter-spacing: 0.28em; color: #4ade80; }
.lg-brand-rule { margin-top: 0.8rem; width: 215px; max-width: 100%; height: 2px; background: #e9a41a; }

.lg-pitch { max-width: 38rem; }
.lg-h1 { margin: 0; font-size: 1.9rem; line-height: 1.2; font-weight: 700; letter-spacing: -0.01em; }
.lg-h1-accent { margin: 0.35rem 0 0; font-size: 1.45rem; font-weight: 600; color: #4ade80; }
.lg-intro { margin: 1rem 0 0; font-size: 0.95rem; line-height: 1.7; color: rgba(255, 255, 255, 0.82); max-width: 34rem; }

.lg-products { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 1rem; max-width: 46rem; }
@media (max-width: 1180px) { .lg-products { grid-template-columns: minmax(0, 1fr); } }
.lg-product { background: rgba(6, 28, 15, 0.62); border: 1px solid rgba(255, 255, 255, 0.16); border-top: 3px solid #4ade80; border-radius: 0.75rem; padding: 1rem 1.15rem 1.1rem; backdrop-filter: blur(6px); -webkit-backdrop-filter: blur(6px); }
.lg-product--amber { border-top-color: #e9a41a; }
.lg-product-head { display: flex; align-items: center; gap: 0.75rem; margin-bottom: 0.7rem; }
.lg-product-icon { display: grid; place-items: center; width: 2.4rem; height: 2.4rem; border-radius: 0.6rem; background: rgba(74, 222, 128, 0.14); color: #4ade80; flex-shrink: 0; }
.lg-product--amber .lg-product-icon { background: rgba(233, 164, 26, 0.16); color: #f5b73a; }
.lg-product-tag { display: block; font-size: 0.62rem; font-weight: 700; letter-spacing: 0.18em; color: rgba(255, 255, 255, 0.62); }
.lg-product h3 { margin: 0.1rem 0 0; font-size: 1.05rem; font-weight: 700; }
.lg-product ul { margin: 0; padding: 0; list-style: none; display: flex; flex-direction: column; gap: 0.38rem; }
.lg-product li { position: relative; padding-inline-start: 1.05rem; font-size: 0.84rem; line-height: 1.45; color: rgba(255, 255, 255, 0.86); }
.lg-product li::before { content: ''; position: absolute; inset-inline-start: 0; top: 0.5em; width: 0.4rem; height: 0.4rem; border-radius: 50%; background: #4ade80; }
.lg-product--amber li::before { background: #e9a41a; }

/* sign-in panel */
.lg-side { flex: 0 0 auto; width: 100%; display: grid; place-items: center; padding: 2.5rem 2rem; background: #fff; color: #0f1b2d; }
@media (min-width: 900px) { .lg-side { width: clamp(400px, 30vw, 480px); } }
.lg-form-wrap { width: 100%; max-width: 340px; }
.lg-logo { display: block; width: min(210px, 70%); height: auto; margin: 0 auto 1.6rem; }
.lg-heading h2 { margin: 0; font-size: 1.45rem; font-weight: 800; color: #0f1b2d; }
.lg-heading p { margin: 0.35rem 0 1.4rem; font-size: 0.85rem; color: #5b6778; }

.lg-form { display: flex; flex-direction: column; gap: 1.05rem; }
.lg-field label { display: block; margin-bottom: 0.4rem; font-size: 0.78rem; font-weight: 700; color: #0f1b2d; }
.lg-field-row { display: flex; align-items: baseline; justify-content: space-between; gap: 0.5rem; }
.lg-forgot { font-size: 0.75rem; font-weight: 600; color: #1e7a3c; text-decoration: none; }
.lg-forgot:hover { text-decoration: underline; }
.lg-input { width: 100%; height: 2.7rem; padding: 0 0.95rem; font: inherit; font-size: 0.88rem; color: #0f1b2d; background: #fff; border: 1px solid #c9d3df; border-radius: 0.65rem; outline: none; transition: border-color 0.15s, box-shadow 0.15s; }
.lg-input::placeholder { color: #8a95a5; }
.lg-input:focus { border-color: #1e7a3c; box-shadow: 0 0 0 3px rgba(30, 122, 60, 0.16); }
.lg-input--err { border-color: #b42318; }
.lg-pw { position: relative; }
.lg-pw .lg-input { padding-inline-end: 2.7rem; }
.lg-eye { position: absolute; top: 50%; inset-inline-end: 0.55rem; transform: translateY(-50%); display: grid; place-items: center; width: 2rem; height: 2rem; border: 0; background: transparent; color: #6b7686; cursor: pointer; border-radius: 0.4rem; }
.lg-eye:hover { color: #1e7a3c; background: #f0f5f1; }
.lg-error { margin: 0.35rem 0 0; font-size: 0.75rem; color: #b42318; }

.lg-remember { display: flex; align-items: center; gap: 0.55rem; font-size: 0.8rem; color: #435064; cursor: pointer; }
.lg-remember input { width: 1rem; height: 1rem; accent-color: #1e7a3c; }

.lg-submit { margin-top: 0.4rem; height: 2.9rem; border: 0; border-radius: 999px; font: inherit; font-size: 0.92rem; font-weight: 700; color: #fff; cursor: pointer; background: linear-gradient(90deg, #17602f, #2f8f42); box-shadow: 0 6px 16px rgba(23, 96, 47, 0.32); transition: transform 0.12s, box-shadow 0.12s, opacity 0.12s; }
.lg-submit:hover:not(:disabled) { transform: translateY(-1px); box-shadow: 0 8px 20px rgba(23, 96, 47, 0.4); }
.lg-submit:disabled { opacity: 0.65; cursor: wait; }

.lg-help { margin: 1.4rem 0 0; text-align: center; font-size: 0.78rem; color: #5b6778; }
.lg-secure { margin: 0.7rem 0 0; display: flex; align-items: center; justify-content: center; gap: 0.35rem; font-size: 0.72rem; color: #8a95a5; }
</style>
