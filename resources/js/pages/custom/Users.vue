<script setup lang="ts">
import { Inertia } from '@inertiajs/inertia';
import AppLayout from '@/layouts/AppLayout.vue';
import { index } from '@/routes/users';
import { type BreadcrumbItem } from '@/types';
import { Head, usePage } from '@inertiajs/vue3';
import { ref, computed, toRaw } from 'vue';
import type { PropType } from 'vue';
import { exportCSV, readableDate } from '@/lib/common.utils';
import { toast } from 'vue3-toastify';
import Spinner from '@/components/ui/spinner/Spinner.vue';
import { showBlockingSpinner } from '@/pages/custom/utils';
import Chip from '@/components/ui/chip/Chip.vue';
import { formatEnrolmentsForChips } from '@/components/ui/chip/Chip.utils';
import { ClassIType } from '@/pages/custom/Classes.vue';


const pageFlash = usePage();


export interface UserIType {
    id: string;
    name: string;
    role?: string;
    status: string;
    email: string;
    class?: string;
    created_at?: string;
    updated_at?: string;
    enrolments: Array<T>;
}

const baseRoute = '/students';

const props = defineProps({
    users: { type: Array as PropType<UserIType[]>, default: () => [] },
    classes: { type: Array as PropType<ClassIType[]>, default: () => [] }
});

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Students', href: index().url },
];

const students = ref<UserIType[]>(toRaw(props.users.filter((i) => i?.role === 'student')) || []);
const classList = ref<ClassIType[]>(toRaw(props.classes) || []);


// UI state
const query = ref('');
const statusFilter = ref('All');
const classFilter = ref('All');
const selected = ref(new Set<string>());

// Modal + editing state
// editing will be null when modal closed; when modal open it holds a plain object (so v-model works)
const showAddEdit = ref(false);
const editing = ref<null | Partial<UserIType>>(null);

const showDrawer = ref(false);
const drawerStudent = ref<null | UserIType>(null);

// Pagination
const page = ref(1);
const perPage = ref(10);
const spinner = ref<typeof Spinner | null>(null);


// derived data
const classes = computed(() => {
    const set = new Set(students.value.map((s) => s.class));
    return ['All', ...Array.from(set).filter(Boolean)];
});

const filtered = computed(() => {
    return students.value.filter((s) => {
        if (statusFilter.value !== 'All' && s.status.toLowerCase() !== statusFilter.value.toLowerCase())
            return false;
        if (classFilter.value !== 'All' && s.class !== classFilter.value)
            return false;
        if (!query.value) return true;
        const q = query.value.toLowerCase();
        return [s.id, s.name, s.email, s.class]
            .join(' ')
            .toLowerCase()
            .includes(q);
    });
});

const totalPages = computed(() =>
    Math.max(1, Math.ceil(filtered.value.length / perPage.value)),
);
const paginated = computed(() => {
    const start = (page.value - 1) * perPage.value;
    return filtered.value.slice(start, start + perPage.value);
});

function toggleSelect(id: string) {
    if (selected.value.has(id)) selected.value.delete(id);
    else selected.value.add(id);
}

function toggleSelectAll() {
    const allOnPage = paginated.value.every((s) => selected.value.has(s.id));
    if (allOnPage) paginated.value.forEach((s) => selected.value.delete(s.id));
    else paginated.value.forEach((s) => selected.value.add(s.id));
}

// Open add: create an empty editing object with no id (create mode)
function openAdd() {
    editing.value = {
        // no id -> create mode
        name: '',
        email: '',
        class: '',
        status: 'Active',
    };
    showAddEdit.value = true;
}

// Open edit: clone the student into editing so we don't mutate list directly until save
function openEdit(s: UserIType) {
    editing.value = { ...s };
    showAddEdit.value = true;
}

const isExisting = computed(
    () => !!(editing.value && 'id' in editing.value && editing.value.id),
);



function onSubmit(e: Event, mode: { isEditMode: boolean }) {
    e.preventDefault();
    showBlockingSpinner(spinner);

    const isEdit = mode.isEditMode;
    const data = editing?.value ?? {
        name: '',
        email: '',
        class: '',
        status: '',
    };

    const payload = {
        name: data.name,
        email: data.email,
        class: data.class,
        status: data.status?.toLowerCase(),
    };
    if (isEdit) {
        const id = editing?.value?.id;
        if (!id) {

            return;
        }
        try{

            Inertia.put(`${baseRoute}/${id}`, { id, ...payload }, {
                onSuccess: (page) => {
                    // page.props contains whatever the server returned to the client (including flash)
                    console.log('PageSuccess::', page.props);

                    // server-side flash is usually at page.props.flash
                    const flash = page.props?.flash;
                    if (flash?.success) {
                        toast.success(String(flash.success));
                    } else if (flash?.message) {
                        toast.success(String(flash.message));
                    } else {
                        // fallback toast
                        toast.success('User updated successfully');
                    }
                },

                onError: (errors) => {
                    // validation errors come here (object of field => messages)
                    console.log('PageError::', errors);

                    // show a generic toast (or parse `errors` to display more details)
                    toast.error('Failed to update user — check input and try again.');
                },
            });
        }
        catch{
            toast.error('Failed to update user');
        }
    } else {
        try{
            Inertia.post(baseRoute, payload, {
                onSuccess: ()=> {
                    console.log('PageSuccess::', pageFlash.props);

                    // server-side flash is usually at page.props.flash
                    const flash = page.props?.flash;
                    if (flash?.success) {
                        toast.success(String(flash.success));
                    } else if (flash?.message) {
                        toast.success(String(flash.message));
                    } else {
                        // fallback toast
                        toast.success('User created successfully')
                    }
                },
                onError: (errors=>{
                    // validation errors come here (object of field => messages)
                    console.log('PageError::', errors);

                    // show a generic toast (or parse `errors` to display more details)
                    toast.error('Failed to create user — check input and try again.');
                }),
            });

        }
        catch{
            toast.error('Failed to create user');
        }
    }
}

function viewStudent(s: UserIType) {
    drawerStudent.value = s;
    showDrawer.value = true;
}

async function deleteSelected() {
    showBlockingSpinner(spinner);
    if (selected.value.size === 0) return;
    if (!confirm(`Delete ${selected.value.size} selected item(s)?`)) return;

    // Prepare payload as an array (Sets don't serialize to JSON properly)
    const ids = Array.from(selected.value);

    try{
    Inertia.post('/users/bulk/delete', { ids });
     toast.success('Deleted successfully');
    }
    catch{
        toast.error('Failed to delete');
    }
}
const CSVPayload = {
    filename: 'students.csv',
    headers: ['ID','Name','Email','Class','Status','Enrolled','LastActive'],
    columns: [
        'id',
        'name',
        'email',
        'class',
        'status',
        'created_at',
        'updated_at',
    ],
}


// function exportCSV() {
//     const rows = [
//         ['ID', 'Name', 'Email', 'Class', 'Status', 'Enrolled', 'LastActive'],
//         ...filtered.value.map((s) => [
//             s.id,
//             s.name,
//             s.email,
//             s.class,
//             s.status,
//             s.created_at,
//             s.updated_at,
//         ]),
//     ];
//     const csv = rows
//         .map((r) =>
//             r.map((c) => `"${String(c ?? '').replace(/"/g, '""')}"`).join(','),
//         )
//         .join('\n');
//     const blob = new Blob([csv], { type: 'text/csv' });
//     const url = URL.createObjectURL(blob);
//     const a = document.createElement('a');
//     a.href = url;
//     a.download = 'students.csv';
//     a.click();
//     URL.revokeObjectURL(url);
// }
</script>

<template>
    <Head title="Manage Students" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div
            class="flex h-full flex-1 flex-col gap-6 overflow-auto rounded-xl p-6"
        >
            <div
                class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between"
            >
                <div>
                    <h1 class="text-2xl font-semibold">Students</h1>
                    <p class="mt-1 text-sm text-muted-foreground">
                        Manage student records, enrollment, and quick actions.
                    </p>
                </div>

                <div class="flex gap-3">
                    <button
                        @click="exportCSV(filtered, CSVPayload)"
                        class="inline-flex cursor-pointer items-center gap-2 rounded-lg border px-3 py-2 text-sm shadow-sm"
                    >
                        Export
                    </button>
                    <button
                        @click="openAdd"
                        class="inline-flex cursor-pointer items-center gap-2 rounded-lg px-3 py-2 text-sm font-medium shadow-md"
                    >
                        Add Student
                    </button>
                </div>
            </div>

            <div
                class="rounded-2xl border border-sidebar-border/60 bg-gradient-to-b from-white/80 to-white/60 p-4 shadow-sm dark:from-neutral-950 dark:to-neutral-900"
            >
                <div
                    class="flex flex-col gap-4 md:flex-row md:items-center md:justify-between"
                >
                    <div class="flex items-center gap-3">
                        <input
                            v-model="query"
                            placeholder="Search students, email, id..."
                            class="w-64 rounded-md border px-3 py-2 text-sm"
                        />

                        <select
                            v-model="statusFilter"
                            class="rounded-md border px-2 py-2 text-sm"
                        >
                            <option>All</option>
                            <option>Active</option>
                            <option>Suspended</option>
                        </select>

                        <select
                            v-model="classFilter"
                            class="rounded-md border px-2 py-2 text-sm"
                        >
                            <option v-for="c in classes" :key="c">
                                {{ c }}
                            </option>
                        </select>
                    </div>

                    <div
                        class="flex items-center gap-3 text-sm text-muted-foreground"
                    >
                        <div>{{ filtered.length }} students</div>
                        <div class="ml-2">|</div>
                        <div class="flex items-center gap-2">
                            <button
                                @click="deleteSelected"
                                class="cursor-pointer rounded-md border bg-red-500 px-3 py-2 text-sm text-white"
                            >
                                Delete
                            </button>
                            <button
                                class="cursor-pointer rounded-md border px-3 py-2 text-sm"
                            >
                                Import
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Table -->
                <div class="mt-4 overflow-x-auto">
                    <table class="w-full table-auto">
                        <thead>
                            <tr class="text-left text-sm text-muted-foreground">
                                <th class="w-8 pl-2">
                                    <input
                                        type="checkbox"
                                        @change="toggleSelectAll"
                                        :checked="
                                            paginated.every((s) =>
                                                selected.has(s.id),
                                            )
                                        "
                                    />
                                </th>
                                <th class="pl-4">Student</th>
                                <th>Email</th>
                                <th>Class</th>
                                <th>Status</th>
                                <th>Enrolled</th>
                                <th class="pr-4">Actions</th>
                            </tr>
                        </thead>

                        <tbody class="divide-y" v-if="paginated.length">
                            <tr
                                v-for="s in paginated"
                                :key="s.id"
                                class="align-top"
                            >
                                <td class="py-3 pl-2">
                                    <input
                                        type="checkbox"
                                        :checked="selected.has(s.id)"
                                        @change="() => toggleSelect(s.id)"
                                    />
                                </td>
                                <td class="py-3 pl-4">
                                    <div class="flex items-center gap-3">
                                        <div
                                            class="flex h-10 w-10 flex-none items-center justify-center overflow-hidden rounded-full bg-muted/30"
                                        >
                                            {{
                                                s.name
                                                    .split(' ')
                                                    .map((n) => n[0])
                                                    .slice(0, 2)
                                                    .join('')
                                            }}
                                        </div>
                                        <div>
                                            <div class="text-sm font-medium">
                                                {{ s.name }}
                                            </div>
                                            <div
                                                class="text-xs text-muted-foreground"
                                            >
                                                {{ s.id }}
                                            </div>
                                        </div>
                                    </div>
                                </td>
                                <td class="py-3">{{ s.email }}</td>
                                <td class="py-3">
                                    <Chip
                                        :classes="
                                            formatEnrolmentsForChips(
                                                s.enrolments,
                                            )
                                        "
                                        :limit="3"
                                        :maxWidth="140"
                                        chipClass="bg-indigo-50 text-indigo-700 border-indigo-100"
                                    />
                                </td>
                                <td class="py-3">
                                    <span
                                        :class="
                                            s.status === 'Active'
                                                ? 'text-emerald-600'
                                                : 'text-amber-600'
                                        "
                                        class="text-sm font-medium"
                                        >{{ s.status }}</span
                                    >
                                </td>
                                <td class="py-3 text-sm text-muted-foreground">
                                    {{ readableDate(s.created_at || '') }}
                                </td>
                                <td class="py-3 pr-4 text-right">
                                    <div class="flex items-center gap-2">
                                        <button
                                            @click="viewStudent(s)"
                                            class="rounded-md border px-2 py-1 text-sm"
                                        >
                                            View
                                        </button>
                                        <button
                                            @click="openEdit(s)"
                                            class="rounded-md border px-2 py-1 text-sm"
                                        >
                                            Edit
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                        <tbody v-else>
                            <tr>
                                <td
                                    :colspan="paginated.length"
                                    class="py-4 text-center"
                                >
                                    No Data Available
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination -->
                <div class="mt-4 flex items-center justify-between text-sm">
                    <div class="text-muted-foreground">
                        Page {{ page }} of {{ totalPages }}
                    </div>
                    <div class="flex items-center gap-2">
                        <button
                            @click="page = Math.max(1, page - 1)"
                            class="rounded-md border px-3 py-1"
                        >
                            Prev
                        </button>
                        <button
                            @click="page = Math.min(totalPages, page + 1)"
                            class="rounded-md border px-3 py-1"
                        >
                            Next
                        </button>
                    </div>
                </div>
            </div>

            <!-- Drawer: student details -->
            <transition name="slide">
                <div
                    v-if="showDrawer"
                    class="fixed inset-0 z-50 flex items-stretch"
                >
                    <!-- Backdrop: full-screen opaque background; click on it to close -->
                    <div
                        class="absolute inset-0 bg-black/60 backdrop-blur-sm"
                        @click="showDrawer = false"
                        style="pointer-events: auto"
                    ></div>

                    <!-- Drawer sheet: sits above the backdrop -->
                    <div
                        class="relative z-50 ml-auto w-full max-w-md transform bg-white p-6 shadow-xl dark:bg-neutral-900"
                        role="dialog"
                        aria-modal="true"
                        @click.stop
                    >
                        <div class="flex items-start justify-between">
                            <div>
                                <h3 class="text-lg font-semibold">
                                    {{ drawerStudent?.name }}
                                </h3>
                                <p class="text-xs text-muted-foreground">
                                    {{ drawerStudent?.id }}
                                </p>
                            </div>
                            <button @click="showDrawer = false" class="text-sm">
                                Close
                            </button>
                        </div>

                        <div class="mt-4 space-y-3 text-sm">
                            <div>
                                <strong>Email:</strong>
                                {{ drawerStudent?.email }}
                            </div>
                            <div>
                                <strong>Class:</strong>
                                {{ drawerStudent?.class }}
                            </div>
                            <div>
                                <strong>Status:</strong>
                                {{ drawerStudent?.status }}
                            </div>
                            <div>
                                <strong>Enrolled:</strong>
                                {{
                                    readableDate(
                                        drawerStudent?.created_at || '',
                                    )
                                }}
                            </div>
                            <div>
                                <strong>Last active:</strong>
                                {{
                                    readableDate(
                                        drawerStudent?.updated_at || '',
                                    )
                                }}
                            </div>
                        </div>

                        <div class="mt-6 flex gap-2">
                            <button class="rounded-md border px-3 py-2 text-sm">
                                Message
                            </button>
                            <button class="rounded-md border px-3 py-2 text-sm">
                                Reset Password
                            </button>
                        </div>
                    </div>
                </div>
            </transition>

            <!-- Modal: Add / Edit student -->
            <transition name="fade">
                <div
                    v-if="showAddEdit"
                    class="fixed inset-0 z-50 flex items-center justify-center"
                >
                    <div
                        class="absolute inset-0 bg-black/40"
                        @click="showAddEdit = false"
                    ></div>

                    <div
                        class="relative w-full max-w-2xl rounded-lg bg-white p-6 shadow-lg dark:bg-neutral-900"
                    >
                        <h3 class="text-lg font-medium">
                            {{ isExisting ? 'Edit Student' : 'Add Student' }}
                        </h3>

                        <!-- guard: only render form when editing is present -->
                        <form
                            v-if="editing"
                            @submit.prevent="
                                (e) => onSubmit(e, { isEditMode: isExisting })
                            "
                            class="mt-4 grid gap-3 md:grid-cols-2"
                        >
                            <input
                                v-model="editing.name"
                                placeholder="Full name"
                                class="rounded-md border px-3 py-2"
                                required
                            />
                            <input
                                v-model="editing.email"
                                placeholder="Email"
                                type="email"
                                class="rounded-md border px-3 py-2"
                                required
                            />
                            <!--                            <input-->
                            <!--                                v-model="editing.class"-->
                            <!--                                placeholder="Class"-->
                            <!--                                class="rounded-md border px-3 py-2"-->
                            <!--                            />-->
                            <select
                                v-model="editing.class"
                                class="rounded-md border px-3 py-2"
                                required
                            >
                                <option value="" disabled>Select class</option>
                                <option
                                    v-for="cls in classList"
                                    :key="cls.id"
                                    :value="cls.id"
                                >
                                    {{ cls.name }}
                                </option>
                            </select>
                            <select
                                v-model="editing.status"
                                class="rounded-md border px-3 py-2"
                            >
                                <option>Active</option>
                                <option>Suspended</option>
                            </select>

                            <div class="flex justify-end gap-2 md:col-span-2">
                                <button
                                    type="button"
                                    @click="
                                        () => {
                                            showAddEdit = false;
                                            editing = null;
                                        }
                                    "
                                    class="rounded-md border px-3 py-2"
                                >
                                    Cancel
                                </button>
                                <button
                                    type="submit"
                                    class="cursor-pointer rounded-md px-3 py-2"
                                >
                                    {{ isExisting ? 'Update' : 'Create' }}
                                </button>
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

.slide-enter-active,
.slide-leave-active {
    transition:
        transform 0.22s ease,
        opacity 0.18s ease;
}
.slide-enter-from {
    transform: translateX(30%);
    opacity: 0;
}
.slide-enter-to {
    transform: translateX(0%);
    opacity: 1;
}
.slide-leave-from {
    transform: translateX(0%);
    opacity: 1;
}
.slide-leave-to {
    transform: translateX(30%);
    opacity: 0;
}
</style>
