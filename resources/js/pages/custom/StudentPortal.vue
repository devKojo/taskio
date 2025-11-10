<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue';
import axios from 'axios';
import { toast } from 'vue3-toastify';
import type { UserIType } from '@/pages/custom/Users.vue';
import { logout } from '@/routes';
import { Link, router } from '@inertiajs/vue3';
import { ClassIType } from '@/pages/custom/Classes.vue';
import { AssignmentDocumentIType } from '@/pages/custom/Assignments.vue';


export interface AssignmentIType {
    id: string;
    classId: string | null;
    className?: string | null;
    documentId?: string | null; // assignment_document_id from server
    publishedBy?: string | null;
    due?: string | null;
    status?: string;
    progress?: number;
    submissions?: Array<any>;
    _raw?: any;
    document: AssignmentDocumentIType
}

export interface AssignmentAllocationIType extends ClassIType {
    assignment_allocations: AssignmentIType[];
}

// Props
const props = defineProps<{
    assignmentAllocation?: AssignmentAllocationIType[] | null;
    user?: UserIType | UserIType[] | null;
}>();
console.log(props.assignmentAllocation);

// Normalize student prop: accept single object OR array (use first)
const rawUser = props.user;
const student = ref<UserIType | null>(null);
if (Array.isArray(rawUser)) {
    student.value = rawUser.length ? rawUser[0] : null;
} else {
    student.value = rawUser ?? null;
}
const studentId = computed(() => student.value?.id ?? null);

// Build classes & assignments from the new structure
const rawAllocations = ref<Array<AssignmentAllocationIType>>(
    (props.assignmentAllocation as AssignmentAllocationIType[]) ?? [],
);

watch(
    () => props.assignmentAllocation,
    (v) => {
        rawAllocations.value = (v as AssignmentAllocationIType[]) ?? [];
        // re-compute derived lists automatically via computed
    },
);

const classes = computed(() => {
    return rawAllocations.value.map((c) => ({
        id: c.id,
        name: c.name,
        code: c.code,
        enrolments: c.enrolments ?? [],
        created_by: c.created_by ?? null,
        _raw: c,
    }));
});

// Flatten assignments: each class can have assignment_allocations array
const assignments = computed<AssignmentIType[]>(() => {
    const out: AssignmentIType[] = [];
    for (const c of rawAllocations.value) {
        const classId = c.id;
        const className = c.name;
        const allocs = Array.isArray(c.assignment_allocations)
            ? c.assignment_allocations
            : [];
        for (const a of allocs) {
            out.push({
                id: a.id ?? `${classId}-${a.document.id}`,
                classId,
                className,
                title: a.document.title,
                description: a.document.description,
                documentId: a.document.id ?? null,
                file_url: a.document.file_url,
                publishedBy: a.document.published_by ?? null,
                due: a.document.due_date ?? null,
                status: 'not-started',
                progress: 0,
                submissions: (a as any).submissions
                    ? (a as any).submissions.slice()
                    : [],
                _raw: { class: c, allocation: a },
            });
        }
    }
    return out.sort((x, y) => {
        const dx = x.due ? new Date(x.due).getTime() : Infinity;
        const dy = y.due ? new Date(y.due).getTime() : Infinity;
        return dx - dy;
    });
});

// UI state
const query = ref('');
const filterStatus = ref<
    'all' | 'in-progress' | 'not-started' | 'submitted' | 'overdue'
>('all');
const selectedClassId = ref<string | null>(null);
const selectedAssignment = ref<AssignmentIType | null>(null);

// Submission upload state (replicated from Assignment component)
const submissionFiles = ref<File[]>([]);
const fileInputRef = ref<HTMLInputElement | null>(null);
const uploading = ref(false);
const uploadProgress = ref(0);
const uploadErrors = ref<Record<string, string>>({});

// Derived lists
const studentClasses = computed(() => {
    if (!studentId.value) return classes.value;
    // match by enrolments array (server ClassIType.enrolments)
    return classes.value.filter(
        (c: any) =>
            Array.isArray(c.enrolments) &&
            c.enrolments.some(
                (e: any) => (e.user_id ?? e.userId) === studentId.value,
            ),
    );
});

const studentAssignments = computed(() => {
    const classIds = new Set(studentClasses.value.map((c) => c.id));
    return assignments.value.filter((a) => classIds.has(a.classId as string));
});

const totalAssignments = computed(() => studentAssignments.value.length);
const inProgressCount = computed(
    () =>
        studentAssignments.value.filter((a) => a.status === 'in-progress')
            .length,
);
const submittedCount = computed(
    () =>
        studentAssignments.value.filter(
            (a) =>
                a.submissions &&
                a.submissions.some((s: any) => s.studentId === studentId.value),
        ).length,
);
const overdueCount = computed(
    () => studentAssignments.value.filter((a) => a.status === 'overdue').length,
);

const filteredAssignments = computed(() => {
    const q = query.value?.toLowerCase?.() ?? '';
    return studentAssignments.value.filter((a: any) => {
        if (filterStatus.value !== 'all') {
            if (filterStatus.value === 'submitted') {
                if (
                    !a.submissions?.some(
                        (s: any) => s.studentId === studentId.value,
                    )
                )
                    return false;
            } else if (a.status !== filterStatus.value) return false;
        }
        if (selectedClassId.value && a.classId !== selectedClassId.value)
            return false;
        if (!q) return true;
        return [a.title ?? a.id, a.id].join(' ').toLowerCase().includes(q);
    });
});

// small helpers
function daysFromNow(dateStr: string | null | undefined) {
    if (!dateStr) return Infinity;
    const diff =
        (new Date(dateStr).getTime() - Date.now()) / (1000 * 60 * 60 * 24);
    return Math.round(diff);
}

function ringStroke(progress: number) {
    const circumference = 2 * Math.PI * 18; // r=18
    return `${Math.round((progress / 100) * circumference)} ${Math.round(circumference)}`;
}

// Assignment interactions (local updates)
function startAssignment(a: AssignmentIType) {
    if (a.status === 'not-started') a.status = 'in-progress';
    a.progress = Math.max(5, a.progress ?? 0);
    toast.info('Started assignment');
}

function openAssignment(a: AssignmentIType) {
    selectedAssignment.value = JSON.parse(JSON.stringify(a));
    submissionFiles.value = [];
    uploadProgress.value = 0;
    uploadErrors.value = {};
    if (fileInputRef.value) {
        try {
            fileInputRef.value.value = '';
        } catch (e) {}
    }
}

function closeDrawer() {
    selectedAssignment.value = null;
}

// file chooser
function onFilesSelected(e: Event) {
    const input = e.target as HTMLInputElement;
    if (!input.files) return;
    submissionFiles.value = Array.from(input.files);
}

// validate submission before upload
function validateSubmission() {
    const errs: Record<string, string> = {};
    if (!selectedAssignment.value) errs.assignment = 'No assignment selected';
    if (!submissionFiles.value.length)
        errs.files = 'Please select at least one file to upload';
    const maxBytes = 50 * 1024 * 1024; // allow up to 50MB aggregated (adjust as needed)
    const total = submissionFiles.value.reduce((s, f) => s + f.size, 0);
    if (total > maxBytes)
        errs.files = `Total files too large (max ${Math.round(maxBytes / 1024 / 1024)} MB)`;
    uploadErrors.value = errs;
    return Object.keys(errs).length === 0;
}

// Upload helper: presign -> PUT to S3 with progress
function uploadFileToS3(
    presignUrl: string,
    file: File,
    onProgress?: (p: number) => void,
) {
    return new Promise<void>((resolve, reject) => {
        const xhr = new XMLHttpRequest();
        xhr.open('PUT', presignUrl, true);
        if (file.type) xhr.setRequestHeader('Content-Type', file.type);
        xhr.upload.onprogress = (ev: ProgressEvent) => {
            if (ev.lengthComputable && onProgress)
                onProgress(Math.round((ev.loaded / ev.total) * 100));
        };
        xhr.onload = () => {
            if (xhr.status >= 200 && xhr.status < 300) resolve();
            else
                reject(new Error(`S3 upload failed with status ${xhr.status}`));
        };
        xhr.onerror = () =>
            reject(new Error('S3 upload failed (network error)'));
        xhr.onabort = () => reject(new Error('S3 upload aborted'));
        xhr.send(file);
    });
}

// Create a submission — attempts real upload first, falls back to local/mock if endpoints unavailable
async function createSubmission(assignmentId: string) {
    if (!studentId.value) {
        toast.error('You must be signed in to submit.');
        return;
    }
    const assignment = assignments.value.find((a) => a.id === assignmentId);
    if (!assignment) {
        toast.error('Assignment not found');
        return;
    }

    // if no files, fall back to the mocked behavior (keeps previous behavior safe)
    if (!submissionFiles.value.length) {
        // local mock submit
        assignment.submissions.push({
            id: `SUB-${Date.now()}`,
            studentId: studentId.value,
            files: [{ name: '(manual submit)' }],
            createdAt: new Date().toISOString(),
        });
        assignment.status = 'submitted';
        assignment.progress = 100;
        pushToast('Submission created (mock)');
        closeDrawer();
        return;
    }

    if (!validateSubmission()) {
        toast.error('Please fix errors before uploading.');
        return;
    }

    uploading.value = true;
    uploadProgress.value = 0;
    uploadErrors.value = {};

    try {
        const uploadedKeys: string[] = [];

        // For each file, request a presigned URL from backend, upload it, then collect key
        for (let i = 0; i < submissionFiles.value.length; i++) {
            const file = submissionFiles.value[i];

            // ask backend for presign (assumed endpoint). Adjust endpoint as your API expects.
            const presignResp = await axios.post(
                '/assignments/submissions/presign',
                {
                    filename: file.name,
                    content_type: file.type || 'application/octet-stream',
                    assignment_id: assignmentId,
                    student_id: studentId.value,
                },
            );

            const presignData = presignResp.data?.data ?? presignResp.data;
            if (!presignData || !presignData.url || !presignData.key) {
                throw new Error('Invalid presign response from server');
            }

            const { url: presignedUrl, key } = presignData;

            // upload with progress; compute overall progress as average across files
            await uploadFileToS3(presignedUrl, file, (p) => {
                // update coarse-grained progress: (i * 100 + p) / totalFiles
                const perFileWeight = 1 / submissionFiles.value.length;
                uploadProgress.value = Math.round(
                    (i * 100 + p) * perFileWeight,
                );
            });

            uploadedKeys.push(key);
        }

        // Inform backend to complete/record the submission — assumed endpoint below
        const completeForm = new FormData();
        completeForm.append('assignment_id', assignmentId);
        completeForm.append('student_id', studentId.value);
        uploadedKeys.forEach((k) => completeForm.append('keys[]', k));

        const completeResp = await axios.post(
            '/assignments/submissions/complete',
            completeForm,
            {
                headers: { 'Content-Type': 'multipart/form-data' },
            },
        );

        const created = completeResp.data?.data ?? completeResp.data;
        // if backend returned the submission, push it; otherwise create a minimal local record
        const submissionRecord =
            created && created.id
                ? created
                : {
                      id: `SUB-${Date.now()}`,
                      studentId: studentId.value,
                      files: submissionFiles.value.map((f) => ({
                          name: f.name,
                      })),
                      createdAt: new Date().toISOString(),
                  };

        assignment.submissions.push(submissionRecord);
        assignment.status = 'submitted';
        assignment.progress = 100;

        toast.success('Submission uploaded successfully');
        closeDrawer();

    } catch (err: any) {
        const message =
            err?.response?.data?.message ?? err?.message ?? 'Upload failed';
        toast.error(message);
        if (err?.response?.data?.errors) {
            const srvErrors: Record<string, string> = {};
            for (const k in err.response.data.errors) {
                const val = err.response.data.errors[k];
                srvErrors[k] = Array.isArray(val) ? val.join(' ') : String(val);
            }
            uploadErrors.value = srvErrors;
        }
    } finally {
        uploading.value = false;
        uploadProgress.value = 100;
    }
}

// small toast utility (local) so component remains self-contained
const toasts = ref<Array<{ id: number; msg: string }>>([]);
let toastId = 1;
function pushToast(msg: string) {
    const id = toastId++;
    toasts.value.push({ id, msg });
    setTimeout(() => {
        toasts.value = toasts.value.filter((t) => t.id !== id);
    }, 3000);
}

// status refresher (keeps overdue detection)
function refreshStatuses() {
    assignments.value.forEach((a: any) => {
        const dueDays = daysFromNow(a.due);
        if (
            a.status !== 'submitted' &&
            typeof dueDays === 'number' &&
            dueDays < 0
        )
            a.status = 'overdue';
    });
}

const handleLogout = () => {
    router.flushAll();
};

onMounted(() => {
    refreshStatuses();
    setInterval(refreshStatuses, 60_000);
});
</script>

<template>
    <div class="bg-surface-50 min-h-screen" style="--header-h: 6rem">
        <!-- fixed header -->
        <div
            class="bg-surface-50/95 fixed inset-x-0 top-0 z-40 border-b backdrop-blur-sm"
        >
            <div class="mx-auto max-w-6xl p-6">
                <header class="flex items-center justify-between gap-4">
                    <div class="flex items-center gap-4">
                        <div
                            class="from-primary-500 flex h-14 w-14 items-center justify-center rounded-full bg-gradient-to-br to-indigo-500 text-xl font-bold text-white"
                        >
                            {{
                                student?.name
                                    ? student.name
                                          .split(' ')
                                          .map((n) => n[0])
                                          .slice(0, 2)
                                          .join('')
                                    : 'ST'
                            }}
                        </div>
                        <div>
                            <h2 class="text-lg font-semibold">
                                Welcome back, {{ student?.name ?? 'Student' }}
                            </h2>
                            <p class="text-sm text-muted-foreground">
                                Here's your assignments snapshot. Tap an
                                assignment to open details and submit work.
                            </p>
                        </div>
                    </div>

                    <div class="flex items-center gap-3">
                        <!--                        <button @click="$emit && $emit('open-profile')" class="px-3 py-2 rounded-md border text-sm">Profile</button>-->
                        <Link
                            class="cursor-pointer rounded-md bg-rose-600 px-3 py-2 text-sm text-white"
                            :href="logout()"
                            @click="handleLogout"
                            as="button"
                            data-test="logout-button"
                        >
                            Logout
                        </Link>
                    </div>
                </header>
            </div>
        </div>

        <div class="mx-auto max-w-6xl space-y-6 p-6 pt-[var(--header-h)] mt-6">
            <div class="grid grid-cols-1 gap-6 lg:grid-cols-4">
                <section class="lg:col-span-1">
                    <div
                        class="sticky top-[calc(var(--header-h)+1rem)] space-y-4 self-start"
                        style="
                            max-height: calc(100vh - var(--header-h) - 2rem);
                            overflow: auto;
                            padding-right: 0.5rem;
                        "
                    >
                        <div class="rounded-xl border bg-white p-4 shadow-sm">
                            <h3 class="text-sm font-medium">Your Classes</h3>
                            <div class="mt-3 space-y-2">
                                <button
                                    v-for="c in studentClasses"
                                    :key="c.id"
                                    @click="selectedClassId = c.id"
                                    :class="[
                                        'w-full rounded-md px-3 py-2 text-left',
                                        'hover:bg-surface-100',
                                        selectedClassId === c.id
                                            ? 'bg-primary-50 ring-primary-200 ring-1'
                                            : '',
                                    ]"
                                >
                                    <div
                                        class="flex items-center justify-between"
                                    >
                                        <div class="text-sm font-medium">
                                            {{ c.name }}
                                        </div>
                                        <div
                                            class="text-xs text-muted-foreground"
                                        >
                                            {{ c.code ?? '' }}
                                        </div>
                                    </div>
                                    <div class="text-xs text-muted-foreground">
                                        {{ c.created_by?.name ?? '' }}
                                    </div>
                                </button>
                            </div>

                            <div class="mt-4 border-t pt-3">
                                <input
                                    v-model="query"
                                    placeholder="Search assignments..."
                                    class="w-full rounded-md border px-3 py-2 text-sm"
                                />
                            </div>
                        </div>

                        <div class="rounded-xl border bg-white p-4 shadow-sm">
                            <h3 class="text-sm font-medium">Quick Stats</h3>
                            <div class="mt-3 flex flex-wrap gap-3">
                                <div
                                    class="flex w-full items-center gap-3 rounded-lg bg-gradient-to-r from-white to-white p-3 shadow-xs"
                                >
                                    <div class="flex items-center gap-2">
                                        <div class="text-2xl font-bold">
                                            {{ totalAssignments }}
                                        </div>
                                        <div
                                            class="text-xs text-muted-foreground"
                                        >
                                            Assignments
                                        </div>
                                    </div>
                                </div>
                                <div class="flex w-full items-center gap-3">
                                    <div
                                        class="w-1/3 rounded-md bg-emerald-50 p-2 text-center"
                                    >
                                        <div class="text-sm font-semibold">
                                            {{ inProgressCount }}
                                        </div>
                                        <div
                                            class="text-xs text-muted-foreground"
                                        >
                                            In progress
                                        </div>
                                    </div>
                                    <div
                                        class="w-1/3 rounded-md bg-amber-50 p-2 text-center"
                                    >
                                        <div class="text-sm font-semibold">
                                            {{ overdueCount }}
                                        </div>
                                        <div
                                            class="text-xs text-muted-foreground"
                                        >
                                            Overdue
                                        </div>
                                    </div>
                                    <div
                                        class="w-1/3 rounded-md bg-indigo-50 p-2 text-center"
                                    >
                                        <div class="text-sm font-semibold">
                                            {{ submittedCount }}
                                        </div>
                                        <div
                                            class="text-xs text-muted-foreground"
                                        >
                                            Submitted
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="rounded-xl border bg-white p-4 shadow-sm">
                            <h3 class="text-sm font-medium">Filters</h3>
                            <div class="mt-3 flex flex-col gap-2">
                                <select
                                    v-model="filterStatus"
                                    class="rounded-md border px-3 py-2 text-sm"
                                >
                                    <option value="all">All statuses</option>
                                    <option value="in-progress">
                                        In progress
                                    </option>
                                    <option value="not-started">
                                        Not started
                                    </option>
                                    <option value="submitted">Submitted</option>
                                    <option value="overdue">Overdue</option>
                                </select>
                                <button
                                    @click="
                                        selectedClassId = null;
                                        filterStatus = 'all';
                                        query = '';
                                    "
                                    class="text-left text-sm text-muted-foreground"
                                >
                                    Reset filters
                                </button>
                            </div>
                        </div>
                    </div>
                </section>

                <main class="space-y-6 lg:col-span-3">
                    <div
                        class="sticky top-[calc(var(--header-h)+0.75rem)] z-30 flex items-center justify-between rounded-xl border bg-white p-4 shadow-sm"
                    >
                        <div class="flex items-center gap-6">
                            <div class="flex items-center gap-3">
                                <svg class="h-12 w-12" viewBox="0 0 36 36">
                                    <circle
                                        cx="18"
                                        cy="18"
                                        r="16"
                                        fill="#eef2ff"
                                    />
                                    <text
                                        x="18"
                                        y="22"
                                        text-anchor="middle"
                                        font-size="10"
                                        fill="#4f46e5"
                                    >
                                        🎓
                                    </text>
                                </svg>
                                <div>
                                    <div class="text-sm text-muted-foreground">
                                        Assignments Summary
                                    </div>
                                    <div class="text-xl font-semibold">
                                        {{ inProgressCount }} in progress •
                                        {{ overdueCount }} overdue
                                    </div>
                                </div>
                            </div>
                            <div class="hidden h-10 border-l sm:block"></div>
                            <div
                                class="hidden items-center gap-4 text-sm text-muted-foreground md:flex"
                            >
                                <div>
                                    Next due:
                                    <span class="font-medium">{{
                                        (() => {
                                            const next =
                                                studentAssignments.value
                                                    ?.slice()
                                                    .sort(
                                                        (a, b) =>
                                                            new Date(
                                                                a.due || 0,
                                                            ).getTime() -
                                                            new Date(
                                                                b.due || 0,
                                                            ).getTime(),
                                                    )[0];
                                            return next && next.due
                                                ? new Date(
                                                      next.due,
                                                  ).toLocaleDateString()
                                                : '—';
                                        })()
                                    }}</span>
                                </div>
                                <div>|</div>
                                <div>
                                    Classes:
                                    <span class="font-medium">{{
                                        studentClasses?.length
                                    }}</span>
                                </div>
                            </div>
                        </div>

                        <div class="flex items-center gap-4">
                            <button
                                @click="$emit && $emit('create-assignment')"
                                class="bg-primary-600 rounded-md px-3 py-2 text-sm text-white"
                            >
                                New Assignment
                            </button>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                        <div
                            v-for="a in filteredAssignments"
                            :key="a.id"
                            class="relative rounded-xl border bg-white p-4 shadow-sm transition hover:shadow-md"
                        >
                            <div class="flex items-start justify-between gap-4">
                                <div class="flex min-w-0 items-start gap-3">
                                    <div class="flex flex-col items-center">
                                        <svg
                                            class="h-14 w-14"
                                            viewBox="0 0 40 40"
                                        >
                                            <circle
                                                cx="20"
                                                cy="20"
                                                r="18"
                                                stroke="#e6e7ee"
                                                stroke-width="4"
                                                fill="none"
                                            />
                                            <circle
                                                cx="20"
                                                cy="20"
                                                r="18"
                                                stroke="#6366f1"
                                                stroke-width="4"
                                                fill="none"
                                                stroke-dasharray="24 113"
                                                :stroke-dasharray="
                                                    ringStroke(a.progress)
                                                "
                                                stroke-linecap="round"
                                                transform="rotate(-90 20 20)"
                                            />
                                            <text
                                                x="20"
                                                y="23"
                                                text-anchor="middle"
                                                font-size="8"
                                                fill="#111827"
                                            >
                                                {{ a.progress }}%
                                            </text>
                                        </svg>
                                    </div>

                                    <div class="min-w-0">
                                        <div class="flex items-center gap-2">
                                            <h4
                                                class="truncate text-sm font-semibold"
                                            >
                                                {{
                                                    a.title ??
                                                    `Assignment ${a.id}`
                                                }}
                                            </h4>
                                        </div>
                                        <div
                                            class="text-xs text-muted-foreground"
                                        >
                                            Due:
                                            <span
                                                :class="
                                                    daysFromNow(a.due) < 0
                                                        ? 'text-rose-600'
                                                        : ''
                                                "
                                                >{{
                                                    a.due
                                                        ? new Date(
                                                              a.due,
                                                          ).toLocaleDateString()
                                                        : '—'
                                                }}</span
                                            >
                                        </div>
                                        <div class="mt-2 text-xs">
                                            <span
                                                class="inline-block rounded-full px-2 py-1 text-xs"
                                                :class="{
                                                    'bg-emerald-50 text-emerald-700':
                                                        a.status ===
                                                        'submitted',
                                                    'bg-amber-50 text-amber-700':
                                                        a.status === 'overdue',
                                                    'bg-indigo-50 text-indigo-700':
                                                        a.status ===
                                                        'in-progress',
                                                    'bg-gray-100 text-gray-700':
                                                        a.status ===
                                                        'not-started',
                                                }"
                                                >{{
                                                    (
                                                        a.status ??
                                                        'not-started'
                                                    ).replace('-', ' ')
                                                }}</span
                                            >
                                        </div>
                                    </div>
                                </div>

                                <div
                                    class="flex shrink-0 flex-col items-end gap-2"
                                ></div>
                            </div>

                            <div class="mt-4 flex justify-end gap-2">
                                <button
                                    @click="openAssignment(a)"
                                    class="cursor-pointer rounded-md border px-3 py-1 text-sm"
                                >
                                    Open
                                </button>
                                <button
                                    v-if="a.status !== 'submitted'"
                                    @click.prevent="startAssignment(a)"
                                    class="cursor-pointer rounded-md bg-emerald-600 px-3 py-1 text-sm text-white"
                                >
                                    Start
                                </button>
                            </div>
                        </div>
                    </div>

                    <div
                        v-if="filteredAssignments.length === 0"
                        class="rounded-xl border bg-white p-6 text-center"
                    >
                        <p class="text-sm font-medium">
                            No assignments match your filters.
                        </p>
                        <p class="mt-2 text-xs text-muted-foreground">
                            Try resetting filters or check your classes.
                        </p>
                    </div>
                </main>
            </div>

            <!-- Drawer for assignment details & submission -->
            <transition name="fade">
                <div
                    v-if="selectedAssignment"
                    class="fixed inset-0 z-50 flex items-end justify-center md:items-center"
                >
                    <div
                        class="absolute inset-0 bg-black/40"
                        @click="closeDrawer"
                    ></div>

                    <div
                        class="relative z-10 w-full max-w-3xl rounded-t-lg bg-white p-6 shadow-lg md:rounded-lg"
                    >
                        <div class="flex items-start justify-between">
                            <div>
                                <h3 class="text-lg font-medium">
                                    {{
                                        selectedAssignment.title ??
                                        `Assignment ${selectedAssignment.id}`
                                    }}
                                </h3>
                                <p class="text-xs text-muted-foreground">
                                    Class: {{ selectedAssignment.className }}
                                </p>
                            </div>
                            <button
                                type="button"
                                @click="closeDrawer"
                                class="text-muted-foreground"
                            >
                                Close
                            </button>
                        </div>

                        <div class="mt-4 grid gap-3">
                            <div>
                                <h4 class="text-sm font-medium">Submission</h4>
                                <p class="text-xs text-muted-foreground">
                                    Upload your files below. Allowed: pdf, docx,
                                    images. Max total: 50MB
                                </p>
                            </div>

                            <div>
                                <input
                                    ref="fileInputRef"
                                    type="file"
                                    multiple
                                    @change="onFilesSelected"
                                    class="mt-1 w-full text-sm"
                                />
                                <p
                                    v-if="uploadErrors.files"
                                    class="mt-1 text-xs text-rose-600"
                                >
                                    {{ uploadErrors.files }}
                                </p>
                            </div>

                            <div v-if="uploading" class="mt-2">
                                <div
                                    class="relative h-2 overflow-hidden rounded bg-gray-200"
                                >
                                    <div
                                        class="absolute top-0 left-0 h-full bg-blue-600"
                                        :style="{ width: uploadProgress + '%' }"
                                    ></div>
                                </div>
                                <div class="mt-1 text-xs text-muted-foreground">
                                    {{ uploadProgress }}%
                                </div>
                            </div>

                            <div class="mt-4 flex justify-end gap-2">
                                <button
                                    type="button"
                                    @click="closeDrawer"
                                    class="rounded-md border px-3 py-2"
                                >
                                    Cancel
                                </button>
                                <button
                                    type="button"
                                    :disabled="uploading"
                                    @click="
                                        createSubmission(selectedAssignment.id)
                                    "
                                    class="rounded-md bg-black px-3 py-2 text-white"
                                >
                                    {{
                                        uploading
                                            ? 'Uploading…'
                                            : 'Upload & Submit'
                                    }}
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </transition>

            <!-- local toasts -->
            <div class="fixed right-4 bottom-4 z-50 flex flex-col gap-2">
                <div
                    v-for="t in toasts"
                    :key="t.id"
                    class="rounded-md bg-black/90 px-3 py-2 text-xs text-white"
                >
                    {{ t.msg }}
                </div>
            </div>
        </div>
    </div>
</template>

<style scoped>
.text-muted-foreground {
    color: #6b7280;
}
.bg-surface-50 {
    background-color: #f8fafc;
}
.bg-primary-50 {
    background-color: rgba(99, 102, 241, 0.06);
}
.bg-primary-600 {
    background-color: #4f46e5;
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
