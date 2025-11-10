<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue';
import { index as classesRoute } from '@/routes/classes';
import { type BreadcrumbItem } from '@/types';
import { Head, usePage } from '@inertiajs/vue3';
import { ref, computed, watch, onMounted, onBeforeUnmount, nextTick, type PropType, toRaw } from 'vue';
import { CircleX, CirclePlus } from 'lucide-vue-next';
import { Inertia } from '@inertiajs/inertia';
import { UserIType } from '@/pages/custom/Users.vue';
import { timeAgo } from '@/lib/common.utils';
import { toast } from 'vue3-toastify';
import Spinner from '@/components/ui/spinner/Spinner.vue';
import { showBlockingSpinner } from '@/pages/custom/utils';
import { EnrolmentIType } from '@/pages/custom/Enrolment.vue';

const flash = usePage();
const { props: pageFlash } = flash;

export interface ClassIType{
    id?: string;
    name: string;
    description: string;
    code: string;
    is_active: boolean;
    semester: string;
    year: number;
    created_at: string;
    created_by: UserIType;
    updated_by: UserIType;
    updated_at: string;
    enrolments: Partial<EnrolmentIType[]>;
}

const props = defineProps({
    classes: { type: Array as PropType<ClassIType[]>, default: () => [] },
    users: { type: Array as PropType<UserIType[]>}
});


/* Mock / props (replace with API props) */
const breadcrumbs: BreadcrumbItem[] = [{ title: 'Classes', href: classesRoute().url }];

const classList = ref(toRaw(props?.classes));

const allStudents = ref(props.users);


const baseRoute = '/classes';


/* UI state */
const query = ref('');
const debouncedQuery = ref('');
const termFilter = ref('All');
const selectedClass = ref<Record<string, any> | null>(null);

const showCreateEdit = ref(false);
const editing = ref<any>(null);

const page = ref<number>(1);
const perPage = ref<number>(Number(localStorage.getItem('classesPerPage') || 10));

const selectedIds = ref<string[]>([]); // bulk selection (class ids)

/* Assign modal */
const showAssign = ref(false);
const assignQuery = ref('');
const classAssignments = ref<Record<string, string[]>>({}); // classId -> studentIds

/* Delete confirm */
const showDeleteConfirm = ref(false);
const deletingId = ref<string | null>(null);

const spinner = ref<typeof Spinner | null>(null);

/* Form defaults */
const defaultForm = () => ({
    id: null as string | null,
    name: '',
    code: '',
    description: '',
    semester: 'First',
    year: new Date().getFullYear(),
    is_active: true,
});

/* Debounce search */
let debounceTimer: number | undefined;
watch(query, (q) => {
    window.clearTimeout(debounceTimer);
    debounceTimer = window.setTimeout(() => {
        debouncedQuery.value = q.trim();
        page.value = 1;
    }, 220);
});

/* keyboard shortcut: focus search on "/" */
const searchInputRef = ref<HTMLInputElement | null>(null);
onMounted(() => {
    const onSlash = (e: KeyboardEvent) => {
        if (e.key === '/' && (document.activeElement as HTMLElement)?.tagName !== 'INPUT' && (document.activeElement as HTMLElement)?.tagName !== 'TEXTAREA') {
            e.preventDefault();
            nextTick(() => searchInputRef.value?.focus());
        }
    };
    window.addEventListener('keydown', onSlash);
    onBeforeUnmount(() => window.removeEventListener('keydown', onSlash));
});

/* Filtering, pagination */
const filtered = computed(() => {
    const q = debouncedQuery.value.toLowerCase();
    return classList.value.filter((c) => {
        if (termFilter.value !== 'All' && c.semester !== termFilter.value) return false;
        if (!q) return true;
        return [c.name, c.code, c.updated_by.name, c.id].join(' ').toLowerCase().includes(q);
    });
});

const totalPages = computed(() => Math.max(1, Math.ceil(filtered.value.length / perPage.value)));
const paginated = computed(() => {
    const start = (page.value - 1) * perPage.value;
    return filtered.value.slice(start, start + perPage.value);
});

/* persist perPage */
watch(perPage, (v) => {
    localStorage.setItem('classesPerPage', String(v));
    page.value = 1;
});

/* Form validation */
const formErrors = ref<Record<string, string>>({});
function validateForm(form: Record<string, any>) {
    const errors: Record<string, string> = {};
    if (!form.name || String(form.name).trim().length < 2) errors.name = 'Class name is required (min 2 chars).';
    if (!form.code || String(form.code).trim().length < 1) errors.code = 'Class code is required.';
    if (form.year && (isNaN(Number(form.year)) || Number(form.year) < 1900 || Number(form.year) > 2100)) errors.year = 'Enter a valid year.';
    if (form.description && String(form.description).length > 1000) errors.description = 'Description must be 1000 characters or less.';
    return errors;
}

watch(editing, (nv) => {
    if (!nv) formErrors.value = {};
    else formErrors.value = validateForm(nv);
}, { deep: true });

const isFormValid = computed(() => Object.keys(formErrors.value).length === 0 && !!editing.value && !!editing.value.name && !!editing.value.code);

/* Actions */
function openCreate() {
    editing.value = { ...defaultForm() };
    showCreateEdit.value = true;
    nextTick(() => document.querySelector<HTMLInputElement>('#class-name-input')?.focus());
}

function openEdit(c: Record<string, any>) {
    editing.value = { ...c };
    editing.value.description = editing.value.description ?? '';
    editing.value.semester = editing.value.semester ?? 'First';
    editing.value.year = editing.value.year ?? new Date().getFullYear();
    editing.value.is_active = typeof editing.value.is_active === 'boolean' ? editing.value.is_active : true;
    showCreateEdit.value = true;
    nextTick(() => document.querySelector<HTMLInputElement>('#class-name-input')?.focus());
}

function saveClass() {
    showBlockingSpinner(spinner);
    if (!editing.value) return;
    const id = editing.value.id;
    formErrors.value = validateForm(editing.value);
    if (Object.keys(formErrors.value).length) return;

    const payload = {
        name: String(editing.value.name).trim(),
        code: String(editing.value.code).trim(),
        description: editing.value.description ?? '',
        semester: editing.value.semester ?? 'First',
        year: editing.value.year ? Number(editing.value.year) : null,
        is_active: !!editing.value.is_active,
    };

    if (id) {
        try{
        Inertia.put(`${baseRoute}/${id}`, { id, ...payload });
        toast.success('Class updated successfully');
        }
        catch{
            toast.error('Failed to update class');
        }
    } else {
        try{
            Inertia.post(baseRoute, payload);
            toast.success('Class created successfully.')
        }
        catch{
            toast.error('Failed to create class')
        }
    }

    showCreateEdit.value = false;
    editing.value = null;
}

/* Assign modal */
function openAssign(c: Record<string, any>) {
    selectedClass.value = c;
    if (!classAssignments.value[c.id]) classAssignments.value[c.id] = [];
    showAssign.value = true;
    nextTick(() => document.querySelector<HTMLInputElement>('#assign-search')?.focus());
}

// function assignStudents(selectedIdsList: string[]) {
//     if (!selectedClass.value) return;
//     classAssignments.value[selectedClass.value.id] = selectedIdsList;
//     const classObj = classList.value.find((x) => x.id === selectedClass.value!.id);
//     if (classObj) classObj.studentsCount = selectedIdsList.length;
//     showAssign.value = false;
//     pushToast('Assignments updated');
// }
function assignStudents(selectedIdsList: string[]) {
    showBlockingSpinner(spinner);
    if (!selectedClass.value) return;
    const classId = selectedClass.value.id;
    showBlockingSpinner(spinner);

    // Decide API endpoint — recommended: dedicated assign route
    const url = `${baseRoute}/${classId}/assign`;

    try{
        Inertia.put(url, { ids: selectedIdsList });
        toast.success('Enrolment successful!')
    }
    catch{
        toast.error('Enrolment failed');
    }
}
function searchAssignList() {
    const q = assignQuery.value.trim().toLowerCase();
    return allStudents?.value.filter((s) => !q || s.name.toLowerCase().includes(q) || s.id.toLowerCase().includes(q));
}

/* Delete */
function confirmDelete(id: string) {
    deletingId.value = id;
    showDeleteConfirm.value = true;
}

function deleteClassConfirm() {
    const id = deletingId.value || '';
    if (!id) return;
try{
    Inertia.delete(`${baseRoute}/${id}`);
    toast.success('Deleted successfully.')
}
catch{
    toast.error('Failed to delete')
}
finally {
    showDeleteConfirm.value = false;
    deletingId.value = null;
}

}

/* Bulk actions */
function toggleSelectAllOnPage() {
    const idsOnPage = paginated.value.map((x) => x.id);
    const allSelected = idsOnPage.every((id) => selectedIds.value.includes(id));
    if (allSelected) selectedIds.value = selectedIds.value.filter((id) => !idsOnPage.includes(id));
    else selectedIds.value = Array.from(new Set([...selectedIds.value, ...idsOnPage]));
}

function bulkDeleteSelected() {
    if (!selectedIds.value.length) return toast.error('No classes selected');
    if (!confirm(`Delete ${selectedIds.value.length} classes? This cannot be undone.`)) return;
    classList.value = classList.value.filter((c) => !selectedIds.value.includes(c.id));
    selectedIds.value = [];
    pushToast('Deleted selected classes');
}


/* Utility: highlight search matches for display */
function highlight(text = '', q = '') {
    if (!q) return text;
    const idx = text.toLowerCase().indexOf(q.toLowerCase());
    if (idx === -1) return text;
    const before = text.slice(0, idx);
    const match = text.slice(idx, idx + q.length);
    const after = text.slice(idx + q.length);
    return `${before}<mark class="rounded bg-yellow-100 px-0.5 font-semibold">${match}</mark>${after}`;
}

/* Modal focus + escape handling */
const modalRef = ref<HTMLElement | null>(null);
const firstInputRef = ref<HTMLInputElement | null>(null);

function closeCreateEdit() {
    showCreateEdit.value = false;
    editing.value = null;
}

/* prevent background scroll & autofocus when modal opens */
function onKeyDown(e: KeyboardEvent) {
    if (e.key === 'Escape' && showCreateEdit.value) {
        e.preventDefault();
        closeCreateEdit();
    }
}

function trapTabKey(e: KeyboardEvent) {
    if (!showCreateEdit.value) return;
    if (e.key !== 'Tab') return;

    const container = modalRef.value;
    if (!container) return;

    const focusable = Array.from(container.querySelectorAll<HTMLElement>('a[href], button:not([disabled]), textarea, input, select, [tabindex]:not([tabindex="-1"])'))
        .filter((el) => !el.hasAttribute('disabled') && el.offsetParent !== null);

    if (!focusable.length) return;

    const first = focusable[0];
    const last = focusable[focusable.length - 1];
    const active = document.activeElement as HTMLElement;

    if (e.shiftKey) {
        if (active === first) {
            e.preventDefault();
            last.focus();
        }
    } else {
        if (active === last) {
            e.preventDefault();
            first.focus();
        }
    }
}

watch(showCreateEdit, async (open) => {
    if (open) {
        document.documentElement.style.overflow = 'hidden';
        await nextTick();
        firstInputRef.value?.focus();
        document.addEventListener('keydown', onKeyDown);
        document.addEventListener('keydown', trapTabKey);
    } else {
        document.documentElement.style.overflow = '';
        document.removeEventListener('keydown', onKeyDown);
        document.removeEventListener('keydown', trapTabKey);
    }
});

onBeforeUnmount(() => {
    document.documentElement.style.overflow = '';
    document.removeEventListener('keydown', onKeyDown);
    document.removeEventListener('keydown', trapTabKey);
});
</script>

<template>
    <Head title="Manage Classes" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex h-full flex-1 flex-col gap-6 overflow-auto rounded-xl p-6">
            <!-- Header -->
            <div class="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
                <div>
                    <h1 class="text-2xl font-semibold">Classes</h1>
                    <p class="mt-1 text-sm text-muted-foreground">Create classes, assign teachers and students, and manage enrollment.</p>
                </div>

                <div class="flex items-center gap-3">
                    <button @click="openCreate" class="inline-flex items-center gap-2 rounded-lg px-4 py-2 text-sm font-medium shadow hover:shadow-md focus:outline-none focus:ring cursor-pointer">
                        <CirclePlus />
                        New Class
                    </button>

                    <button class="inline-flex items-center gap-2 rounded-lg border px-3 py-2 text-sm bg-white" @click="toggleSelectAllOnPage" :title="paginated.length ? 'Select all on page' : 'No classes on page'">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2l4 -4" />
                        </svg>
                        Select page
                    </button>
                </div>
            </div>


            <!-- Controls + list -->
            <div class="rounded-2xl border bg-gradient-to-b from-white/80 to-white/60 p-4 shadow-sm">
                <div class="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
                    <div class="flex items-center gap-3 w-full md:w-auto">
                        <div class="relative flex-1 md:flex-none">
                            <input ref="searchInputRef" v-model="query" aria-label="Search classes" placeholder="Search classes, codes, teachers... (press /)" class="w-full rounded-md border px-3 py-2 text-sm pr-10" />
                            <div class="absolute right-2 top-2 text-xs text-muted-foreground">⌘K</div>
                        </div>

                        <select v-model="termFilter" class="rounded-md border px-3 py-2 text-sm">
                            <option>All</option>
                            <option>Semester 1</option>
                            <option>Semester 2</option>
                            <option>Semester 3</option>
                        </select>

                        <select v-model.number="perPage" class="rounded-md border px-3 py-2 text-sm" title="Items per page">
                            <option :value="5">5 / page</option>
                            <option :value="10">10 / page</option>
                            <option :value="20">20 / page</option>
                        </select>
                    </div>

                    <div class="flex items-center gap-3 text-sm text-muted-foreground">
                        <div>{{ filtered.length }} classes</div>
                        <div class="ml-2">|</div>
                        <div class="flex items-center gap-2">
                            <button :disabled="!selectedIds.length" @click="bulkDeleteSelected" class="rounded-md border px-3 py-2 text-sm" :class="!selectedIds.length ? 'opacity-50 cursor-not-allowed' : ''">Delete selected</button>
                            <button class="rounded-md border px-3 py-2 text-sm">Export</button>
                        </div>
                    </div>
                </div>

                <!-- Empty -->
                <div v-if="filtered.length === 0" class="mt-6 rounded-lg border-dashed border-2 border-gray-200 p-6 text-center">
                    <p class="text-sm font-medium">No classes found</p>
                    <p class="mt-2 text-xs text-muted-foreground">Try adjusting your filters or create a new class.</p>
                    <div class="mt-4"><button @click="openCreate" class="rounded-md bg-primary-600 px-3 py-2 text-white">Create your first class</button></div>
                </div>

                <!-- Classes grid -->
                <div v-else class="mt-4 grid gap-4 md:grid-cols-2">
                    <div v-for="c in paginated" :key="c.id" class="group flex items-start justify-between gap-4 rounded-2xl border p-4 shadow-sm bg-white hover:shadow-md transition">
                        <div class="flex items-center gap-4 min-w-0">
                            <input type="checkbox" class="h-4 w-4" :value="c.id" v-model="selectedIds" aria-label="Select class" />

                            <div class="h-12 w-12 flex-none rounded-lg bg-muted/30 flex items-center justify-center text-lg font-semibold text-primary-700">
                                {{ c.code }}
                            </div>

                            <div class="min-w-0">
                                <div class="flex items-center gap-3">
                                    <div class="text-sm font-medium truncate" v-html="highlight(c.name, debouncedQuery)"></div>
                                    <div class="text-xs text-muted-foreground px-2 py-1 rounded bg-muted/10">{{ c.semester }} • {{ c.year }}</div>
                                </div>
                                <div class="text-xs text-muted-foreground truncate">Created by {{ c.created_by.name }} • Last updated {{ timeAgo(c.updated_at || '') }}</div>
                                <div class="mt-2 text-xs text-muted-foreground">
                                    {{ c.enrolments?.length || 0 }} students •
                                    <span :class="c.is_active ? 'text-emerald-600' : 'text-amber-600'">{{ c.is_active ? 'Active' : 'Inactive' }}</span>
                                </div>
                            </div>
                        </div>

                        <div class="flex items-center gap-2">
                            <button @click="openAssign(c)" class="rounded-md border px-3 py-2 text-sm hidden group-hover:inline-flex cursor-pointer">Assign</button>
                            <button @click="openEdit(c)" class="rounded-md border px-3 py-2 text-sm cursor-pointer">Edit</button>
                            <button @click="confirmDelete(c.id)" class="rounded-md border px-3 py-2 text-sm text-rose-600 cursor-pointer">Delete</button>
                        </div>
                    </div>
                </div>

                <!-- Pagination -->
                <div class="mt-4 flex flex-col gap-3 md:flex-row md:items-center md:justify-between text-sm">
                    <div class="text-muted-foreground">Page {{ page }} of {{ totalPages }}</div>
                    <div class="flex items-center gap-2">
                        <button @click="page = Math.max(1, page - 1)" :disabled="page === 1" class="rounded-md border px-3 py-1">Prev</button>
                        <input type="number" v-model.number="page" :min="1" :max="totalPages" class="w-16 rounded-md border px-2 py-1 text-sm text-center" />
                        <button @click="page = Math.min(totalPages, page + 1)" :disabled="page === totalPages" class="rounded-md border px-3 py-1">Next</button>
                    </div>
                </div>
            </div>

            <!-- Create / Edit Modal -->
            <transition name="modal" enter-active-class="transition ease-out duration-200" leave-active-class="transition ease-in duration-150">
                <div v-if="showCreateEdit" class="fixed inset-0 z-50 flex items-center justify-center px-4" role="dialog" aria-modal="true" aria-labelledby="class-modal-title" aria-describedby="class-modal-desc">
                    <div class="absolute inset-0 bg-black/40" @click="closeCreateEdit"></div>

                    <form @submit.prevent="saveClass" @click.stop ref="modalRef" class="relative w-full max-w-2xl rounded-lg bg-white p-6 shadow-lg z-10">
                        <div class="flex items-start justify-between gap-4">
                            <div>
                                <h3 id="class-modal-title" class="text-lg font-medium">{{ editing?.id ? 'Edit Class' : 'Create Class' }}</h3>
                                <p id="class-modal-desc" class="text-xs text-muted-foreground">Define class details. These map directly to the roster and reporting tools.</p>
                            </div>

                            <button type="button" @click="closeCreateEdit" aria-label="Close modal" class="text-muted-foreground cursor-pointer">
                                <CircleX />
                            </button>
                        </div>

                        <div class="mt-4 grid gap-3 md:grid-cols-2">
                            <div class="md:col-span-2">
                                <label class="block text-xs font-medium text-muted-foreground">Name <span class="text-rose-600">*</span></label>
                                <input id="class-name-input" ref="firstInputRef" v-model="editing.name" placeholder="e.g. Form 1A" aria-required="true" :aria-invalid="!!formErrors.name" class="mt-1 w-full rounded-md border px-3 py-2 text-sm" />
                                <p v-if="formErrors.name" class="mt-1 text-xs text-rose-600">{{ formErrors.name }}</p>
                            </div>

                            <div>
                                <label class="block text-xs font-medium text-muted-foreground">Code <span class="text-rose-600">*</span></label>
                                <input v-model="editing.code" placeholder="e.g. F1A" aria-required="true" :aria-invalid="!!formErrors.code" class="mt-1 w-full rounded-md border px-3 py-2 text-sm" />
                                <p v-if="formErrors.code" class="mt-1 text-xs text-rose-600">{{ formErrors.code }}</p>
                            </div>

                            <div>
                                <label class="block text-xs font-medium text-muted-foreground">Status</label>
                                <select v-model="editing.is_active" class="mt-1 w-full rounded-md border px-3 py-2 text-sm" aria-label="Status">
                                    <option :value="true">Active</option>
                                    <option :value="false">Inactive</option>
                                </select>
                            </div>

                            <div class="md:col-span-2">
                                <label class="block text-xs font-medium text-muted-foreground">Description</label>
                                <textarea v-model="editing.description" rows="4" placeholder="Optional description (max 1000 chars)" class="mt-1 w-full rounded-md border px-3 py-2 text-sm"></textarea>
                                <div class="mt-1 flex items-center justify-between text-xs text-muted-foreground">
                                    <div v-if="formErrors.description" class="text-rose-600">{{ formErrors.description }}</div>
                                    <div class="ml-auto">{{ (editing.description || '').length }} / 1000</div>
                                </div>
                            </div>

                            <div>
                                <label class="block text-xs font-medium text-muted-foreground">Semester</label>
                                <select v-model="editing.semester" class="mt-1 w-full rounded-md border px-3 py-2 text-sm">
                                    <option>Semester 1</option>
                                    <option>Semester 2</option>
                                    <option>Semester 3</option>
                                </select>
                            </div>

                            <div>
                                <label class="block text-xs font-medium text-muted-foreground">Year</label>
                                <input v-model.number="editing.year" type="number" min="1900" max="2100" :aria-invalid="!!formErrors.year" class="mt-1 w-full rounded-md border px-3 py-2 text-sm" />
                                <p v-if="formErrors.year" class="mt-1 text-xs text-rose-600">{{ formErrors.year }}</p>
                            </div>

                            <div class="md:col-span-2 flex items-center gap-3">
                                <div class="ml-auto flex gap-2">
                                    <button type="button" @click="closeCreateEdit" class="rounded-md border px-3 py-2">Cancel</button>
                                    <button :disabled="!isFormValid" type="submit" class="rounded-md px-3 py-2 disabled:opacity-60 cursor-pointer bg-black text-white">Save</button>
                                </div>
                            </div>
                        </div>
                    </form>
                </div>
            </transition>

            <!-- Assign modal -->
            <transition name="fade">
                <div v-if="showAssign" class="fixed inset-0 z-50 flex items-start justify-center pt-16" role="dialog" aria-modal="true">
                    <div class="absolute inset-0 bg-black/40" @click="showAssign = false"></div>
                    <div class="relative w-full max-w-3xl rounded-lg bg-white p-6 shadow-lg z-10">
                        <div class="flex items-center justify-between">
                            <div>
                                <h3 class="text-lg font-semibold">Assign students to {{ selectedClass?.name }}</h3>
                                <p class="text-xs text-muted-foreground">Select students to add or remove from this class.</p>
                            </div>
                            <div class="text-sm text-muted-foreground">Assigned: {{ (classAssignments[selectedClass?.id || ''] || []).length }}</div>
                        </div>

                        <div class="mt-4 grid grid-cols-1 gap-4 md:grid-cols-2">
                            <div>
                                <input id="assign-search" v-model="assignQuery" placeholder="Search students" class="w-full rounded-md border px-3 py-2 text-sm" />
                                <div class="mt-3 max-h-60 overflow-auto rounded-md border p-2">
                                    <div v-for="s in searchAssignList()" :key="s.id" class="flex items-center justify-between gap-3 rounded p-2 hover:bg-muted/10">
                                        <div class="text-sm">{{ s.name }} <span class="text-xs text-muted-foreground">• {{ s.status }}</span></div>
                                        <div><input type="checkbox" :value="s.id" v-model="classAssignments[selectedClass?.id || '']" /></div>
                                    </div>
                                </div>
                                <div class="mt-2">
                                    <button @click="() => { const id = selectedClass!.id; classAssignments.value[id] = Array.from(new Set([...(classAssignments.value[id]||[]), ...searchAssignList().map(s=>s.id)])); }" class="rounded-md border px-3 py-1 text-sm">Select visible</button>
                                </div>
                            </div>

                            <div>
                                <div class="text-xs text-muted-foreground">Selected students</div>
                                <div class="mt-3 max-h-60 overflow-auto space-y-2">
                                    <div v-for="sid in (classAssignments[selectedClass?.id || ''] || [])" :key="sid" class="flex items-center justify-between gap-3 rounded border p-2">
                                        <div class="text-sm">{{ allStudents.find(a => a.id === sid)?.name || sid }} <span class="text-xs text-muted-foreground">• {{ sid }}</span></div>
                                        <button @click="() => { const arr = classAssignments[selectedClass!.id] || []; classAssignments[selectedClass!.id] = arr.filter(x=>x!==sid); }" class="text-sm">Remove</button>
                                    </div>
                                </div>
                                <div class="mt-4 flex justify-end gap-2">
                                    <button @click="showAssign = false" class="rounded-md border px-3 py-2">Cancel</button>
                                    <button @click="() => assignStudents(classAssignments[selectedClass?.id || ''] || [])" class="rounded-md bg-primary-600 px-3 py-2 bg-black text-white">Save</button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </transition>

            <!-- Delete confirm -->
            <transition name="fade">
                <div v-if="showDeleteConfirm" class="fixed inset-0 z-60 flex items-center justify-center">
                    <div class="absolute inset-0 bg-black/40" @click="showDeleteConfirm = false"></div>
                    <div class="relative w-full max-w-md rounded-lg bg-white p-6 shadow-lg z-10">
                        <h3 class="text-lg font-medium">Delete class?</h3>
                        <p class="mt-2 text-sm text-muted-foreground">This will permanently remove the class and its local metadata. This cannot be undone.</p>
                        <div class="mt-4 flex justify-end gap-2">
                            <button @click="showDeleteConfirm = false" class="rounded-md border px-3 py-2">Cancel</button>
                            <button @click="deleteClassConfirm" class="rounded-md bg-rose-600 px-3 py-2 text-white cursor-pointer">Delete</button>
                        </div>
                    </div>
                </div>
            </transition>
        </div>
    </AppLayout>
    <Spinner ref="spinner" />
</template>

<style scoped>
.text-muted-foreground { color: #6b7280; }
.bg-muted\/30 { background-color: rgba(107,112,128,0.08); }
.fade-enter-active, .fade-leave-active { transition: opacity .18s ease; }
.fade-enter-from, .fade-leave-to { opacity: 0; }

.modal-enter-from { transform: translateY(6px); opacity: 0; }
.modal-enter-to { transform: translateY(0); opacity: 1; }
.modal-leave-from { transform: translateY(0); opacity: 1; }
.modal-leave-to { transform: translateY(6px); opacity: 0; }

mark { background: rgba(253, 224, 71, 0.2); padding: 0 0.125rem; border-radius: 2px; }
</style>
