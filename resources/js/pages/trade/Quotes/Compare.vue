<script setup>
import { Head } from '@inertiajs/vue3';

defineProps({
    rfq: { type: Object, required: true },
    revealed: { type: Boolean, default: false },
    rows: { type: Array, default: () => [] },
});

const lineLabels = {
    goods: 'قیمت کالا',
    freight: 'کرایه تا مقصد',
    insurance: 'بیمه',
    duty: 'حقوق ورودی مقصد',
    clearance: 'ترخیص',
    warehousing: 'انبار',
    inspection: 'بازرسی',
    financing: 'تأمین مالی/انتقال',
    risk: 'ضریب ریسک',
};
</script>

<template>
    <Head title="مقایسهٔ بهای تمام‌شده" />

    <div dir="rtl" class="min-h-screen bg-slate-50 p-6 text-slate-800">
        <h1 class="mb-1 text-2xl font-bold">مقایسهٔ بهای تمام‌شده در مقصد</h1>
        <p class="mb-4 text-sm text-slate-500">
            استعلام: {{ rfq.title }} — مرتب‌سازی بر پایهٔ بهای تمام‌شده (نه قیمت خام FOB/CIF).
        </p>

        <div v-if="!revealed" class="rounded-xl bg-amber-50 p-4 text-amber-800">
            پیشنهادها پس از دریافت حداقل ۳ پیشنهاد تأییدشده قابل مقایسه نمایش داده می‌شوند.
        </div>

        <div v-else class="overflow-x-auto rounded-xl bg-white p-4 shadow-sm">
            <table class="w-full min-w-[720px] text-right text-sm">
                <thead class="text-slate-500">
                    <tr>
                        <th class="pb-2">پیشنهاد</th>
                        <th class="pb-2">تأمین‌کننده</th>
                        <th class="pb-2">قیمت واحد (خام)</th>
                        <th class="pb-2">بهای تمام‌شده واحد</th>
                        <th class="pb-2">جزئیات هزینه</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="(row, i) in rows" :key="i" class="border-t align-top">
                        <td class="py-3 font-mono" dir="ltr">{{ row.quote_number }}</td>
                        <td class="py-3 font-mono" dir="ltr">{{ row.supplier_code ?? '—' }}</td>
                        <td class="py-3">{{ row.unit_price }} {{ row.landed.currency }}</td>
                        <td class="py-3">
                            <span class="font-bold">{{ row.landed.unit_landed }}</span>
                            <span v-if="i === 0" class="ms-2 rounded-full bg-emerald-50 px-2 py-0.5 text-xs text-emerald-700">بهترین ارزش</span>
                            <span v-if="row.anomaly_low" class="mt-1 block rounded-full bg-rose-50 px-2 py-0.5 text-xs text-rose-600">
                                قیمت غیرعادی پایین — مشخصات را بررسی کنید
                            </span>
                        </td>
                        <td class="py-3">
                            <ul class="space-y-0.5 text-slate-500">
                                <li v-for="(value, key) in row.landed.lines" :key="key" class="flex justify-between gap-6">
                                    <span>{{ lineLabels[key] ?? key }}</span>
                                    <span>{{ value }}</span>
                                </li>
                            </ul>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
