<script setup>
import { Head, Link } from '@inertiajs/vue3';

defineProps({
    funnel: { type: Object, required: true },
    taskPerks: { type: Object, required: true },
    recentRfqs: { type: Array, default: () => [] },
});

const stages = [
    { key: 'draft', label: 'پیش‌نویس' },
    { key: 'published', label: 'منتشرشده' },
    { key: 'collecting', label: 'در حال دریافت پیشنهاد' },
    { key: 'closed', label: 'بسته' },
];
</script>

<template>
    <Head title="میز کار کارگزار" />

    <div dir="rtl" class="min-h-screen bg-slate-50 p-6 text-slate-800">
        <header class="mb-6 flex items-center justify-between">
            <div>
                <h1 class="text-2xl font-bold">میز کار کارگزار</h1>
                <p class="text-sm text-slate-500">قیف معاملات و کارتابل — شروع روز از همین‌جاست.</p>
            </div>
            <Link href="/trade/rfqs/create" class="rounded-lg bg-sky-600 px-4 py-2 text-white hover:bg-sky-700">
                استعلام جدید
            </Link>
        </header>

        <!-- قیف معاملات -->
        <section class="mb-6 grid grid-cols-2 gap-4 md:grid-cols-4">
            <div v-for="stage in stages" :key="stage.key" class="rounded-xl bg-white p-4 shadow-sm">
                <div class="text-sm text-slate-500">{{ stage.label }}</div>
                <div class="mt-1 text-3xl font-bold">{{ funnel[stage.key] ?? 0 }}</div>
            </div>
        </section>

        <!-- کارتابل -->
        <section class="mb-6 grid grid-cols-1 gap-4 md:grid-cols-3">
            <div class="rounded-xl border border-amber-200 bg-amber-50 p-4">
                <div class="text-sm text-amber-700">پیشنهاد در انتظار تأیید</div>
                <div class="text-2xl font-bold">{{ taskPerks.quotes_pending_approval }}</div>
            </div>
            <div class="rounded-xl border border-sky-200 bg-sky-50 p-4">
                <div class="text-sm text-sky-700">قرارداد در انتظار امضا</div>
                <div class="text-2xl font-bold">{{ taskPerks.contracts_pending_signature }}</div>
            </div>
            <div class="rounded-xl border border-rose-200 bg-rose-50 p-4">
                <div class="text-sm text-rose-700">استعلام بدون پیشنهاد</div>
                <div class="text-2xl font-bold">{{ taskPerks.rfqs_without_quotes }}</div>
            </div>
        </section>

        <!-- آخرین استعلام‌ها -->
        <section class="rounded-xl bg-white p-4 shadow-sm">
            <h2 class="mb-3 font-semibold">آخرین استعلام‌ها</h2>
            <table class="w-full text-right text-sm">
                <thead class="text-slate-500">
                    <tr>
                        <th class="pb-2">عنوان</th>
                        <th class="pb-2">خریدار</th>
                        <th class="pb-2">وضعیت</th>
                        <th class="pb-2">اقدام</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="rfq in recentRfqs" :key="rfq.id" class="border-t">
                        <td class="py-2">{{ rfq.title }}</td>
                        <td class="py-2">{{ rfq.buyer?.name }}</td>
                        <td class="py-2">{{ rfq.status }}</td>
                        <td class="py-2">
                            <Link :href="`/trade/rfqs/${rfq.id}`" class="text-sky-600 hover:underline">مشاهده</Link>
                        </td>
                    </tr>
                    <tr v-if="!recentRfqs.length">
                        <td colspan="4" class="py-4 text-center text-slate-400">هنوز استعلامی ثبت نشده است.</td>
                    </tr>
                </tbody>
            </table>
        </section>
    </div>
</template>
