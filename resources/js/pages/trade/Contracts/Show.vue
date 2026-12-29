<script setup>
import { Head, useForm } from '@inertiajs/vue3';

const props = defineProps({
    contract: { type: Object, required: true },
    mismatchWarnings: { type: Array, default: () => [] },
});

const form = useForm({
    company_id: '',
    otp_code: '',
});

function sign() {
    form.post(`/trade/contracts/${props.contract.id}/sign`);
}
</script>

<template>
    <Head :title="contract.contract_number" />

    <div dir="rtl" class="min-h-screen bg-slate-50 p-6 text-slate-800">
        <h1 class="mb-1 text-2xl font-bold">{{ contract.title }}</h1>
        <p class="mb-4 text-sm text-slate-500">
            شماره: <span class="font-mono" dir="ltr">{{ contract.contract_number }}</span>
            · نوع: {{ contract.party_role === 'supply' ? 'قرارداد تأمین' : 'قرارداد فروش' }}
            · وضعیت: {{ contract.status }}
        </p>

        <div v-if="mismatchWarnings.length" class="mb-4 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800">
            <div class="font-semibold">هشدار مغایرت دو قرارداد:</div>
            <ul class="mt-1 list-inside list-disc">
                <li v-for="(warning, i) in mismatchWarnings" :key="i">{{ warning }}</li>
            </ul>
        </div>

        <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
            <!-- نسخه‌ها -->
            <section class="rounded-xl bg-white p-4 shadow-sm">
                <h2 class="mb-3 font-semibold">نسخه‌ها</h2>
                <div v-for="version in contract.versions" :key="version.id" class="mb-3 border-t pt-3 first:border-t-0 first:pt-0">
                    <div class="text-sm">
                        نسخه {{ version.version }}
                        <span class="ms-2 font-mono text-xs text-slate-400" dir="ltr">{{ version.hash?.slice(0, 16) }}…</span>
                    </div>
                    <pre class="mt-1 overflow-x-auto rounded bg-slate-50 p-2 text-xs" dir="ltr">{{ JSON.stringify(version.payload, null, 2) }}</pre>
                </div>
                <p v-if="!contract.versions?.length" class="text-sm text-slate-400">نسخه‌ای ثبت نشده است.</p>
            </section>

            <!-- امضاها -->
            <section class="rounded-xl bg-white p-4 shadow-sm">
                <h2 class="mb-3 font-semibold">امضاها</h2>
                <ul class="mb-4 space-y-1 text-sm">
                    <li v-for="sig in contract.signatures" :key="sig.id">
                        {{ sig.signer_company?.name }} — {{ sig.method }} — {{ sig.signed_at }}
                    </li>
                    <li v-if="!contract.signatures?.length" class="text-slate-400">هنوز امضایی ثبت نشده است.</li>
                </ul>

                <form v-if="contract.status !== 'signed'" @submit.prevent="sign" class="space-y-3 border-t pt-4">
                    <label class="block">
                        <span class="text-sm text-slate-600">شناسهٔ شرکت امضاکننده</span>
                        <input v-model="form.company_id" required class="mt-1 w-full rounded-lg border px-3 py-2" />
                    </label>
                    <label class="block">
                        <span class="text-sm text-slate-600">کد تأیید پیامکی (OTP)</span>
                        <input v-model="form.otp_code" required dir="ltr" class="mt-1 w-full rounded-lg border px-3 py-2 text-left" />
                    </label>
                    <button :disabled="form.processing" class="rounded-lg bg-sky-600 px-5 py-2 text-white hover:bg-sky-700 disabled:opacity-50">
                        امضا و ثبت هش سند
                    </button>
                    <p class="text-xs text-slate-400">
                        نسخهٔ امضاشده هرگز بازنویسی نمی‌شود؛ تغییر فقط با الحاقیهٔ شماره‌دار.
                    </p>
                </form>
            </section>
        </div>
    </div>
</template>
