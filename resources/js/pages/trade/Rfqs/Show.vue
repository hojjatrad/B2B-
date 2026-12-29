<script setup>
import { Head, Link, router } from '@inertiajs/vue3';

const props = defineProps({
    rfq: { type: Object, required: true },
    buyerListing: { type: Object, default: null },
    isBroker: { type: Boolean, default: false },
});

function publish() {
    router.post(`/trade/rfqs/${props.rfq.id}/publish`);
}
</script>

<template>
    <Head :title="rfq.title" />

    <div dir="rtl" class="min-h-screen bg-slate-50 p-6 text-slate-800">
        <header class="mb-6 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold">{{ rfq.title }}</h1>
                <p class="text-sm text-slate-500">
                    {{ rfq.destination_country }} — {{ rfq.destination_port }} · {{ rfq.currency }} · {{ rfq.incoterm }} · وضعیت: {{ rfq.status }}
                </p>
            </div>
            <div class="flex gap-2">
                <button v-if="isBroker && rfq.status === 'draft'" @click="publish" class="rounded-lg bg-emerald-600 px-4 py-2 text-white hover:bg-emerald-700">
                    انتشار و شروع تطبیق
                </button>
                <Link :href="`/trade/rfqs/${rfq.id}/compare`" class="rounded-lg bg-sky-600 px-4 py-2 text-white hover:bg-sky-700">
                    مقایسهٔ بهای تمام‌شده
                </Link>
            </div>
        </header>

        <!-- اقلام -->
        <section class="mb-6 rounded-xl bg-white p-4 shadow-sm">
            <h2 class="mb-3 font-semibold">اقلام استعلام</h2>
            <ul class="space-y-1 text-sm">
                <li v-for="item in rfq.items" :key="item.id">
                    {{ item.title }} — {{ item.quantity }} {{ item.unit }}
                </li>
            </ul>
        </section>

        <!-- پیشنهادهای بی‌نام (قاعدهٔ حداقل سه پیشنهاد) -->
        <section v-if="buyerListing" class="rounded-xl bg-white p-4 shadow-sm">
            <h2 class="mb-3 font-semibold">پیشنهادهای دریافت‌شده (بی‌نام)</h2>

            <div v-if="!buyerListing.revealed" class="rounded-lg bg-amber-50 p-4 text-amber-800 text-sm">
                {{ buyerListing.message }}
            </div>

            <table v-else class="w-full text-right text-sm">
                <thead class="text-slate-500">
                    <tr>
                        <th class="pb-2">کد پیشنهاد</th>
                        <th class="pb-2">تأمین‌کننده</th>
                        <th class="pb-2">قیمت واحد</th>
                        <th class="pb-2">تحویل</th>
                        <th class="pb-2">اعتبار تا</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="(q, i) in buyerListing.quotes" :key="i" class="border-t">
                        <td class="py-2 font-mono" dir="ltr">{{ q.quote_number }}</td>
                        <td class="py-2 font-mono" dir="ltr">{{ q.supplier_code }}</td>
                        <td class="py-2">{{ q.unit_price }} {{ q.currency }}</td>
                        <td class="py-2">{{ q.lead_time_days }} روز</td>
                        <td class="py-2">{{ q.valid_until }}</td>
                    </tr>
                </tbody>
            </table>
            <p class="mt-3 text-xs text-slate-400">
                نام و مشخصات تأمین‌کننده طبق سیاست بینامی پنهان است. مقایسه بر مبنای بهای تمام‌شده در مقصد انجام می‌شود.
            </p>
        </section>
    </div>
</template>
