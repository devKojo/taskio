<script setup lang="ts">
import { ref, computed, toRaw } from 'vue';
import type { PropType } from 'vue';
import { Inertia } from '@inertiajs/inertia';
import { toast } from 'vue3-toastify';
import AppLayout from '@/layouts/AppLayout.vue';
import Spinner from '@/components/ui/spinner/Spinner.vue';
import { exportCSV, readableDate } from '@/lib/common.utils';
import { Head } from '@inertiajs/vue3';
import { index } from '@/routes/users';
import type { BreadcrumbItem } from '@/types';

export interface EnrolmentIType {
    id: string;
    class_id: string;
    userId: string;
    status: string;
    created_at?: string | null;
    updated_at?: string | null;
    class_group: {
        name: string;
        created_by: {
            name: string;
        };
    },
    user: {
        name: string;
        email: string;
}
}

const baseRoute = '/enrollments';

const props = defineProps({
    enrolments: { type: Array as PropType<EnrolmentIType[]>, default: () => [] },
});

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Enrollments', href: index().url },
];

const records = ref<EnrolmentIType[]>(toRaw(props.enrolments) || []);



// UI state
const query = ref('');
const statusFilter = ref('All');
const classFilter = ref('All');
const selected = ref(new Set<string>());

// Modal + drawer state
const showAddEdit = ref(false);
const editing = ref<null | Partial<EnrolmentIType>>(null);

const showDrawer = ref(false);
const drawerRecord = ref<EnrolmentIType | null>(null);

// Pagination
const page = ref(1);
const perPage = ref(10);
const spinner = ref<any>(null);

// derived values
const classes = computed(() => {
    const set = new Set(
        records.value.map((r) => r.class_group?.name).filter(Boolean),
    );
    return ['All', ...Array.from(set)];
});

const filtered = computed(() => {
    return records.value.filter((r) => {
        // status filter
        if (
            statusFilter.value !== 'All' &&
            (r.status ?? '').toLowerCase() !== statusFilter.value.toLowerCase()
        )
            return false;

        // class filter (by class_group.name)
        if (
            classFilter.value !== 'All' &&
            (r.class_group?.name ?? '') !== classFilter.value
        )
            return false;

        // query search across relevant fields
        if (!query.value) return true;
        const q = query.value.toLowerCase();

        const parts = [
            r.id,
            r.userId,
            r.status,
            r.class_id,
            r.class_group?.name,
            r.class_group?.created_by?.name,
        ];
        return parts
            .filter(Boolean)
            .join(' ')
            .toLowerCase()
            .includes(q);
    });
});

const totalPages = computed(() => Math.max(1, Math.ceil(filtered.value.length / perPage.value)));

const paginated = computed(() => {
    const start = (page.value - 1) * perPage.value;
    return filtered.value.slice(start, start + perPage.value);
});

function toggleSelect(id: string) {
    if (selected.value.has(id)) selected.value.delete(id);
    else selected.value.add(id);
}

function toggleSelectAll() {
    const allOnPage = paginated.value.every((r) => selected.value.has(r.id));
    if (allOnPage) paginated.value.forEach((r) => selected.value.delete(r.id));
    else paginated.value.forEach((r) => selected.value.add(r.id));
}

function openAdd() {
    editing.value = {
        // create minimal payload; backend expects class_id & userId (and status)
        class_id: '',
        userId: '',
        status: 'active',
    };
    showAddEdit.value = true;
}

function openEdit(r: EnrolmentIType) {
    // shallow clone is fine; class_group is read-only meta here
    editing.value = { ...r };
    showAddEdit.value = true;
}

const isExisting = computed(() => !!(editing.value && 'id' in editing.value && editing.value?.id));

async function onSubmit(e: Event, mode: { isEditMode: boolean }) {
    e.preventDefault();

    const isEdit = mode.isEditMode;
    const data = (editing.value ?? {}) as Partial<EnrolmentIType>;

    const payload = {
        class_id: data.class_id,
        userId: data.userId,
        status: (data.status ?? '').toString().toLowerCase(),
    };

    try {
        if (isEdit) {
            const id = (editing.value as any).id;
            if (!id) {
                toast.error('Invalid record id');
                return;
            }
            Inertia.put(`${baseRoute}/${id}`, payload);
            toast.success('Enrollment updated successfully');
        } else {
            Inertia.post(baseRoute, payload);
            toast.success('Enrollment created successfully');
        }
        showAddEdit.value = false;
        editing.value = null;
    } catch (err) {
        toast.error('Failed to save enrollment');
    }
}

function viewRecord(r: EnrolmentIType) {
    drawerRecord.value = r;
    showDrawer.value = true;
}

async function deleteSelected() {
    if (selected.value.size === 0) return;
    if (!confirm(`Delete ${selected.value.size} selected enrollment(s)?`)) return;
    const ids = Array.from(selected.value);
    try {
        Inertia.post(`${baseRoute}/bulk-delete`, { ids });
        toast.success('Deleted successfully');
        selected.value = new Set<string>();
    } catch {
        toast.error('Failed to delete records');
    }
}

const CSVPayload = {
    filename: 'enrollments.csv',
    headers: [
        'ID',
        'ClassID',
        'UserID',
        'ClassName',
        'ClassCreator',
        'Status',
        'CreatedAt',
        'UpdatedAt',
    ],
    columns: [
        'id',
        'class_id',
        'userId',
        'classes.name',
        'classes.created_by.name',
        'status',
        'created_at',
        'updated_at',
    ],
};
</script>

<template>
    <Head title="Manage Enrollments" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex h-full flex-1 flex-col gap-6 overflow-auto rounded-xl p-6">
            <div class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
                <div>
                    <h1 class="text-2xl font-semibold">Enrollments</h1>
                    <p class="mt-1 text-sm text-muted-foreground">Manage enrollment records, statuses, and quick actions.</p>
                </div>

                <div class="flex gap-3">
                    <button @click="exportCSV(filtered, CSVPayload)" class="inline-flex items-center gap-2 rounded-lg border px-3 py-2 text-sm shadow-sm">Export</button>
                    <button @click="openAdd" class="inline-flex items-center gap-2 rounded-lg px-3 py-2 text-sm font-medium shadow-md">Add Enrollment</button>
                </div>
            </div>

            <div class="rounded-2xl border border-sidebar-border/60 bg-gradient-to-b from-white/80 to-white/60 p-4 shadow-sm dark:from-neutral-950 dark:to-neutral-900">
                <div class="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
                    <div class="flex items-center gap-3">
                        <input v-model="query" placeholder="Search enrollments, class, creator, user..." class="w-64 rounded-md border px-3 py-2 text-sm" />

                        <select v-model="statusFilter" class="rounded-md border px-2 py-2 text-sm">
                            <option>All</option>
                            <option>active</option>
                            <option>completed</option>
                            <option>cancelled</option>
                            <option>pending</option>
                        </select>

                        <select v-model="classFilter" class="rounded-md border px-2 py-2 text-sm">
                            <option v-for="c in classes" :key="c">{{ c }}</option>
                        </select>
                    </div>

                    <div class="flex items-center gap-3 text-sm text-muted-foreground">
                        <div>{{ filtered.length }} records</div>
                        <div class="ml-2">|</div>
                        <div class="flex items-center gap-2">
                            <button @click="deleteSelected" class="rounded-md border px-3 py-2 text-sm cursor-pointer bg-red-500 text-white">Delete</button>
                            <button class="rounded-md border px-3 py-2 text-sm cursor-pointer">Import</button>
                        </div>
                    </div>
                </div>

                <!-- Table -->
                <div class="mt-4 overflow-x-auto">
                    <table class="w-full table-auto">
                        <thead>
                        <tr class="text-left text-sm text-muted-foreground">
                            <th class="w-8 pl-2">
                                <input type="checkbox" @change="toggleSelectAll" :checked="paginated.every((s) => selected.has(s.id))" />
                            </th>
                            <th class="pl-4">Student</th>
                            <th>Class</th>
                            <th>Instructor</th>
                            <th>Status</th>
                            <th>Enrolled</th>
                            <th class="pr-4">Actions</th>
                        </tr>
                        </thead>

                        <tbody class="divide-y" v-if="paginated.length">
                        <tr v-for="r in paginated" :key="r.id" class="align-top">
                            <td class="py-3 pl-2">
                                <input type="checkbox" :checked="selected.has(r.id)" @change="() => toggleSelect(r.id)" />
                            </td>
                            <td class="py-3 pl-4">
                                <div class="text-sm font-medium">{{ r.user.name }}</div>
                                <div class="text-xs text-muted-foreground">{{ r.user.email }}</div>
                            </td>
                            <td class="py-3 text-sm">{{ r.class_group?.name ?? '—' }}</td>
                            <td class="py-3 text-sm text-muted-foreground">{{ r.class_group?.created_by?.name ?? '—' }}</td>
                            <td class="py-3">
                                <span :class="r.status === 'active' ? 'text-emerald-600' : 'text-amber-600'" class="text-sm font-medium">{{ r.status }}</span>
                            </td>
                            <td class="py-3 text-sm text-muted-foreground">{{ readableDate(r.created_at || '') }}</td>
                            <td class="py-3 pr-4 text-right">
                                <div class="flex items-center gap-2">
                                    <button @click="viewRecord(r)" class="rounded-md border px-2 py-1 text-sm">View</button>
                                    <button @click="openEdit(r)" class="rounded-md border px-2 py-1 text-sm">Edit</button>
                                </div>
                            </td>
                        </tr>
                        </tbody>

                        <tbody v-else>
                        <tr>
                            <td :colspan="7" class="py-4 text-center">No Data Available</td>
                        </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination -->
                <div class="mt-4 flex items-center justify-between text-sm">
                    <div class="text-muted-foreground">Page {{ page }} of {{ totalPages }}</div>
                    <div class="flex items-center gap-2">
                        <button @click="page = Math.max(1, page - 1)" class="rounded-md border px-3 py-1">Prev</button>
                        <button @click="page = Math.min(totalPages, page + 1)" class="rounded-md border px-3 py-1">Next</button>
                    </div>
                </div>
            </div>

            <!-- Drawer: enrollment details -->
            <transition name="slide">
                <div v-if="showDrawer && drawerRecord" class="fixed inset-0 z-50 flex items-stretch">
                    <div class="absolute inset-0 bg-black/60 backdrop-blur-sm" @click="showDrawer = false" style="pointer-events: auto"></div>

                    <div class="relative z-50 ml-auto w-full max-w-md transform bg-white p-6 shadow-xl dark:bg-neutral-900" role="dialog" aria-modal="true" @click.stop>
                        <div class="flex items-start justify-between">
                            <div>
                                <h3 class="text-lg font-semibold">{{ drawerRecord.class_group?.name ?? 'Class' }}</h3>
                                <p class="text-xs text-muted-foreground">{{ drawerRecord.userId }} — {{ drawerRecord.id }}</p>
                            </div>
                            <button @click="showDrawer = false" class="text-sm">Close</button>
                        </div>

                        <div class="mt-4 space-y-3 text-sm">
                            <div><strong>Class:</strong> {{ drawerRecord.class_group?.name ?? '—' }}</div>
                            <div><strong>Instructor:</strong> {{ drawerRecord.class_group?.created_by?.name ?? '—' }}</div>
                            <div><strong>Status:</strong> {{ drawerRecord.status }}</div>
                            <div><strong>Enrolled:</strong> {{ readableDate(drawerRecord.created_at || '') }}</div>
                            <div><strong>Last updated:</strong> {{ readableDate(drawerRecord.updated_at || '') }}</div>
                        </div>

                        <div class="mt-6 flex gap-2">
                            <button class="rounded-md border px-3 py-2 text-sm">Message</button>
                            <button class="rounded-md border px-3 py-2 text-sm">Mark Complete</button>
                        </div>
                    </div>
                </div>
            </transition>

            <!-- Modal: Add / Edit enrollment -->
            <transition name="fade">
                <div v-if="showAddEdit && editing" class="fixed inset-0 z-50 flex items-center justify-center">
                    <div class="absolute inset-0 bg-black/40" @click="showAddEdit = false"></div>

                    <div class="relative w-full max-w-2xl rounded-lg bg-white p-6 shadow-lg dark:bg-neutral-900">
                        <h3 class="text-lg font-medium">{{ isExisting ? 'Edit Enrollment' : 'Add Enrollment' }}</h3>

                        <form @submit.prevent="(e) => onSubmit(e, { isEditMode: isExisting })" class="mt-4 grid gap-3 md:grid-cols-2">
                            <input v-model="editing.class_id" placeholder="Class ID" class="rounded-md border px-3 py-2" required />
                            <input v-model="editing.userId" placeholder="User ID" class="rounded-md border px-3 py-2" required />
                            <select v-model="editing.status" class="rounded-md border px-3 py-2">
                                <option value="active">active</option>
                                <option value="completed">completed</option>
                                <option value="cancelled">cancelled</option>
                                <option value="pending">pending</option>
                            </select>

                            <div class="flex justify-end gap-2 md:col-span-2">
                                <button type="button" @click="() => { showAddEdit = false; editing = null; }" class="rounded-md border px-3 py-2">Cancel</button>
                                <button type="submit" class="cursor-pointer rounded-md px-3 py-2">{{ isExisting ? 'Update' : 'Create' }}</button>
                            </div>
                        </form>
                    </div>
                </div>
            </transition>
        </div>
    </AppLayout>

    <Spinner ref="spinner" />
</template>

<style scoped>
.text-muted-foreground {
    color: #6b7280;
}
.bg-muted\/30 {
    background-color: rgba(107, 112, 128, 0.18);
}
.border-sidebar-border\/60 {
    border-color: rgba(148, 163, 184, 0.12);
}
.slide-enter-active,
.slide-leave-active {
    transition: transform 0.22s ease;
}
.slide-enter-from {
    transform: translateX(30%);
}
.slide-leave-to {
    transform: translateX(30%);
}
.fade-enter-active,
.fade-leave-active {
    transition: opacity 0.18s ease;
}
.fade-enter-from,
.fade-leave-to {
    opacity: 0;
}
</style>
