<script setup>
import { Head, Link } from '@inertiajs/vue3';

defineProps({
    rfqs: { type: Object, required: true },
});
</script>

<template>
    <Head title="استعلام‌های من" />

    <div dir="rtl" class="min-h-screen bg-slate-50 p-6 text-slate-800">
        <header class="mb-6 flex items-center justify-between">
            <h1 class="text-2xl font-bold">استعلام‌های من</h1>
            <Link href="/trade/rfqs/create" class="rounded-lg bg-sky-600 px-4 py-2 text-white hover:bg-sky-700">
                استعلام جدید
            </Link>
        </header>

        <div class="rounded-xl bg-white p-4 shadow-sm">
            <table class="w-full text-right text-sm">
                <thead class="text-slate-500">
                    <tr>
                        <th class="pb-2">عنوان</th>
                        <th class="pb-2">مقصد</th>
                        <th class="pb-2">ارز / اینکوترم</th>
                        <th class="pb-2">وضعیت</th>
                        <th class="pb-2">اقدام</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="rfq in rfqs.data" :key="rfq.id" class="border-t">
                        <td class="py-2">{{ rfq.title }}</td>
                        <td class="py-2">{{ rfq.destination_country }} {{ rfq.destination_port }}</td>
                        <td class="py-2">{{ rfq.currency }} / {{ rfq.incoterm }}</td>
                        <td class="py-2">{{ rfq.status }}</td>
                        <td class="py-2">
                            <Link :href="`/trade/rfqs/${rfq.id}`" class="text-sky-600 hover:underline">مشاهده و پیشنهادها</Link>
                        </td>
                    </tr>
                    <tr v-if="!rfqs.data?.length">
                        <td colspan="5" class="py-4 text-center text-slate-400">استعلامی ثبت نشده است.</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
