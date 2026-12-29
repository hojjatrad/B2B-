<script setup>
import { Head, useForm } from '@inertiajs/vue3';

const form = useForm({
    buyer_company_id: '',
    title: '',
    category_id: '',
    destination_country: '',
    destination_port: '',
    currency: 'USD',
    incoterm: 'FOB',
    payment_terms: '',
    need_by: '',
    quote_deadline: '',
    confidentiality: 'normal',
    items: [{ title: '', quantity: '', unit: 'ton', spec: {} }],
});

function addItem() {
    form.items.push({ title: '', quantity: '', unit: 'ton', spec: {} });
}

function submit() {
    form.post('/trade/rfqs');
}
</script>

<template>
    <Head title="ثبت استعلام" />

    <div dir="rtl" class="min-h-screen bg-slate-50 p-6 text-slate-800">
        <h1 class="mb-1 text-2xl font-bold">استعلام جدید (RFQ)</h1>
        <p class="mb-6 text-sm text-slate-500">
            هرچه مشخصات دقیق‌تر، قیمت دقیق‌تر. نام شما به‌صورت بی‌نام به تأمین‌کننده می‌رسد.
        </p>

        <form @submit.prevent="submit" class="space-y-6 rounded-xl bg-white p-6 shadow-sm">
            <!-- گروه کالا -->
            <section>
                <h2 class="mb-3 font-semibold">کالا</h2>
                <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                    <label class="block">
                        <span class="text-sm text-slate-600">عنوان استعلام</span>
                        <input v-model="form.title" required class="mt-1 w-full rounded-lg border px-3 py-2" />
                    </label>
                    <label class="block">
                        <span class="text-sm text-slate-600">شناسهٔ شرکت خریدار</span>
                        <input v-model="form.buyer_company_id" required class="mt-1 w-full rounded-lg border px-3 py-2" />
                    </label>
                </div>
            </section>

            <!-- اقلام -->
            <section>
                <h2 class="mb-3 font-semibold">اقلام</h2>
                <div v-for="(item, i) in form.items" :key="i" class="mb-3 grid grid-cols-1 gap-3 md:grid-cols-3">
                    <input v-model="item.title" placeholder="عنوان قلم (مثلاً ورق گالوانیزه ۰.۵ میل)" required class="rounded-lg border px-3 py-2" />
                    <input v-model="item.quantity" type="number" min="0" step="any" placeholder="مقدار" required class="rounded-lg border px-3 py-2" />
                    <input v-model="item.unit" placeholder="واحد (ton/kg/...)" class="rounded-lg border px-3 py-2" />
                </div>
                <button type="button" @click="addItem" class="text-sm text-sky-600 hover:underline">+ افزودن قلم</button>
            </section>

            <!-- شرایط تجاری -->
            <section>
                <h2 class="mb-3 font-semibold">شرایط تجاری</h2>
                <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
                    <label class="block">
                        <span class="text-sm text-slate-600">ارز</span>
                        <select v-model="form.currency" class="mt-1 w-full rounded-lg border px-3 py-2">
                            <option>USD</option><option>EUR</option><option>AED</option><option>IRT</option>
                        </select>
                    </label>
                    <label class="block">
                        <span class="text-sm text-slate-600">اینکوترم</span>
                        <select v-model="form.incoterm" class="mt-1 w-full rounded-lg border px-3 py-2">
                            <option>FOB</option><option>CIF</option><option>CFR</option><option>DAP</option><option>EXW</option>
                        </select>
                    </label>
                    <label class="block">
                        <span class="text-sm text-slate-600">کشور مقصد (ISO)</span>
                        <input v-model="form.destination_country" maxlength="2" placeholder="IQ" class="mt-1 w-full rounded-lg border px-3 py-2" />
                    </label>
                    <label class="block">
                        <span class="text-sm text-slate-600">بندر/مقصد</span>
                        <input v-model="form.destination_port" class="mt-1 w-full rounded-lg border px-3 py-2" />
                    </label>
                    <label class="block">
                        <span class="text-sm text-slate-600">شرایط پرداخت</span>
                        <input v-model="form.payment_terms" placeholder="۳۰٪ پیش‌پرداخت، مانده با بارنامه" class="mt-1 w-full rounded-lg border px-3 py-2" />
                    </label>
                    <label class="block">
                        <span class="text-sm text-slate-600">سطح محرمانگی</span>
                        <select v-model="form.confidentiality" class="mt-1 w-full rounded-lg border px-3 py-2">
                            <option value="normal">عادی</option>
                            <option value="confidential">محرمانه</option>
                            <option value="nda">نیازمند NDA</option>
                        </select>
                    </label>
                </div>
            </section>

            <button :disabled="form.processing" class="rounded-lg bg-sky-600 px-6 py-2 text-white hover:bg-sky-700 disabled:opacity-50">
                ذخیرهٔ پیش‌نویس
            </button>
        </form>
    </div>
</template>
