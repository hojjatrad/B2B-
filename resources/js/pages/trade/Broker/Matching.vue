<script setup>
import { Head, router } from '@inertiajs/vue3';
import { ref } from 'vue';

const props = defineProps({
    rfq: { type: Object, required: true },
    matches: { type: Array, default: () => [] },
    singleSourceRisk: { type: Boolean, default: false },
    candidateCount: { type: Number, default: 0 },
});

const expanded = ref({});

function toggle(id) {
    expanded.value[id] = !expanded.value[id];
}

function invite(matchId) {
    router.post(`/trade/matches/${matchId}/invite`);
}

function ignore(matchId) {
    const reason = prompt('دلیل نادیده‌گرفتن این تأمین‌کننده (برای یادگیری مدل ثبت می‌شود):');
    if (reason) {
        router.post(`/trade/matches/${matchId}/ignore`, { reason });
    }
}
</script>

<template>
    <Head title="تطبیق تأمین‌کنندگان" />

    <div dir="rtl" class="min-h-screen bg-slate-50 p-6 text-slate-800">
        <h1 class="mb-1 text-2xl font-bold">تطبیق تأمین‌کنندگان</h1>
        <p class="mb-4 text-sm text-slate-500">
            استعلام: {{ rfq.title }} · کاندید واجد شرط: {{ candidateCount }}
        </p>

        <div v-if="singleSourceRisk" class="mb-4 rounded-lg border border-rose-200 bg-rose-50 p-3 text-sm text-rose-700">
            هشدار تک‌منبعی: برای این استعلام کمتر از ۳ تأمین‌کنندهٔ واجد شرط پیدا شده است. جذب تأمین‌کننده لازم است.
        </div>

        <div class="space-y-3">
            <article v-for="match in matches" :key="match.id" class="rounded-xl bg-white p-4 shadow-sm">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <span class="text-sm text-slate-400">#{{ match.rank }}</span>
                        <span class="ms-2 font-semibold">{{ match.supplier_name }}</span>
                        <span class="ms-3 rounded-full bg-sky-50 px-2 py-0.5 text-xs text-sky-700">
                            امتیاز {{ match.score }}
                        </span>
                        <span class="ms-2 text-xs text-slate-400">{{ match.status }}</span>
                    </div>
                    <div class="flex gap-2">
                        <button @click="invite(match.id)" class="rounded-lg bg-emerald-600 px-3 py-1.5 text-sm text-white hover:bg-emerald-700">
                            دعوت
                        </button>
                        <button @click="ignore(match.id)" class="rounded-lg bg-slate-100 px-3 py-1.5 text-sm hover:bg-slate-200">
                            نادیده گرفتن
                        </button>
                        <button @click="toggle(match.id)" class="rounded-lg bg-slate-100 px-3 py-1.5 text-sm hover:bg-slate-200">
                            دلیل امتیاز
                        </button>
                    </div>
                </div>

                <ul v-if="expanded[match.id]" class="mt-3 space-y-1 border-t pt-3 text-sm text-slate-600">
                    <li v-for="(reason, i) in match.reasons" :key="i" class="flex justify-between">
                        <span>{{ reason.note }}</span>
                        <span class="text-slate-400">{{ reason.points }} / {{ reason.weight }}</span>
                    </li>
                </ul>
            </article>

            <div v-if="!matches.length" class="rounded-xl bg-white p-6 text-center text-slate-400">
                کاندید واجد شرایطی یافت نشد. دسته/ظرفیت تأمین‌کنندگان احرازشده را بررسی کنید.
            </div>
        </div>
    </div>
</template>
