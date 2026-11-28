<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { ArrowRight, BookOpen, CalendarDays, Check, GraduationCap, Layers3, Menu, ShieldCheck, UsersRound, X } from '@lucide/vue';
import AppLogo from '@/components/AppLogo.vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';

type Plan = {
    id: number;
    name: string;
    description: string | null;
    price_pkr: number;
    duration_months: number;
    features: string[] | null;
};

const props = defineProps<{
    plans: Plan[];
    contact: { phone: string; email: string };
}>();

const page = usePage();
const mobileMenuOpen = ref(false);
const landingRoot = ref<HTMLElement | null>(null);
const motionReady = ref(false);
let revealObserver: IntersectionObserver | null = null;

const userRole = computed(() => (page.props.auth.user as { role?: string } | null)?.role);
const workspaceHref = computed(() => userRole.value === 'platform_admin'
    ? '/developer'
    : userRole.value === 'school_admin'
        ? '/admin/dashboard'
        : '/dashboard');
const loginHref = computed(() => page.props.auth.user ? workspaceHref.value : '/admin/login');
const loginLabel = computed(() => page.props.auth.user ? 'Open workspace' : 'Log in');
const whatsappHref = computed(() => `https://wa.me/${props.contact.phone}?text=${encodeURIComponent('Hello Eduminio, I would like to learn more about the school management system.')}`);

onMounted(() => {
    const root = landingRoot.value;
    if (!root) return;

    const targets = root.querySelectorAll<HTMLElement>('[data-reveal]');

    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    if (reducedMotion || !('IntersectionObserver' in window)) {
        targets.forEach((target) => target.classList.add('is-visible'));
        return;
    }

    motionReady.value = true;
    revealObserver = new IntersectionObserver((entries) => {
        entries.forEach((entry) => {
            entry.target.classList.toggle('is-visible', entry.isIntersecting);
        });
    }, { threshold: 0.05, rootMargin: '0px 0px 18% 0px' });

    targets.forEach((target) => revealObserver?.observe(target));
});

onBeforeUnmount(() => {
    revealObserver?.disconnect();
});
</script>

<template>
    <Head title="Eduminio | A clearer way to manage your school">
        <meta name="description" content="Bring student admissions, school staff, academic setup, and teaching assignments into one organized school workspace with Eduminio." />
        <meta name="theme-color" content="#f5f8fc" />
    </Head>

    <div ref="landingRoot" class="landing-page" :class="{ 'motion-ready': motionReady }">
        <header class="sticky top-0 z-40 border-b border-slate-200/80 bg-white/90 backdrop-blur-xl">
            <nav class="mx-auto flex h-[72px] max-w-7xl items-center justify-between gap-5 px-5 sm:px-8" aria-label="Main navigation">
                <a href="#home" aria-label="Eduminio home" class="shrink-0"><AppLogo /></a>

                <div class="hidden items-center gap-7 lg:flex">
                    <a href="#workspace" class="landing-nav-link">Platform</a>
                    <a href="#features" class="landing-nav-link">Features</a>
                    <a href="#how-it-works" class="landing-nav-link">How it works</a>
                    <a href="#plans" class="landing-nav-link">Plans</a>
                </div>

                <div class="hidden items-center gap-2 sm:flex">
                    <Link :href="loginHref" class="landing-button landing-button-secondary">{{ loginLabel }}</Link>
                    <Link href="/school-application" class="landing-button landing-button-primary">Buy a plan <ArrowRight class="size-4" /></Link>
                </div>

                <button
                    type="button"
                    class="inline-flex size-10 items-center justify-center rounded-xl border border-slate-200 text-slate-700 sm:hidden"
                    :aria-expanded="mobileMenuOpen"
                    aria-label="Toggle navigation"
                    @click="mobileMenuOpen = !mobileMenuOpen"
                >
                    <X v-if="mobileMenuOpen" class="size-5" />
                    <Menu v-else class="size-5" />
                </button>
            </nav>

            <div v-if="mobileMenuOpen" class="border-t border-slate-200 bg-white px-5 py-4 sm:hidden">
                <div class="grid gap-1">
                    <a v-for="item in [
                        { label: 'Platform', href: '#workspace' },
                        { label: 'Features', href: '#features' },
                        { label: 'How it works', href: '#how-it-works' },
                        { label: 'Plans', href: '#plans' },
                    ]" :key="item.href" :href="item.href" class="rounded-lg px-3 py-2.5 text-sm text-slate-700 hover:bg-emerald-50" @click="mobileMenuOpen = false">
                        {{ item.label }}
                    </a>
                </div>
                <div class="mt-3 grid grid-cols-2 gap-2">
                    <Link :href="loginHref" class="landing-button landing-button-secondary justify-center">{{ loginLabel }}</Link>
                    <Link href="/school-application" class="landing-button landing-button-primary justify-center">Buy a plan</Link>
                </div>
            </div>
        </header>

        <main id="home">
            <section class="hero-section relative isolate overflow-hidden border-b border-slate-200/80">
                <div class="hero-orb hero-orb-blue" aria-hidden="true" />
                <div class="hero-orb hero-orb-mint" aria-hidden="true" />

                <div class="relative mx-auto flex min-h-[590px] max-w-6xl flex-col items-center justify-center px-5 py-20 text-center sm:min-h-[650px] sm:px-8 sm:py-24">
                    <div data-reveal="brand" class="hero-brand inline-flex items-center gap-3 rounded-2xl border border-white/80 bg-white/75 px-5 py-3 shadow-[0_18px_50px_-34px_rgba(15,23,42,.5)] backdrop-blur-md">
                        <AppLogoIcon class="size-12" />
                        <span class="text-2xl font-semibold tracking-[-0.045em] text-[#17324d] sm:text-3xl">Eduminio</span>
                    </div>

                    <p data-reveal class="mt-9 inline-flex items-center gap-2 rounded-full border border-blue-100 bg-white/75 px-3.5 py-2 text-[10px] font-bold uppercase tracking-[0.15em] text-blue-800 shadow-sm sm:text-xs">
                        <span class="size-2 rounded-full bg-emerald-500" /> School management, made clearer
                    </p>
                    <h1 data-reveal class="mt-5 max-w-4xl text-4xl leading-[1.04] font-semibold tracking-[-0.055em] text-slate-950 sm:text-6xl lg:text-7xl">
                        More focus on learning.<br class="hidden sm:block" /> Less friction in school admin.
                    </h1>
                    <p data-reveal class="mt-5 max-w-3xl text-base leading-7 text-slate-600 sm:text-lg sm:leading-8">
                        Admissions, fees, results, and student access—connected in one simple school workspace.
                    </p>
                    <div data-reveal class="mt-8 flex w-full flex-col justify-center gap-3 sm:w-auto sm:flex-row">
                        <Link href="/school-application" class="landing-button landing-button-primary h-12 px-6 text-sm">Buy a plan <ArrowRight class="size-4" /></Link>
                        <Link :href="loginHref" class="landing-button landing-button-secondary h-12 px-6 text-sm">{{ loginLabel }}</Link>
                    </div>
                    <div data-reveal class="mt-8 flex flex-wrap items-center justify-center gap-x-6 gap-y-2 text-xs font-medium text-slate-500">
                        <span class="inline-flex items-center gap-1.5"><Check class="size-3.5 text-emerald-600" /> School-managed accounts</span>
                        <span class="inline-flex items-center gap-1.5"><Check class="size-3.5 text-emerald-600" /> Clear academic structure</span>
                        <span class="inline-flex items-center gap-1.5"><Check class="size-3.5 text-emerald-600" /> Simple onboarding</span>
                    </div>
                    <a href="#workspace" aria-label="Scroll to the Eduminio platform preview" class="mt-12 flex size-10 items-center justify-center rounded-full border border-slate-200 bg-white/80 text-slate-500 transition hover:-translate-y-0.5 hover:text-emerald-800">
                        <ArrowRight class="size-4 rotate-90" />
                    </a>
                </div>
            </section>

            <section id="workspace" class="border-y border-slate-200 bg-white px-5 py-16 sm:px-8 sm:py-24">
                <div class="mx-auto max-w-7xl">
                    <div class="mx-auto max-w-2xl text-center" data-reveal>
                        <p class="landing-eyebrow justify-center"><span>01</span> · A connected school day</p>
                        <h2 class="landing-heading mt-4">More of the school journey, in view.</h2>
                        <p class="mt-4 text-sm leading-7 text-slate-600 sm:text-base">Explore the next parts of the Eduminio experience through these interface previews.</p>
                    </div>

                    <div class="mt-10 grid items-stretch gap-5 lg:grid-cols-2">
                        <article data-reveal class="preview-card preview-card-fees">
                            <div class="flex items-start justify-between gap-4">
                                <div>
                                    <span class="preview-number">01 / FINANCE</span>
                                    <h3 class="mt-2 text-xl font-semibold tracking-tight text-slate-950">Fees, with a clearer picture.</h3>
                                </div>
                                <span class="preview-badge">Preview</span>
                            </div>
                            <p class="mt-3 max-w-lg text-sm leading-6 text-slate-600">A focused view of fee plans, payments, balances, and collection progress—designed to help school teams follow up with confidence.</p>
                            <figure class="browser-art scroll-growing-mockup mini-browser-art mt-6">
                                <img
                                    src="/images/eduminio/fees-management-preview.png"
                                    width="1585"
                                    height="992"
                                    alt="Eduminio fees management interface concept showing balances, invoices, payments, and a collection summary"
                                    loading="lazy"
                                    decoding="async"
                                />
                            </figure>
                            <p class="mt-3 text-[11px] leading-5 text-slate-400">Preview concept · fee management is not available yet</p>
                        </article>

                        <article data-reveal class="preview-card preview-card-results">
                            <div class="flex items-start justify-between gap-4">
                                <div>
                                    <span class="preview-number">02 / ACADEMICS</span>
                                    <h3 class="mt-2 text-xl font-semibold tracking-tight text-slate-950">Results, made easier to understand.</h3>
                                </div>
                                <span class="preview-badge preview-badge-violet">Preview</span>
                            </div>
                            <p class="mt-3 max-w-lg text-sm leading-6 text-slate-600">Bring class performance, subject marks, and report cards into a simple view for educators and families.</p>
                            <figure class="browser-art scroll-growing-mockup mini-browser-art mt-6">
                                <img
                                    src="/images/eduminio/results-report-cards-preview.png"
                                    width="1585"
                                    height="992"
                                    alt="Eduminio results and report cards interface concept showing class performance and student marks"
                                    loading="lazy"
                                    decoding="async"
                                />
                            </figure>
                            <p class="mt-3 text-[11px] leading-5 text-slate-400">Preview concept · results and report cards are not available yet</p>
                        </article>
                    </div>
                </div>
            </section>

            <section class="overflow-hidden bg-[#f5f8fc] px-5 py-16 sm:px-8 sm:py-24">
                <div class="mx-auto max-w-7xl">
                    <div class="grid items-end gap-6 lg:grid-cols-[.72fr_1.28fr]">
                        <div data-reveal>
                            <p class="landing-eyebrow"><span>02</span> · Student records</p>
                            <h2 class="landing-heading mt-4">Every student record, easy to find.</h2>
                        </div>
                        <p data-reveal class="max-w-2xl text-sm leading-7 text-slate-600 sm:text-base">
                            Follow a student from admission to their class profile. Keep roll numbers, guardian contacts, sections, and status visible in one organized directory.
                        </p>
                    </div>

                    <div data-reveal class="mt-10">
                        <figure class="browser-art scroll-growing-mockup student-browser-art">
                            <img
                                src="/images/eduminio/students-directory.png"
                                width="1586"
                                height="992"
                                alt="Eduminio student directory shown in a desktop browser, with search, class filters, student records, guardians, and status"
                                loading="lazy"
                                decoding="async"
                            />
                        </figure>
                        <p class="mt-3 text-center text-[11px] font-medium text-slate-400">Product illustration · sample student records</p>
                    </div>
                </div>
            </section>

            <section class="overflow-hidden bg-[#eef4fb] px-5 py-16 sm:px-8 sm:py-24">
                <div class="mx-auto grid max-w-7xl items-center gap-10 lg:grid-cols-[1fr_.82fr] lg:gap-16">
                    <div data-reveal class="order-2 max-w-xl lg:order-1">
                        <p class="landing-eyebrow"><span>03</span> · Made for students</p>
                        <h2 class="landing-heading mt-4">A student portal that fits in their pocket.</h2>
                        <p class="mt-5 text-sm leading-7 text-slate-600 sm:text-base">A mobile-first space for students to stay close to their school information, learning progress, and important updates.</p>
                        <ul class="mt-6 space-y-3 text-sm text-slate-700">
                            <li class="flex items-center gap-3"><span class="flex size-7 items-center justify-center rounded-full bg-white text-emerald-700 shadow-sm"><Check class="size-4" /></span>Personal student profile and school details</li>
                            <li class="flex items-center gap-3"><span class="flex size-7 items-center justify-center rounded-full bg-white text-emerald-700 shadow-sm"><Check class="size-4" /></span>A mobile-friendly way to check progress</li>
                            <li class="flex items-center gap-3"><span class="flex size-7 items-center justify-center rounded-full bg-white text-emerald-700 shadow-sm"><Check class="size-4" /></span>Clear updates for the school community</li>
                        </ul>
                        <p class="mt-5 text-xs leading-5 text-slate-500">Portal preview · student and teacher portals are planned for a later release.</p>
                    </div>

                    <figure data-reveal="from-left" class="mobile-portal-art order-1 mx-auto w-full max-w-[320px] lg:order-2">
                        <img
                            src="/images/eduminio/student-portal-mobile-preview.png"
                            alt="Eduminio student portal preview displayed on a mobile phone, with profile, progress, and school information"
                            loading="lazy"
                            decoding="async"
                        />
                    </figure>
                </div>
            </section>

            <section id="features" class="mx-auto max-w-7xl px-5 py-16 sm:px-8 sm:py-24">
                <div data-reveal class="mx-auto max-w-2xl text-center">
                    <p class="landing-eyebrow justify-center">The tools behind a smoother school day</p>
                    <h2 class="landing-heading mt-4">A strong foundation for your school workspace.</h2>
                    <p class="mt-4 text-sm leading-7 text-slate-600 sm:text-base">Start with the people and academic structure your school already manages every day.</p>
                </div>

                <div class="mt-10 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <article data-reveal class="feature-card">
                        <span class="feature-icon bg-blue-50 text-blue-700"><UsersRound class="size-5" /></span>
                        <h3 class="mt-4 font-semibold text-slate-950">Student admissions</h3>
                        <p class="mt-2 text-sm leading-6 text-slate-600">Capture student and guardian details, assign roll numbers, and manage profiles.</p>
                    </article>
                    <article data-reveal class="feature-card">
                        <span class="feature-icon bg-violet-50 text-violet-700"><GraduationCap class="size-5" /></span>
                        <h3 class="mt-4 font-semibold text-slate-950">Staff & teachers</h3>
                        <p class="mt-2 text-sm leading-6 text-slate-600">Keep staff categories, employment details, and teacher records together.</p>
                    </article>
                    <article data-reveal class="feature-card">
                        <span class="feature-icon bg-amber-50 text-amber-700"><CalendarDays class="size-5" /></span>
                        <h3 class="mt-4 font-semibold text-slate-950">Academic setup</h3>
                        <p class="mt-2 text-sm leading-6 text-slate-600">Organize academic years, holidays, classes, sections, and subjects.</p>
                    </article>
                    <article data-reveal class="feature-card">
                        <span class="feature-icon bg-emerald-50 text-emerald-700"><Layers3 class="size-5" /></span>
                        <h3 class="mt-4 font-semibold text-slate-950">Teaching assignments</h3>
                        <p class="mt-2 text-sm leading-6 text-slate-600">Connect class teachers and subject teachers to the right sections.</p>
                    </article>
                </div>
            </section>

            <section id="how-it-works" class="border-y border-slate-200 bg-white px-5 py-16 sm:px-8 sm:py-24">
                <div class="mx-auto max-w-7xl">
                    <div data-reveal class="max-w-2xl">
                        <p class="landing-eyebrow">A simple start</p>
                        <h2 class="landing-heading mt-4">From school setup to everyday use.</h2>
                    </div>
                    <div class="mt-9 grid gap-4 md:grid-cols-3">
                        <article data-reveal class="step-card">
                            <span class="step-index">01</span>
                            <h3 class="mt-5 font-semibold text-slate-950">Set up your school</h3>
                            <p class="mt-2 text-sm leading-6 text-slate-600">Choose your academic year and configure classes, sections, subjects, and holidays.</p>
                        </article>
                        <article data-reveal class="step-card">
                            <span class="step-index">02</span>
                            <h3 class="mt-5 font-semibold text-slate-950">Add your people</h3>
                            <p class="mt-2 text-sm leading-6 text-slate-600">Create student, guardian, teacher, and staff records in their school workspace.</p>
                        </article>
                        <article data-reveal class="step-card">
                            <span class="step-index">03</span>
                            <h3 class="mt-5 font-semibold text-slate-950">Connect teaching</h3>
                            <p class="mt-2 text-sm leading-6 text-slate-600">Assign teachers to classes and subjects, with section responsibilities easy to follow.</p>
                        </article>
                    </div>
                </div>
            </section>

            <section class="mx-auto max-w-7xl px-5 py-16 sm:px-8 sm:py-24">
                <div class="grid gap-4 md:grid-cols-3">
                    <article data-reveal class="trust-card"><ShieldCheck class="size-6 text-emerald-700" /><h3 class="mt-4 font-semibold text-slate-950">Account protection</h3><p class="mt-2 text-sm leading-6 text-slate-600">Email verification and password recovery help users manage access to their account.</p></article>
                    <article data-reveal class="trust-card"><Layers3 class="size-6 text-blue-700" /><h3 class="mt-4 font-semibold text-slate-950">School workspaces</h3><p class="mt-2 text-sm leading-6 text-slate-600">School administrators manage their own school’s records and academic setup.</p></article>
                    <article data-reveal class="trust-card"><BookOpen class="size-6 text-violet-700" /><h3 class="mt-4 font-semibold text-slate-950">A growing platform</h3><p class="mt-2 text-sm leading-6 text-slate-600">The foundation is in place for more school tools and student-facing experiences.</p></article>
                </div>
            </section>

            <section id="plans" class="border-y border-slate-200 bg-[#f5f8fc] px-5 py-16 sm:px-8 sm:py-24">
                <div class="mx-auto max-w-7xl">
                    <div data-reveal class="flex flex-col gap-5 border-b border-slate-200 pb-7 md:flex-row md:items-end md:justify-between">
                        <div class="max-w-2xl">
                            <p class="landing-eyebrow">Plans for schools</p>
                            <h2 class="landing-heading mt-4">Choose a plan that fits your school.</h2>
                            <p class="mt-4 text-sm leading-7 text-slate-600 sm:text-base">View available plans, submit your school details, and follow the payment instructions for manual verification.</p>
                        </div>
                        <span class="inline-flex shrink-0 items-center gap-2 text-xs font-medium text-slate-500"><Check class="size-4 text-emerald-600" /> Secure manual payment review</span>
                    </div>

                    <div v-if="plans.length" class="mt-7 grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                        <article v-for="plan in plans" :key="plan.id" data-reveal class="plan-card">
                            <p class="text-xs font-bold uppercase tracking-[0.12em] text-emerald-800">{{ plan.duration_months }} month{{ plan.duration_months === 1 ? '' : 's' }}</p>
                            <h3 class="mt-2 text-xl font-semibold text-slate-950">{{ plan.name }}</h3>
                            <p class="mt-3 min-h-12 text-sm leading-6 text-slate-600">{{ plan.description || 'A school workspace plan configured for your institution.' }}</p>
                            <p class="mt-5 text-3xl font-semibold tracking-tight text-slate-950">PKR {{ plan.price_pkr.toLocaleString() }}<span class="ml-1 text-xs font-medium text-slate-500">/ {{ plan.duration_months }} mo</span></p>
                            <ul v-if="plan.features?.length" class="mt-5 flex-1 space-y-2 border-t border-slate-100 pt-4">
                                <li v-for="feature in plan.features.slice(0, 5)" :key="feature" class="flex items-start gap-2 text-sm text-slate-600"><Check class="mt-0.5 size-4 shrink-0 text-emerald-600" />{{ feature }}</li>
                            </ul>
                            <Link :href="`/school-application?plan=${plan.id}`" class="landing-button landing-button-primary mt-6 min-h-11 w-full justify-center">Buy this plan <ArrowRight class="size-4" /></Link>
                        </article>
                    </div>
                    <div v-else data-reveal class="mt-7 rounded-2xl border border-slate-200 bg-white p-6 sm:p-8">
                        <h3 class="font-semibold text-slate-950">Plans are being prepared</h3>
                        <p class="mt-2 text-sm leading-6 text-slate-600">Talk to our team about setting up a plan for your school.</p>
                        <a :href="whatsappHref" target="_blank" rel="noreferrer" class="landing-button landing-button-primary mt-5">Contact Eduminio <ArrowRight class="size-4" /></a>
                    </div>
                    <p v-if="plans.length" class="mt-4 text-xs leading-5 text-slate-500">Bank transfer and Easypaisa instructions appear in the application form. Upload a receipt so the payment can be reviewed.</p>
                </div>
            </section>

            <section id="contact" class="px-5 py-16 sm:px-8 sm:py-20">
                <div data-reveal class="cta-panel mx-auto flex max-w-7xl flex-col gap-7 rounded-[2rem] p-7 text-white sm:p-10 lg:flex-row lg:items-center lg:justify-between">
                    <div class="max-w-2xl">
                        <p class="text-xs font-bold uppercase tracking-[0.15em] text-emerald-200">Your school, more organized</p>
                        <h2 class="mt-3 text-3xl font-semibold tracking-[-0.04em] sm:text-4xl">Give your school team a clearer place to work.</h2>
                        <p class="mt-3 text-sm leading-6 text-emerald-50 sm:text-base">Choose a plan to begin, or contact us for a walkthrough of Eduminio.</p>
                    </div>
                    <div class="flex shrink-0 flex-col gap-3 sm:flex-row">
                        <Link href="/school-application" class="landing-button landing-button-light">Buy a plan <ArrowRight class="size-4" /></Link>
                        <a :href="whatsappHref" target="_blank" rel="noreferrer" class="landing-button landing-button-outline-light">Contact us</a>
                    </div>
                </div>
            </section>
        </main>

        <footer class="border-t border-slate-200 bg-white">
            <div class="mx-auto flex max-w-7xl flex-col gap-5 px-5 py-7 sm:px-8 md:flex-row md:items-center md:justify-between">
                <a href="#home" class="flex items-center gap-2.5"><AppLogoIcon class="size-9" /><span class="font-semibold tracking-tight text-[#17324d]">Eduminio</span></a>
                <div class="flex flex-wrap gap-x-5 gap-y-2 text-xs text-slate-500">
                    <a href="#features" class="hover:text-emerald-800">Features</a>
                    <a href="#plans" class="hover:text-emerald-800">Plans</a>
                    <a :href="`mailto:${contact.email}`" class="hover:text-emerald-800">Email</a>
                    <a :href="whatsappHref" target="_blank" rel="noreferrer" class="hover:text-emerald-800">WhatsApp</a>
                    <Link :href="loginHref" class="hover:text-emerald-800">{{ loginLabel }}</Link>
                </div>
                <span class="text-xs text-slate-500">© {{ new Date().getFullYear() }} Eduminio</span>
            </div>
        </footer>
    </div>
</template>

<style scoped>
.landing-page {
    --ink: #10253f;
    --muted: #607187;
    --line: #dce5ef;
}

.landing-nav-link {
    color: #52647a;
    font-size: .875rem;
    font-weight: 550;
    transition: color 180ms ease;
}

.landing-nav-link:hover { color: #087c69; }

.landing-button {
    display: inline-flex;
    align-items: center;
    gap: .55rem;
    border-radius: .85rem;
    padding: .65rem 1rem;
    font-size: .875rem;
    font-weight: 650;
    transition: transform 180ms ease, background-color 180ms ease, border-color 180ms ease, box-shadow 180ms ease;
}

.landing-button:hover { transform: translateY(-1px); }
.landing-button:focus-visible, .landing-nav-link:focus-visible { outline: 3px solid #93c5fd; outline-offset: 3px; }
.landing-button-primary { color: white; background: #087c69; box-shadow: 0 8px 20px -13px rgb(8 124 105 / 70%); }
.landing-button-primary:hover { background: #066b5b; box-shadow: 0 12px 24px -15px rgb(8 124 105 / 80%); }
.landing-button-secondary { color: #243a52; border: 1px solid #cfdae6; background: rgb(255 255 255 / 88%); }
.landing-button-secondary:hover { border-color: #95cdbf; background: #f3fbf8; }
.landing-button-light { color: #075b4e; background: white; }
.landing-button-light:hover { background: #eafff7; }
.landing-button-outline-light { color: white; border: 1px solid rgb(255 255 255 / 38%); background: rgb(255 255 255 / 7%); }
.landing-button-outline-light:hover { background: rgb(255 255 255 / 15%); }

.hero-section { background: linear-gradient(145deg, #fbfdff 0%, #f5f8fc 48%, #eff8f5 100%); }
.hero-orb { position: absolute; z-index: -1; width: 30rem; height: 30rem; border-radius: 9999px; filter: blur(86px); opacity: .42; pointer-events: none; }
.hero-orb-blue { top: -16rem; left: 4%; background: #bfdbfe; }
.hero-orb-mint { right: -8rem; bottom: -23rem; background: #b7eee0; }

.landing-eyebrow { display: flex; align-items: center; gap: .5rem; color: #0d7667; font-size: .7rem; font-weight: 750; letter-spacing: .14em; text-transform: uppercase; }
.landing-eyebrow span { color: #8092a7; }
.landing-heading { max-width: 47rem; color: var(--ink); font-size: clamp(2rem, 4.1vw, 3.35rem); font-weight: 650; line-height: 1.08; letter-spacing: -.052em; }

.browser-art { position: relative; isolation: isolate; overflow: hidden; border: 1px solid #dbe4ed; border-radius: 1.35rem; background: #fff; box-shadow: 0 22px 54px -42px rgb(16 37 63 / 44%), 0 4px 12px -8px rgb(16 37 63 / 20%); transition: border-color 800ms ease, box-shadow 800ms ease; }
.browser-art::before { position: absolute; z-index: -1; inset: 11% 13%; border-radius: 2rem; background: rgb(96 165 250 / 47%); content: ''; filter: blur(58px); opacity: 0; transition: opacity 900ms ease 120ms, transform 900ms cubic-bezier(.16,1,.3,1) 120ms; transform: scale(.72); }
.browser-art img { display: block; width: 100%; height: auto; }
.scroll-growing-mockup { transform-origin: center center; }
.mini-browser-art { border-radius: 1rem; }
.student-browser-art { margin-inline: auto; max-width: 1180px; }
.mobile-portal-art { position: relative; isolation: isolate; border-radius: 1.35rem; transition: box-shadow 800ms ease; }
.mobile-portal-art img { display: block; width: 100%; height: auto; filter: drop-shadow(0 28px 32px rgb(31 52 78 / 17%)); }

.preview-card, .feature-card, .step-card, .trust-card, .plan-card { border: 1px solid #dce5ef; border-radius: 1.35rem; background: white; box-shadow: 0 8px 28px -25px rgb(16 37 63 / 36%); }
.preview-card { padding: 1.25rem; }
.preview-number { color: #7c8fa4; font-size: .65rem; font-weight: 750; letter-spacing: .13em; }
.preview-badge { border: 1px solid #cdebdc; border-radius: 999px; background: #effaf4; padding: .35rem .65rem; color: #176447; font-size: .65rem; font-weight: 700; }
.preview-badge-violet { border-color: #e4d9fc; background: #f6f2ff; color: #6941a5; }
.preview-card-fees { background: linear-gradient(155deg, white 15%, #f5fbff 100%); }
.preview-card-results { background: linear-gradient(155deg, white 15%, #faf7ff 100%); }
.feature-card { padding: 1.25rem; }
.feature-icon { display: inline-flex; width: 2.65rem; height: 2.65rem; align-items: center; justify-content: center; border-radius: .9rem; }
.step-card { min-height: 210px; padding: 1.4rem; }
.step-index { display: inline-flex; width: 2.4rem; height: 2.4rem; align-items: center; justify-content: center; border: 1px solid #cdebdc; border-radius: .8rem; background: #effaf4; color: #087c69; font-size: .75rem; font-weight: 750; }
.trust-card { padding: 1.4rem; }
.plan-card { display: flex; flex-direction: column; padding: 1.5rem; }
.cta-panel { background: radial-gradient(ellipse at 90% 10%, rgb(45 212 191 / 26%), transparent 35%), linear-gradient(120deg, #102c48 0%, #0b554f 58%, #087c69 100%); box-shadow: 0 28px 58px -42px rgb(12 68 78 / 68%); }

.motion-ready [data-reveal] { opacity: 0; filter: blur(14px); transform: translate3d(0, 34px, 0) scale(.97); transition: opacity 860ms cubic-bezier(.16,1,.3,1), filter 860ms cubic-bezier(.16,1,.3,1), transform 860ms cubic-bezier(.16,1,.3,1); }
.motion-ready [data-reveal].is-visible { opacity: 1; filter: blur(0); transform: translate3d(0, 0, 0) scale(1); }
.motion-ready [data-reveal="brand"] { transform: translate3d(0, 12px, 0) scale(.94); filter: blur(18px); }
.motion-ready [data-reveal="brand"].is-visible { transform: translate3d(0, 0, 0) scale(1); filter: blur(0); }
.motion-ready [data-reveal="from-left"] { transform: translate3d(-120px, 10px, 0) scale(.84); filter: blur(18px) drop-shadow(0 0 0 rgb(59 130 246 / 0%)); }
.motion-ready [data-reveal="from-left"].is-visible { transform: translate3d(0, 0, 0) scale(1); filter: blur(0) drop-shadow(0 24px 32px rgb(37 99 235 / 30%)); }
.motion-ready .mobile-portal-art.is-visible { box-shadow: 0 0 0 5px rgb(219 234 254 / 62%), 0 28px 70px -36px rgb(37 99 235 / 48%); }

/* These keyframes are driven by scroll position, not by a playback timer. */
@supports (animation-timeline: view()) {
    .scroll-growing-mockup {
        animation: browser-mockup-grow linear both;
        animation-timeline: view(block);
        animation-range: entry 0% cover 42%;
    }

    @keyframes browser-mockup-grow {
        from {
            opacity: .28;
            filter: blur(16px);
            transform: translate3d(0, .7in, 0) scale(.86);
            border-color: #dbe4ed;
            box-shadow: 0 12px 32px -28px rgb(16 37 63 / 24%);
        }

        to {
            opacity: 1;
            filter: blur(0);
            transform: translate3d(0, 0, 0) scale(1.035);
            border-color: #bfdbfe;
            box-shadow: 0 0 0 5px rgb(219 234 254 / 62%), 0 32px 72px -38px rgb(37 99 235 / 42%), 0 8px 18px -12px rgb(16 37 63 / 24%);
        }
    }

}

@media (max-width: 640px) {
    .hero-orb { width: 21rem; height: 21rem; filter: blur(62px); }
    .preview-card { padding: 1rem; }
    .browser-art { border-radius: 1rem; }
}

@media (prefers-reduced-motion: reduce) {
    *, *::before, *::after { scroll-behavior: auto !important; animation-duration: .01ms !important; animation-iteration-count: 1 !important; transition-duration: .01ms !important; }
    .motion-ready [data-reveal], .motion-ready [data-reveal="brand"], .motion-ready [data-reveal="window"], .motion-ready [data-reveal="from-left"] { opacity: 1; filter: none; transform: none; }
    .scroll-growing-mockup { animation: none !important; opacity: 1; filter: none; transform: none; border-color: #dbe4ed; box-shadow: 0 22px 54px -42px rgb(16 37 63 / 44%), 0 4px 12px -8px rgb(16 37 63 / 20%); }
}
</style>
