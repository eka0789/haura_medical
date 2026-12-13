<script setup>
import PortalNavbar from '@/Components/Portal/PortalNavbar.vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import axios from 'axios';
import { computed, reactive, ref } from 'vue';

const props = defineProps({
    polikliniks: { type: Array, default: () => [] },
    doctors: { type: Array, default: () => [] },
    insurers: { type: Array, default: () => [] },
    todayDate: { type: String, default: '' },
});

const page = usePage();
const appName = computed(() => page.props.app_name || 'HAURA MEDICAL');
const user = computed(() => page.props.auth?.user ?? null);

const bookingForm = reactive({
    patient_name: '',
    nik: '',
    phone: '',
    birth_date: '',
    poliklinik_id: props.polikliniks[0]?.id ?? '',
    doctor_id: '',
    insurer_type: 'BPJS',
    bpjs_no: '',
    booking_date: props.todayDate || '',
    notes: '',
});

const filteredDoctors = computed(() =>
    props.doctors.filter((d) => String(d.poliklinik_id) === String(bookingForm.poliklinik_id))
);

const selectPoli = () => {
    const first = filteredDoctors.value[0];
    bookingForm.doctor_id = first ? first.id : '';
};

if (!bookingForm.doctor_id && filteredDoctors.value.length > 0) {
    bookingForm.doctor_id = filteredDoctors.value[0].id;
}

const submitting = ref(false);
const bookingError = ref('');
const createdBooking = ref(null);

const submitBooking = async () => {
    submitting.value = true;
    bookingError.value = '';
    try {
        const res = await axios.post('/booking', bookingForm);
        createdBooking.value = res.data.booking;
    } catch (err) {
        bookingError.value =
            err.response?.data?.message ||
            Object.values(err.response?.data?.errors || {}).flat()[0] ||
            'Pendaftaran gagal. Periksa kembali data yang Anda isi.';
    } finally {
        submitting.value = false;
    }
};

const lookupForm = reactive({
    booking_code: '',
    birth_date: '',
});
const lookingUp = ref(false);
const lookupError = ref('');
const lookupResult = ref(null);

const checkBooking = async () => {
    lookingUp.value = true;
    lookupError.value = '';
    lookupResult.value = null;
    try {
        const res = await axios.post('/booking/check', lookupForm);
        lookupResult.value = res.data.booking;
    } catch (err) {
        lookupError.value = err.response?.data?.message || 'Kode booking atau tanggal lahir tidak cocok.';
    } finally {
        lookingUp.value = false;
    }
};
</script>

<template>
    <Head :title="`Booking Poliklinik Online — ${appName}`" />

    <div class="min-h-screen bg-[var(--app-canvas)] text-slate-900 font-sans antialiased">
        <PortalNavbar :app-name="appName" :user="user" />

        <main class="mx-auto max-w-6xl px-4 py-10 sm:px-6 lg:px-8 space-y-8">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                <div>
                    <h1 class="text-2xl sm:text-3xl font-bold tracking-tight text-slate-950">
                        Pendaftaran Poliklinik Online &amp; Cek Antrean
                    </h1>
                    <p class="mt-1.5 text-sm text-slate-600">
                        Pesan jadwal kunjungan poliklinik langsung dari rumah, lalu lakukan check-in cepat di kios APM lobi rumah sakit.
                    </p>
                </div>
                <Link href="/apm" class="inline-flex min-h-10 items-center justify-center rounded-xl border border-slate-300 bg-white px-4 text-xs font-bold text-slate-800 hover:bg-slate-50">
                    Check-In di Kios APM
                </Link>
            </div>

            <div class="grid gap-8 lg:grid-cols-12 items-start">
                <!-- Booking Form -->
                <section class="lg:col-span-7 hospital-card p-6 sm:p-8 space-y-5">
                    <div>
                        <h2 class="text-lg font-bold text-slate-950">Formulir Booking Poliklinik</h2>
                        <p class="text-xs text-slate-500 mt-0.5">Identitas pasien dilindungi enkripsi standar UU PDP.</p>
                    </div>

                    <div v-if="createdBooking" class="rounded-2xl border border-emerald-200 bg-emerald-50 p-5 space-y-3">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-bold uppercase tracking-wider text-emerald-800">Booking Terkonfirmasi</span>
                            <span class="rounded bg-emerald-700 px-2.5 py-0.5 text-xs font-bold text-white">{{ createdBooking.status }}</span>
                        </div>
                        <div class="grid grid-cols-2 gap-3 text-xs">
                            <div>
                                <p class="text-emerald-700">Kode Booking (Untuk Check-In APM)</p>
                                <p class="mt-0.5 font-mono text-lg font-black text-slate-950">{{ createdBooking.booking_code }}</p>
                            </div>
                            <div>
                                <p class="text-emerald-700">Estimasi Nomor Antrean</p>
                                <p class="mt-0.5 font-mono text-lg font-black text-teal-800">{{ createdBooking.queue_no }}</p>
                            </div>
                            <div>
                                <p class="text-emerald-700">Poliklinik &amp; Tanggal</p>
                                <p class="mt-0.5 font-bold text-slate-900">{{ createdBooking.poliklinik }} ({{ createdBooking.booking_date }})</p>
                            </div>
                            <div>
                                <p class="text-emerald-700">Dokter DPJP</p>
                                <p class="mt-0.5 font-bold text-slate-900">{{ createdBooking.doctor }}</p>
                            </div>
                        </div>
                        <button type="button" class="text-xs font-bold text-teal-800 hover:underline" @click="createdBooking = null">
                            Buat Booking Baru
                        </button>
                    </div>

                    <form v-else class="space-y-4" @submit.prevent="submitBooking">
                        <div v-if="bookingError" role="alert" class="rounded-xl border border-rose-200 bg-rose-50 p-3 text-xs font-semibold text-rose-800">
                            {{ bookingError }}
                        </div>

                        <div class="grid gap-4 sm:grid-cols-2">
                            <div>
                                <label for="bk-name" class="block text-xs font-semibold text-slate-700 mb-1">Nama Lengkap Pasien</label>
                                <input id="bk-name" v-model="bookingForm.patient_name" type="text" required class="hospital-input" placeholder="Sesuai KTP" />
                            </div>
                            <div>
                                <label for="bk-nik" class="block text-xs font-semibold text-slate-700 mb-1">NIK KTP (16 Digit)</label>
                                <input id="bk-nik" v-model="bookingForm.nik" type="text" inputmode="numeric" maxlength="16" required class="hospital-input font-mono" placeholder="3201..." />
                            </div>
                        </div>

                        <div class="grid gap-4 sm:grid-cols-2">
                            <div>
                                <label for="bk-dob" class="block text-xs font-semibold text-slate-700 mb-1">Tanggal Lahir</label>
                                <input id="bk-dob" v-model="bookingForm.birth_date" type="date" required class="hospital-input" />
                            </div>
                            <div>
                                <label for="bk-phone" class="block text-xs font-semibold text-slate-700 mb-1">Nomor HP / WhatsApp</label>
                                <input id="bk-phone" v-model="bookingForm.phone" type="tel" required class="hospital-input" placeholder="0812..." />
                            </div>
                        </div>

                        <div class="grid gap-4 sm:grid-cols-2">
                            <div>
                                <label for="bk-poli" class="block text-xs font-semibold text-slate-700 mb-1">Poliklinik Tujuan</label>
                                <select id="bk-poli" v-model="bookingForm.poliklinik_id" required class="hospital-input" @change="selectPoli">
                                    <option v-for="p in polikliniks" :key="p.id" :value="p.id">{{ p.name }}</option>
                                </select>
                            </div>
                            <div>
                                <label for="bk-doc" class="block text-xs font-semibold text-slate-700 mb-1">Dokter Spesialis</label>
                                <select id="bk-doc" v-model="bookingForm.doctor_id" required class="hospital-input">
                                    <option v-for="d in filteredDoctors" :key="d.id" :value="d.id">
                                        {{ d.name }} ({{ d.practice_schedule }})
                                    </option>
                                </select>
                            </div>
                        </div>

                        <div class="grid gap-4 sm:grid-cols-3">
                            <div>
                                <label for="bk-date" class="block text-xs font-semibold text-slate-700 mb-1">Tanggal Kunjungan</label>
                                <input id="bk-date" v-model="bookingForm.booking_date" :min="todayDate" type="date" required class="hospital-input" />
                            </div>
                            <div>
                                <label for="bk-insurer" class="block text-xs font-semibold text-slate-700 mb-1">Penjamin</label>
                                <select id="bk-insurer" v-model="bookingForm.insurer_type" class="hospital-input">
                                    <option value="BPJS">BPJS Kesehatan JKN</option>
                                    <option value="UMUM">Pasien Umum / Tunai</option>
                                    <option value="ASURANSI">Asuransi Swasta</option>
                                </select>
                            </div>
                            <div v-if="bookingForm.insurer_type === 'BPJS'">
                                <label for="bk-bpjs" class="block text-xs font-semibold text-slate-700 mb-1">No. Kartu BPJS</label>
                                <input id="bk-bpjs" v-model="bookingForm.bpjs_no" type="text" required class="hospital-input font-mono" placeholder="0001..." />
                            </div>
                        </div>

                        <button type="submit" :disabled="submitting" class="hospital-btn-primary w-full py-3 text-sm">
                            {{ submitting ? 'Memproses Pendaftaran...' : 'Konfirmasi Booking Poliklinik' }}
                        </button>
                    </form>
                </section>

                <!-- Booking Lookup -->
                <section class="lg:col-span-5 hospital-card p-6 sm:p-8 space-y-5">
                    <div>
                        <h2 class="text-lg font-bold text-slate-950">Cek Status Booking &amp; Antrean</h2>
                        <p class="text-xs text-slate-500 mt-0.5">Masukkan kode booking dan tanggal lahir pasien untuk melihat status antrean.</p>
                    </div>

                    <form class="space-y-3" @submit.prevent="checkBooking">
                        <div>
                            <label for="chk-code" class="block text-xs font-semibold text-slate-700 mb-1">Kode Booking</label>
                            <input id="chk-code" v-model="lookupForm.booking_code" type="text" required class="hospital-input font-mono uppercase" placeholder="BK2612..." />
                        </div>
                        <div>
                            <label for="chk-dob" class="block text-xs font-semibold text-slate-700 mb-1">Tanggal Lahir Pasien</label>
                            <input id="chk-dob" v-model="lookupForm.birth_date" type="date" required class="hospital-input" />
                        </div>
                        <button type="submit" :disabled="lookingUp" class="w-full min-h-11 rounded-xl border border-slate-300 bg-white px-4 text-xs font-bold text-slate-800 hover:bg-slate-50">
                            {{ lookingUp ? 'Mencari...' : 'Cek Status Antrean' }}
                        </button>
                    </form>

                    <div v-if="lookupError" role="alert" class="rounded-xl border border-rose-200 bg-rose-50 p-3 text-xs font-semibold text-rose-800">
                        {{ lookupError }}
                    </div>

                    <dl v-if="lookupResult" class="divide-y divide-slate-200 rounded-xl border border-slate-200 bg-slate-50 text-xs">
                        <div class="flex justify-between px-4 py-2.5"><dt class="text-slate-500">Kode Booking</dt><dd class="font-mono font-bold">{{ lookupResult.booking_code }}</dd></div>
                        <div class="flex justify-between px-4 py-2.5"><dt class="text-slate-500">Pasien</dt><dd class="font-semibold">{{ lookupResult.masked_name }}</dd></div>
                        <div class="flex justify-between px-4 py-2.5"><dt class="text-slate-500">Poliklinik</dt><dd class="font-semibold">{{ lookupResult.poliklinik }}</dd></div>
                        <div class="flex justify-between px-4 py-2.5"><dt class="text-slate-500">Dokter</dt><dd class="font-semibold">{{ lookupResult.doctor }}</dd></div>
                        <div class="flex justify-between px-4 py-2.5"><dt class="text-slate-500">Nomor Antrean</dt><dd class="font-mono font-extrabold text-teal-800">{{ lookupResult.queue_no }}</dd></div>
                        <div class="flex justify-between px-4 py-2.5"><dt class="text-slate-500">Status</dt><dd class="font-bold text-emerald-700">{{ lookupResult.queue_status }}</dd></div>
                    </dl>
                </section>
            </div>
        </main>
    </div>
</template>
