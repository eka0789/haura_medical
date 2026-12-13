<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue';
import ConfirmActionModal from '@/Components/Simrs/ConfirmActionModal.vue';
import EmptyState from '@/Components/Simrs/EmptyState.vue';
import StatusBadge from '@/Components/Simrs/StatusBadge.vue';
import ToastBanner from '@/Components/Simrs/ToastBanner.vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const props = defineProps({
    filters: { type: Object, default: () => ({ q: '', role: '' }) },
    staff: { type: Array, default: () => [] },
    availableRoles: { type: Array, default: () => [] },
});

const page = usePage();
const flashSuccess = computed(() => page.props.flash?.success);
const flashError = computed(() => page.props.errors?.error);
const userPerms = computed(() => page.props.auth?.user?.permissions ?? []);
const isSuperadmin = computed(() => Boolean(page.props.auth?.user?.is_superadmin));
const currentUserId = computed(() => page.props.auth?.user?.id);
const canManage = computed(() => isSuperadmin.value || userPerms.value.includes('simrs.staff.manage'));

const roleLabels = {
    superadmin: 'Pengelola Sistem',
    admin_rs: 'Admin Rumah Sakit',
    dokter: 'Dokter DPJP',
    perawat: 'Perawat Klinik / Bangsal',
    pendaftaran: 'Petugas Pendaftaran & Admisi',
    farmasi: 'Apoteker / Farmasi',
    penunjang: 'Analis Lab & Radiologi',
    kasir: 'Petugas Kasir & Billing',
    akuntansi: 'Staf Akuntansi & Keuangan',
    manajemen: 'Manajemen / Direksi RS',
    bpjs: 'Tim Bridging & Klaim BPJS',
};

const searchQ = ref(props.filters.q || '');
const roleFilter = ref(props.filters.role || '');

const applySearch = () => {
    router.get('/simrs/staff', { q: searchQ.value, role: roleFilter.value }, { preserveState: true });
};

const createForm = useForm({
    name: '',
    email: '',
    phone: '',
    employee_id: '',
    unit: '',
    role: 'dokter',
    password: '',
});

const roleModalTarget = ref(null);
const roleForm = useForm({ role: '', unit: '' });
const openRoleModal = (u) => {
    roleModalTarget.value = u;
    roleForm.role = u.role;
    roleForm.unit = u.unit || '';
};
const submitRoleUpdate = () => {
    if (!roleModalTarget.value) return;
    roleForm.post(`/simrs/staff/${roleModalTarget.value.id}/role`, {
        onSuccess: () => { roleModalTarget.value = null; },
    });
};

const resetTarget = ref(null);
const resetForm = useForm({ password: '' });
const openResetModal = (u) => {
    resetTarget.value = u;
    resetForm.password = '';
};
const submitReset = () => {
    if (!resetTarget.value) return;
    resetForm.post(`/simrs/staff/${resetTarget.value.id}/reset-password`, {
        onSuccess: () => { resetTarget.value = null; resetForm.reset(); },
    });
};

const toggleTarget = ref(null);
const toggling = ref(false);
const confirmToggleActive = () => {
    if (!toggleTarget.value) return;
    toggling.value = true;
    router.post(`/simrs/staff/${toggleTarget.value.id}/toggle-active`, {}, {
        onFinish: () => {
            toggling.value = false;
            toggleTarget.value = null;
        },
    });
};

const activeCount = computed(() => props.staff.filter((s) => s.is_active).length);
</script>

<template>
    <Head title="Manajemen Staf & Hak Akses RS" />
    <AdminLayout
        title="Manajemen Staf &amp; Hak Akses RS"
        subtitle="Pengelolaan akun tenaga medis, perawat, farmasi, penunjang, keuangan, serta kontrol aktifasi &amp; peran RBAC."
    >
        <div class="space-y-6">
            <ToastBanner :success="flashSuccess" :error="flashError" />

            <!-- Summary Bar & Search -->
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div class="flex items-center gap-3">
                    <div class="hospital-card px-4 py-2.5 text-xs">
                        <span class="text-slate-500">Total Staf:</span>
                        <span class="ml-1.5 font-mono font-black text-slate-900">{{ staff.length }}</span>
                    </div>
                    <div class="hospital-card px-4 py-2.5 text-xs">
                        <span class="text-slate-500">Akun Aktif:</span>
                        <span class="ml-1.5 font-mono font-black text-emerald-700">{{ activeCount }}</span>
                    </div>
                </div>
                <form @submit.prevent="applySearch" class="flex flex-wrap sm:flex-nowrap items-center gap-2 text-xs">
                    <input v-model="searchQ" type="search" placeholder="Cari nama, email, NIP, unit..." class="hospital-input w-48 sm:w-52" />
                    <select v-model="roleFilter" @change="applySearch" class="hospital-input w-40 sm:w-44">
                        <option value="">Semua Peran</option>
                        <option v-for="r in availableRoles" :key="r" :value="r">{{ roleLabels[r] || r }}</option>
                    </select>
                    <button type="submit" class="shrink-0 rounded-xl bg-slate-900 px-4 py-2 font-bold text-white hover:bg-slate-800 transition">Filter</button>
                </form>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
                <!-- Create Staff Form -->
                <form
                    v-if="canManage"
                    @submit.prevent="createForm.post('/simrs/staff', { onSuccess: () => createForm.reset('name','email','phone','employee_id','unit','password') })"
                    class="lg:col-span-4 hospital-card p-5 space-y-3.5 h-fit text-xs"
                >
                    <h2 class="text-sm font-bold text-slate-900 border-b border-slate-100 pb-2.5">Tambah Akun Staf RS</h2>

                    <div class="space-y-1">
                        <label class="block font-semibold text-slate-700">Nama Lengkap &amp; Gelar <span class="text-rose-600">*</span></label>
                        <input v-model="createForm.name" type="text" required placeholder="cth: dr. Nadia Putri, Sp.PD" class="hospital-input" />
                        <p v-if="createForm.errors.name" class="text-[11px] text-rose-600">{{ createForm.errors.name }}</p>
                    </div>

                    <div class="space-y-1">
                        <label class="block font-semibold text-slate-700">Email Resmi RS <span class="text-rose-600">*</span></label>
                        <input v-model="createForm.email" type="email" required placeholder="nama.staf@rs-anda.id" class="hospital-input" />
                        <p v-if="createForm.errors.email" class="text-[11px] text-rose-600">{{ createForm.errors.email }}</p>
                    </div>

                    <div class="grid grid-cols-2 gap-2.5">
                        <div class="space-y-1">
                            <label class="block font-semibold text-slate-700">NIP / ID Pegawai</label>
                            <input v-model="createForm.employee_id" type="text" placeholder="EMP-2026-01" class="hospital-input font-mono" />
                        </div>
                        <div class="space-y-1">
                            <label class="block font-semibold text-slate-700">Unit / Ruangan</label>
                            <input v-model="createForm.unit" type="text" placeholder="IGD / Poli Dalam" class="hospital-input" />
                        </div>
                    </div>

                    <div class="space-y-1">
                        <label class="block font-semibold text-slate-700">Peran (RBAC) <span class="text-rose-600">*</span></label>
                        <select v-model="createForm.role" required class="hospital-input">
                            <option v-for="r in availableRoles" :key="r" :value="r" :disabled="r === 'superadmin' && !isSuperadmin">
                                {{ roleLabels[r] || r }} ({{ r }})
                            </option>
                        </select>
                    </div>

                    <div class="space-y-1">
                        <label class="block font-semibold text-slate-700">Kata Sandi Awal (min. 8 karakter) <span class="text-rose-600">*</span></label>
                        <input v-model="createForm.password" type="password" minlength="8" required placeholder="Minimal 8 karakter" class="hospital-input" />
                        <p v-if="createForm.errors.password" class="text-[11px] text-rose-600">{{ createForm.errors.password }}</p>
                    </div>

                    <button type="submit" :disabled="createForm.processing" class="hospital-btn-primary w-full py-2.5">
                        {{ createForm.processing ? 'Membuat Akun...' : 'Daftarkan Staf RS' }}
                    </button>
                </form>

                <!-- Staff Directory Table -->
                <div :class="canManage ? 'lg:col-span-8' : 'lg:col-span-12'" class="hospital-card overflow-hidden">
                    <EmptyState v-if="staff.length === 0" title="Data staf tidak ditemukan" description="Sesuaikan filter pencarian atau tambahkan staf baru." />
                    <div v-else class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-slate-100 text-xs tabular-nums">
                            <thead class="bg-slate-50 font-bold text-slate-600 uppercase">
                                <tr>
                                    <th class="px-3 py-2.5 text-left">Nama &amp; Unit</th>
                                    <th class="px-3 py-2.5 text-left">Email / NIP</th>
                                    <th class="px-3 py-2.5 text-left">Peran RBAC</th>
                                    <th class="px-3 py-2.5 text-left">Status</th>
                                    <th v-if="canManage" class="px-3 py-2.5 text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <tr v-for="u in staff" :key="u.id" class="hover:bg-slate-50/70">
                                    <td class="px-3 py-2.5">
                                        <div class="font-bold text-slate-900">{{ u.name }}</div>
                                        <div class="text-[11px] text-slate-500">{{ u.unit || 'Unit Umum RS' }}</div>
                                    </td>
                                    <td class="px-3 py-2.5">
                                        <div class="font-mono text-slate-800 break-all">{{ u.email }}</div>
                                        <div class="text-[10px] font-mono text-slate-500">NIP: {{ u.employee_id || '-' }}</div>
                                    </td>
                                    <td class="px-3 py-2.5">
                                        <span class="inline-flex rounded-lg bg-slate-100 border border-slate-200 px-2 py-0.5 text-[11px] font-bold text-slate-800">
                                            {{ roleLabels[u.role] || u.role }}
                                        </span>
                                    </td>
                                    <td class="px-3 py-2.5 whitespace-nowrap">
                                        <StatusBadge :status="u.is_active ? 'ACTIVE' : 'INACTIVE'" />
                                    </td>
                                    <td v-if="canManage" class="px-3 py-2.5 text-right">
                                        <div class="flex flex-wrap justify-end gap-x-2.5 gap-y-1">
                                            <button type="button" @click="openRoleModal(u)" class="text-sky-700 font-bold hover:underline">Ubah Peran</button>
                                            <button type="button" @click="openResetModal(u)" class="text-amber-700 font-bold hover:underline">Reset Sandi</button>
                                            <button
                                                v-if="u.id !== currentUserId"
                                                type="button"
                                                @click="toggleTarget = u"
                                                :class="u.is_active ? 'text-rose-700' : 'text-emerald-700'"
                                                class="font-bold hover:underline"
                                            >
                                                {{ u.is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Modal Ubah Peran -->
            <div v-if="roleModalTarget" role="dialog" aria-modal="true" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/55 backdrop-blur-xs p-4" @click.self="roleModalTarget = null">
                <form @submit.prevent="submitRoleUpdate" class="w-full max-w-md rounded-2xl border border-slate-200 bg-white p-6 space-y-4 shadow-2xl text-xs">
                    <h3 class="text-base font-bold text-slate-900">Ubah Peran &amp; Unit — {{ roleModalTarget.name }}</h3>
                    <div class="space-y-1">
                        <label class="block font-semibold text-slate-700">Peran RBAC</label>
                        <select v-model="roleForm.role" required class="hospital-input">
                            <option v-for="r in availableRoles" :key="r" :value="r" :disabled="r === 'superadmin' && !isSuperadmin">{{ roleLabels[r] || r }}</option>
                        </select>
                    </div>
                    <div class="space-y-1">
                        <label class="block font-semibold text-slate-700">Unit Kerja</label>
                        <input v-model="roleForm.unit" type="text" placeholder="Unit / Bangsal / Poli" class="hospital-input" />
                    </div>
                    <div class="flex justify-end gap-2 pt-2 border-t border-slate-100">
                        <button type="button" @click="roleModalTarget = null" class="rounded-xl border border-slate-300 px-4 py-2 font-semibold text-slate-700">Batal</button>
                        <button type="submit" :disabled="roleForm.processing" class="hospital-btn-primary">Simpan Peran</button>
                    </div>
                </form>
            </div>

            <!-- Modal Reset Sandi -->
            <div v-if="resetTarget" role="dialog" aria-modal="true" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/55 backdrop-blur-xs p-4" @click.self="resetTarget = null">
                <form @submit.prevent="submitReset" class="w-full max-w-md rounded-2xl border border-slate-200 bg-white p-6 space-y-4 shadow-2xl text-xs">
                    <h3 class="text-base font-bold text-slate-900">Reset Kata Sandi — {{ resetTarget.name }}</h3>
                    <p class="text-slate-600">Seluruh token API lama milik akun ini akan otomatis dicabut.</p>
                    <div class="space-y-1">
                        <label class="block font-semibold text-slate-700">Kata Sandi Baru (min. 8 karakter)</label>
                        <input v-model="resetForm.password" type="password" minlength="8" required class="hospital-input" />
                    </div>
                    <div class="flex justify-end gap-2 pt-2 border-t border-slate-100">
                        <button type="button" @click="resetTarget = null" class="rounded-xl border border-slate-300 px-4 py-2 font-semibold text-slate-700">Batal</button>
                        <button type="submit" :disabled="resetForm.processing" class="hospital-btn-primary">Reset Kata Sandi</button>
                    </div>
                </form>
            </div>

            <ConfirmActionModal
                :open="Boolean(toggleTarget)"
                :title="`${toggleTarget?.is_active ? 'Nonaktifkan' : 'Aktifkan'} Akun ${toggleTarget?.name || ''}?`"
                :description="toggleTarget?.is_active ? 'Staf yang dinonaktifkan tidak dapat login dan seluruh token API aktif akan dicabut.' : 'Akun staf akan diaktifkan kembali agar dapat mengakses SIMRS sesuai perannya.'"
                :confirm-label="toggleTarget?.is_active ? 'Nonaktifkan Akun' : 'Aktifkan Akun'"
                :variant="toggleTarget?.is_active ? 'rose' : 'teal'"
                :processing="toggling"
                @close="toggleTarget = null"
                @confirm="confirmToggleActive"
            />
        </div>
    </AdminLayout>
</template>
