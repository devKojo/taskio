<script setup lang="ts">
import { Inertia } from '@inertiajs/inertia';
import AppLayout from '@/layouts/AppLayout.vue';
import { index } from '@/routes/users';
import { type BreadcrumbItem } from '@/types';
import { Head } from '@inertiajs/vue3';
import { ref, computed, toRaw, watch } from 'vue';
import type { PropType } from 'vue';
import axios from 'axios';
import { exportCSV } from '@/lib/common.utils';
import { toast } from 'vue3-toastify';
import Spinner from '@/components/ui/spinner/Spinner.vue';
import { showBlockingSpinner } from '@/pages/custom/utils';
import { ClassIType } from '@/pages/custom/Classes.vue';

export interface AssignmentDocumentIType {
    id: string;
    title: string;
    description: string | null;
    file_url: string;
    // optional extras that may exist on server object:
    created_at?: string;
    status?: string;
    class_group?: { id: string; name: string; code?: string } | null;
    publisher?: { id: string; name: string } | null;
    notification_sent?: number;
}

// incoming props
const props = defineProps({
    assignments: {
        type: Array as PropType<AssignmentDocumentIType[]>,
        default: () => [],
    },
    classes: { type: Array as PropType<ClassIType[]>, default: () => [] },
});

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Students', href: index().url },
];

// local reactive data
const assignments = ref<AssignmentDocumentIType[]>(
    toRaw(props?.assignments) || [],
);
const classList = ref<ClassIType[]>(toRaw(props.classes) || []);

// -------- Document listing state (OneDrive-like) ----------
const viewMode = ref<'grid' | 'list'>('grid'); // grid or list
const selectedDocs = ref<string[]>([]);
const docQuery = ref('');
const docStatusFilter = ref<'All' | string>('All'); // allow custom statuses from server
const docClassFilter = ref<'All' | string>('All'); // allow filtering by class id
const docSortBy = ref<'newest' | 'oldest' | 'title-asc' | 'title-desc'>(
    'newest',
);

const showPreview = ref(false);
const previewUrl = ref<string | null>(null);
const previewTitle = ref<string | null>(null);
const lastPreviewObjectUrl = ref<string | null>(null);

// keep a reactive set for faster checks
const selectedSet = computed(() => new Set(selectedDocs.value));

const previewType = ref<
    'pdf' | 'image' | 'html' | 'office' | 'iframe' | 'unknown' | null
>(null);
const docxHtml = ref<string | null>(null);

// handy derived list of classes from assignments for filter dropdown
const docClassOptions = computed(() => {
    const map = new Map<string, { id: string; name: string }>();
    assignments.value.forEach((d) => {
        const cg = (d as any).class_group || (d as any).class || null;
        if (cg && cg.id) {
            if (!map.has(cg.id))
                map.set(cg.id, {
                    id: cg.id,
                    name: cg.name ?? cg.code ?? 'Class',
                });
        }
    });
    return Array.from(map.values());
});

const S3_BASE_URL = 'https://taskio-store.s3.eu-north-1.amazonaws.com/';
function normalizeJoin(base: string, path: string) {
    return base.replace(/\/+$/, '') + '/' + path.replace(/^\/+/, '');
}

const filteredDocs = computed(() => {
    let list = [...assignments.value];

    // status filter (compare normalized lower-case strings)
    if (docStatusFilter.value !== 'All') {
        const desired = (docStatusFilter.value ?? '').toLowerCase();
        list = list.filter(
            (d) => (d.document?.status ?? '').toLowerCase() === desired,
        );
    }

    // class filter (match class_group.id)
    if (docClassFilter.value !== 'All') {
        list = list.filter((d) => {
            const cg = (d as any).class_group || (d as any).class || null;
            return cg && cg.id === docClassFilter.value;
        });
    }

    // query search (title, filename, class, publisher, id)
    if (docQuery.value && docQuery.value.trim().length) {
        const q = docQuery.value.trim().toLowerCase();
        list = list.filter((d) => {
            const fileUrl = d.document.file_url ?? '';
            const cg = (d as any).class_group || (d as any).class || null;
            const publisher = (d as any).publisher || null;
            return [
                d.document.title ?? '',
                fileUrl,
                cg ? (cg.name ?? '') : '',
                publisher ? (publisher.name ?? '') : '',
                d.document.id ?? '',
            ]
                .join(' ')
                .toLowerCase()
                .includes(q);
        });
    }

    // sorting
    switch (docSortBy.value) {
        case 'newest':
            list.sort((a, b) =>
                (b.document.created_at ?? '').localeCompare(
                    a.document.created_at ?? '',
                ),
            );
            break;
        case 'oldest':
            list.sort((a, b) =>
                (a.document.created_at ?? '').localeCompare(
                    b.document.created_at ?? '',
                ),
            );
            break;
        case 'title-asc':
            list.sort((a, b) =>
                (a.document.title ?? '').localeCompare(b.document.title ?? ''),
            );
            break;
        case 'title-desc':
            list.sort((a, b) =>
                (b.document.title ?? '').localeCompare(a.document.title ?? ''),
            );
            break;
    }

    return toRaw(list);
});

// selection helpers
// function toggleSelect(docId: string) {
//     const idx = selectedDocs.value.indexOf(docId);
//     if (idx === -1) selectedDocs.value.push(docId);
//     else selectedDocs.value.splice(idx, 1);
// }

function selectAllVisible() {
    selectedDocs.value = filteredDocs.value.map((d) => d.id);
}

function clearSelection() {
    selectedDocs.value = [];
}

// function isSelected(id: string) {
//     return selectedSet.value.has(id);
// }

async function openPreview(doc: AssignmentDocumentIType) {
    const rawUrl = doc.file_url ?? '';
    const url = normalizeJoin(S3_BASE_URL, rawUrl);
    previewTitle.value = doc.title ?? rawUrl.split('/').pop() ?? 'Document';

    // clear previous state
    previewUrl.value = null;
    docxHtml.value = null;
    previewType.value = null;

    // revoke any previous object URL
    if (lastPreviewObjectUrl.value) {
        try {
            URL.revokeObjectURL(lastPreviewObjectUrl.value);
        } catch (e) {}
        lastPreviewObjectUrl.value = null;
    }

    if (!url) {
        toast.error('No file URL available to preview');
        return;
    }

    // Helper to infer extension
    const ext = (rawUrl.split('.').pop() || '').toLowerCase();

    try {
        // Fetch arraybuffer so we can create blob URLs or convert docx to html
        const resp = await axios.get(url, { responseType: 'arraybuffer' });
        const headers = resp.headers || {};
        const contentType = (
            headers['content-type'] ||
            headers['Content-Type'] ||
            ''
        ).toLowerCase();

        // PDF
        if (contentType.includes('pdf') || ext === 'pdf') {
            const blob = new Blob([resp.data], { type: 'application/pdf' });
            const objectUrl = URL.createObjectURL(blob);
            lastPreviewObjectUrl.value = objectUrl;
            previewUrl.value = objectUrl;
            previewType.value = 'pdf';
            showPreview.value = true;
            return;
        }

        // Image
        if (
            contentType.startsWith('image/') ||
            ['png', 'jpg', 'jpeg', 'gif', 'bmp', 'webp'].includes(ext)
        ) {
            const blob = new Blob([resp.data], {
                type: contentType || 'image/*',
            });
            const objectUrl = URL.createObjectURL(blob);
            lastPreviewObjectUrl.value = objectUrl;
            previewUrl.value = objectUrl;
            previewType.value = 'image';
            showPreview.value = true;
            return;
        }

        // DOCX: try to convert to HTML in-browser using mammoth
        if (
            ext === 'docx' ||
            contentType.includes('officedocument.wordprocessingml.document')
        ) {
            try {
                // try both possible packages for bundlers:
                let mammoth: any;
                try {
                    mammoth =
                        (await import('mammoth')).default ??
                        (await import('mammoth'));
                } catch (e) {
                    mammoth =
                        (await import('mammoth/mammoth.browser')).default ??
                        (await import('mammoth/mammoth.browser'));
                }

                // convert ArrayBuffer -> HTML
                const arrayBuffer = resp.data;
                const result = await mammoth.convertToHtml({ arrayBuffer });
                let html = result?.value ?? '<div>No preview available</div>';

                // sanitize if dompurify is available (recommended)
                try {
                    const DOMPurify =
                        (await import('dompurify')).default ??
                        (await import('dompurify'));
                    html = DOMPurify.sanitize(html);
                } catch (e) {
                    // dompurify not present — proceed without sanitizing (consider installing in prod)
                }

                docxHtml.value = html;
                previewType.value = 'html';
                showPreview.value = true;
                return;
            } catch (mErr) {
                // conversion failed - fallback to office viewer if possible
                // (Office viewer requires a public URL reachable by Microsoft servers)
                const officeViewer = `https://view.officeapps.live.com/op/embed.aspx?src=${encodeURIComponent(url)}`;
                previewUrl.value = officeViewer;
                previewType.value = 'office';
                showPreview.value = true;
                return;
            }
        }

        // Other office files (pptx,xlsx,doc): try Office viewer fallback
        if (['doc', 'ppt', 'pptx', 'xls', 'xlsx'].includes(ext)) {
            const officeViewer = `https://view.officeapps.live.com/op/embed.aspx?src=${encodeURIComponent(url)}`;
            previewUrl.value = officeViewer;
            previewType.value = 'office';
            showPreview.value = true;
            return;
        }

        // Generic fallback: blob->objectURL and display in iframe
        {
            const blob = new Blob([resp.data], {
                type: contentType || 'application/octet-stream',
            });
            const objectUrl = URL.createObjectURL(blob);
            lastPreviewObjectUrl.value = objectUrl;
            previewUrl.value = objectUrl;
            previewType.value = 'iframe';
            showPreview.value = true;
            return;
        }
    } catch (err: any) {
        // If fetching fails (e.g., CORS), fall back to opening remote URL in new tab but also try to show it in iframe
        // Show preview using remote URL (may not embed due to CORS/headers) and notify user
        previewUrl.value = url;
        previewType.value = 'iframe';
        showPreview.value = true;
        toast.info(
            'Preview may be limited due to CORS. Opening remote resource — use "Open in new tab" if it does not render.',
        );
        return;
    }
}

function closePreview() {
    showPreview.value = false;
    previewUrl.value = null;
    previewTitle.value = null;
    docxHtml.value = null;
    previewType.value = null;
    if (lastPreviewObjectUrl.value) {
        try {
            URL.revokeObjectURL(lastPreviewObjectUrl.value);
        } catch (e) {}
        lastPreviewObjectUrl.value = null;
    }
}

// parse filename from Content-Disposition (if available)
function filenameFromContentDisposition(header: string | null | undefined) {
    if (!header) return null;
    const match = /filename\*?=(?:UTF-8'')?["']?([^;"']+)/i.exec(header);
    if (match && match[1]) return decodeURIComponent(match[1]);
    return null;
}

function ensureFilenameHasExt(preferred: string, fallbackName: string) {
    // if preferred already has an extension, return it; otherwise append extension from fallbackName (if any)
    if (/\.[A-Za-z0-9]+$/.test(preferred)) return preferred;
    const fallbackExtMatch = /\.([A-Za-z0-9]+)$/.exec(fallbackName);
    if (fallbackExtMatch && fallbackExtMatch[1])
        return `${preferred}.${fallbackExtMatch[1]}`;
    return preferred;
}

async function downloadDocument(doc: AssignmentDocumentIType) {
    if (!doc) return;
    const rawUrl = doc.file_url ?? '';
    const url = normalizeJoin(S3_BASE_URL, rawUrl);
    if (!url) {
        toast.error('No file URL available');
        return;
    }

    try {
        // Request the exact resource as a blob. Axios with responseType 'blob' returns a Blob object.
        const resp = await axios.get(url, { responseType: 'blob' });

        // resp.data is usually a Blob already. Use it directly to preserve bytes + mime type.
        const blob =
            resp.data instanceof Blob
                ? resp.data
                : new Blob([resp.data], {
                      type:
                          resp.headers?.['content-type'] ??
                          'application/octet-stream',
                  });

        // Try to get filename from Content-Disposition header first
        const contentDisposition =
            (resp.headers &&
                (resp.headers['content-disposition'] ||
                    resp.headers['Content-Disposition'])) ??
            null;
        const nameFromHeader =
            filenameFromContentDisposition(contentDisposition);

        // fallback file name from URL path
        const fallbackName = decodeURIComponent(
            rawUrl.split('/').pop() || 'file',
        );

        // prefer header filename, otherwise use doc.title but keep extension from fallback
        const suggested =
            nameFromHeader ??
            (doc.title
                ? ensureFilenameHasExt(doc.title, fallbackName)
                : fallbackName);

        // Create an object URL for the blob and trigger download
        const objectUrl = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = objectUrl;
        a.download = suggested;
        a.style.display = 'none';
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);

        // revoke after a short delay to ensure download has started
        setTimeout(() => {
            try {
                URL.revokeObjectURL(objectUrl);
            } catch (e) {
                /* ignore */
            }
        }, 10_000);

        toast.success('Download started');
    } catch (err: any) {
        // If blob fetch fails (CORS, signed URL expired, etc.) open remote URL as fallback
        try {
            window.open(url, '_blank');
            toast.info(
                'Opened file in a new tab. If download did not start, save it from the new tab.',
            );
        } catch (e) {
            toast.error(err?.message ?? 'Download failed');
        }
    }
}

// delete single document
async function deleteDocument(doc: AssignmentDocumentIType) {
    if (!confirm(`Delete "${doc.title ?? doc.file_url}"? This cannot be undone.`)) return;

    try {
        showBlockingSpinner(spinner);

        // Perform delete using Inertia
        await Inertia.delete(`/assignments/docs/${doc.id}`);

        // Remove from local list
        const idx = assignments.value.findIndex(x => x.id === doc.id);
        if (idx !== -1) assignments.value.splice(idx, 1);

        // Also remove from selection
        const sIdx = selectedDocs.value.indexOf(doc.id);
        if (sIdx !== -1) selectedDocs.value.splice(sIdx, 1);

        toast.success('Document deleted');

        // Optionally reload the page or refresh the list via Inertia
        // Inertia.reload();
    } catch (err: any) {
        toast.error(err?.response?.data?.message ?? err?.message ?? 'Delete failed');
    } finally {
        // if (spinner?.value && (spinner.value as any).hide) {
        //     try {
        //         (spinner.value as any).hide();
        //     } catch (e) {}
        // }
        Inertia.reload();
    }
}


// bulk delete
// async function bulkDelete() {
//     if (!selectedDocs.value.length) {
//         toast.info('No documents selected');
//         return;
//     }
//     if (!confirm(`Delete ${selectedDocs.value.length} documents? This cannot be undone.`)) return;
//     try {
//         showBlockingSpinner(spinner);
//         // call API - assume server accepts array of ids
//         await axios.post(`/assignments/docs/bulk-delete`, { ids: selectedDocs.value });
//         // remove locally
//         assignments.value = assignments.value.filter(d => !selectedDocs.value.includes(d.id));
//         clearSelection();
//         toast.success('Documents deleted');
//     } catch (err: any) {
//         toast.error(err?.response?.data?.message ?? err?.message ?? 'Bulk delete failed');
//     } finally {
//         if (spinner?.value && (spinner.value as any).hide) {
//             try { (spinner.value as any).hide(); } catch(e) {}
//         }
//     }
// }

// UI state (some names already in your file; keep them so rest of page still works)
const spinner = ref<typeof Spinner | null>(null);

// ** NEW: Create Assignment modal state **
const showCreateAssignment = ref(false);
const assignmentFile = ref<File | null>(null);
const assignmentTitle = ref<string>('');
const assignmentDescription = ref<string | null>(null);
const assignmentDueDate = ref<string | null>(null); // ISO date string
const assignmentMaxSubmissions = ref<number | null>(null);
const assignmentClassId = ref<string>(''); // selected class id
const assignmentStudentId = ref<string | null>(null);
const assignmentUploading = ref(false);
const assignmentProgress = ref(0);
const assignmentErrors = ref<Record<string, string>>({});

// file input ref so we can clear it when closing
const fileInputRef = ref<HTMLInputElement | null>(null);

// CSV export payload preserved from your original file
const CSVPayload = {
    filename: 'students.csv',
    headers: [
        'ID',
        'Name',
        'Email',
        'Class',
        'Status',
        'Enrolled',
        'LastActive',
    ],
    columns: [
        'id',
        'name',
        'email',
        'class',
        'status',
        'created_at',
        'updated_at',
    ],
};

function openCreateAssignment() {
    // default selected class to first in list (if any)
    assignmentClassId.value = classList.value?.length
        ? (classList.value[0].id ?? '')
        : '';
    assignmentFile.value = null;
    assignmentTitle.value = '';
    assignmentDescription.value = '';
    assignmentDueDate.value = null;
    assignmentMaxSubmissions.value = null;
    assignmentStudentId.value = null;
    assignmentErrors.value = {};
    assignmentProgress.value = 0;
    assignmentUploading.value = false;
    showCreateAssignment.value = true;

    // clear file input value if present
    if (fileInputRef.value) {
        try {
            fileInputRef.value.value = '';
        } catch (e) {}
    }
}

function closeCreateAssignment() {
    showCreateAssignment.value = false;
    assignmentFile.value = null;
    assignmentTitle.value = '';
    assignmentDescription.value = null;
    assignmentDueDate.value = null;
    assignmentMaxSubmissions.value = null;
    assignmentStudentId.value = null;
    assignmentErrors.value = {};
    assignmentProgress.value = 0;
    assignmentUploading.value = false;

    // clear file input DOM element
    if (fileInputRef.value) {
        try {
            fileInputRef.value.value = '';
        } catch (e) {}
    }
}

// handle file input change
function onAssignmentFileChange(e: Event) {
    const input = e.target as HTMLInputElement;
    if (!input || !input.files || !input.files.length) {
        assignmentFile.value = null;
        return;
    }
    assignmentFile.value = input.files[0];
}

// basic client-side validation
function validateAssignment() {
    const errs: Record<string, string> = {};
    if (!assignmentClassId.value) errs.class = 'Please select a class.';
    if (!assignmentFile.value)
        errs.file = 'Please choose a document to upload.';
    // optional file size/type checks
    const maxBytes = 15 * 1024 * 1024; // 15MB
    if (assignmentFile.value && assignmentFile.value.size > maxBytes)
        errs.file = `File is too large (max ${Math.round(maxBytes / 1024 / 1024)} MB).`;
    assignmentErrors.value = errs;
    return Object.keys(errs).length === 0;
}

async function submitAssignment() {
    if (!validateAssignment()) {
        toast.error('Please fix errors before uploading.');
        return;
    }
    if (!assignmentFile.value) return;

    assignmentUploading.value = true;
    assignmentProgress.value = 0;
    showBlockingSpinner(spinner);
    assignmentErrors.value = {};

    try {
        // 1) Request presigned PUT URL from the backend
        const presignPayload = {
            filename: assignmentFile.value.name,
            content_type:
                assignmentFile.value.type || 'application/octet-stream',
            expires_in: 900, // optional; seconds
        };

        const presignResp = await axios.post(
            '/assignments/docs/presign',
            presignPayload,
        );
        const presignData = presignResp.data?.data ?? presignResp.data;
        if (!presignData || !presignData.url || !presignData.key) {
            throw new Error('Invalid presign response from server');
        }

        const { url: presignedUrl, key } = presignData;

        // Helper: upload file to the presigned URL with XHR to track progress
        const uploadToS3 = (uploadUrl: string, file: File) =>
            new Promise<void>((resolve, reject) => {
                const xhr = new XMLHttpRequest();
                xhr.open('PUT', uploadUrl, true);

                if (file.type) {
                    xhr.setRequestHeader('Content-Type', file.type);
                }

                xhr.upload.onprogress = (ev: ProgressEvent) => {
                    if (ev.lengthComputable) {
                        assignmentProgress.value = Math.round(
                            (ev.loaded / ev.total) * 100,
                        );
                    }
                };

                xhr.onload = () => {
                    if (xhr.status >= 200 && xhr.status < 300) {
                        assignmentProgress.value = 100;
                        resolve();
                    } else {
                        reject(
                            new Error(
                                `S3 upload failed with status ${xhr.status}`,
                            ),
                        );
                    }
                };

                xhr.onerror = () =>
                    reject(new Error('S3 upload failed (network error)'));
                xhr.onabort = () => reject(new Error('S3 upload aborted'));

                xhr.send(file);
            });

        // 2) Upload file directly to S3 (presigned URL)
        await uploadToS3(presignedUrl, assignmentFile.value);

        // 3) Tell backend to complete and persist the assignment document
        const completePayload = new FormData();
        completePayload.append('key', key);
        if (assignmentTitle.value)
            completePayload.append('title', assignmentTitle.value);
        if (assignmentDescription.value)
            completePayload.append('description', assignmentDescription.value);
        if (assignmentDueDate.value)
            completePayload.append('due_date', assignmentDueDate.value);
        if (
            assignmentMaxSubmissions.value !== null &&
            assignmentMaxSubmissions.value !== undefined
        )
            completePayload.append(
                'max_submissions',
                String(assignmentMaxSubmissions.value),
            );
        if (assignmentStudentId.value)
            completePayload.append('student_id', assignmentStudentId.value);

        if (assignmentClassId.value)
            completePayload.append('allocate_to[]', assignmentClassId.value);

        const completeResp = await axios.post(
            '/assignments/docs/complete',
            completePayload,
            {
                headers: { 'Content-Type': 'multipart/form-data' },
            },
        );

        // push new document locally if server returned it (helps UX)
        const newDoc = completeResp.data?.data ?? completeResp.data;
        if (newDoc && newDoc.id) {
            // normalize shape
            assignments.value.unshift({
                id: newDoc.id,
                title: newDoc.title ?? assignmentFile.value.name,
                description: newDoc.description ?? null,
                file_url: newDoc.file_url ?? newDoc.key ?? newDoc.url ?? '',
                created_at:
                    newDoc.created_at ??
                    newDoc.updated_at ??
                    new Date().toISOString(),
                status: newDoc.status ?? 'draft',
                class_group: newDoc.class_group ?? null,
                publisher: newDoc.publisher ?? null,
            });
        } else {
            // fallback reload to ensure server state
            Inertia.reload();
        }

        // Close modal and show success toast
        toast.success('Assignment uploaded successfully');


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
            assignmentErrors.value = srvErrors;
        }
    } finally {
        closeCreateAssignment();
        assignmentUploading.value = false;
        Inertia.reload();
        // if (spinner?.value && (spinner.value as any).hide) {
        //         try {
        //             (spinner.value as any).hide();
        //         } catch (e) {
        //             /* ignore */
        //         }
        // }
    }
}

// If props.assignments updates from parent, update our local copy
watch(
    () => props.assignments,
    (v) => {
        assignments.value = toRaw(v ?? []);
    },
);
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
                    <h1 class="text-2xl font-semibold">Assignment Documents</h1>
                    <p class="mt-1 text-sm text-muted-foreground">
                        Manage assignment documents: upload, preview, download
                        and assign to classes.
                    </p>
                </div>

                <div class="flex gap-3">
                    <button
                        @click="exportCSV(filteredDocs, CSVPayload)"
                        class="inline-flex cursor-pointer items-center gap-2 rounded-lg border px-3 py-2 text-sm shadow-sm"
                        :disabled="filteredDocs.length === 0"
                        title="Export current view to CSV"
                    >
                        Export
                    </button>

                    <button
                        @click="openCreateAssignment"
                        class="inline-flex cursor-pointer items-center gap-2 rounded-lg border px-3 py-2 text-sm shadow-sm"
                        title="Create assignment"
                    >
                        Create Assignment
                    </button>
                </div>
            </div>

            <section class="rounded-md border bg-white p-4">
                <div
                    class="mb-3 flex flex-col gap-3 md:flex-row md:items-center md:justify-between"
                >
                    <div class="flex items-center gap-3">
                        <div class="relative">
                            <input
                                v-model="docQuery"
                                type="search"
                                placeholder="Search documents"
                                class="w-64 rounded-md border px-3 py-2 text-sm"
                                aria-label="Search documents"
                            />
                        </div>

                        <select
                            v-model="docStatusFilter"
                            class="rounded-md border px-3 py-2 text-sm"
                            aria-label="Filter by status"
                        >
                            <option value="All">All status</option>
                            <option value="draft">Draft</option>
                            <option value="published">Published</option>
                        </select>

                        <select
                            v-model="docClassFilter"
                            class="rounded-md border px-3 py-2 text-sm"
                            aria-label="Filter by class"
                        >
                            <option value="All">All classes</option>
                            <option
                                v-for="c in docClassOptions"
                                :key="c.id"
                                :value="c.id"
                            >
                                {{ c.name }}
                            </option>
                        </select>

                        <select
                            v-model="docSortBy"
                            class="rounded-md border px-3 py-2 text-sm"
                            aria-label="Sort documents"
                        >
                            <option value="newest">Newest</option>
                            <option value="oldest">Oldest</option>
                            <option value="title-asc">Title A→Z</option>
                            <option value="title-desc">Title Z→A</option>
                        </select>
                    </div>

                    <div class="flex items-center gap-2">
                        <div class="mr-2 text-sm text-muted-foreground">
                            {{ filteredDocs.length }} documents
                        </div>

                        <button
                            @click="viewMode = 'grid'"
                            :class="[
                                'rounded px-2 py-1',
                                viewMode === 'grid' ? 'bg-gray-100' : '',
                            ]"
                            title="Grid view"
                        >
                            Grid
                        </button>
                        <button
                            @click="viewMode = 'list'"
                            :class="[
                                'rounded px-2 py-1',
                                viewMode === 'list' ? 'bg-gray-100' : '',
                            ]"
                            title="List view"
                        >
                            List
                        </button>

                        <button
                            @click="selectAllVisible"
                            class="rounded border px-3 py-1 text-sm"
                        >
                            Select all
                        </button>
                        <button
                            @click="clearSelection"
                            class="rounded border px-3 py-1 text-sm"
                        >
                            Clear
                        </button>

                        <!--                        <div class="ml-2">-->
                        <!--                            <button @click="bulkDelete" class="px-3 py-1 rounded bg-rose-600 text-white text-sm" :disabled="selectedDocs.length === 0">Delete ({{ selectedDocs.length }})</button>-->
                        <!--                        </div>-->
                    </div>
                </div>

                <!-- Grid view -->
                <div
                    v-if="viewMode === 'grid'"
                    class="grid grid-cols-1 gap-4 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4"
                >
                    <div
                        v-for="doc in filteredDocs"
                        :key="doc.id"
                        class="flex flex-col gap-2 rounded-md border p-3 hover:shadow"
                    >
                        <div class="flex items-start justify-between">
                            <div>
                                <!--                                <input type="checkbox" :checked="isSelected(doc.document.id)" @change="toggleSelect(doc.document.id)" aria-label="Select document" />-->
                            </div>
                            <div class="text-xs text-muted-foreground">
                                {{
                                    doc.created_at
                                        ? new Date(
                                              doc.created_at,
                                          ).toLocaleDateString()
                                        : ''
                                }}
                            </div>
                        </div>

                        <div class="flex-1">
                            <div class="truncate text-sm font-medium">
                                {{
                                    doc.document.title ??
                                    doc.document.file_url?.split('/').pop()
                                }}
                            </div>
                            <div
                                class="mt-1 truncate text-xs text-muted-foreground"
                            >
                                {{ doc.document.description ?? '' }}
                            </div>
                        </div>

                        <div class="mt-3 flex items-center justify-between">
                            <div class="text-xs text-muted-foreground">
                                {{ doc.class_group?.name ?? '' }}
                            </div>
                            <div class="flex items-center gap-2">
                                <button
                                    @click="openPreview(doc?.document)"
                                    class="cursor-pointer rounded border px-2 py-1 text-sm"
                                >
                                    Preview
                                </button>
                                <button
                                    v-if="doc.document.file_url"
                                    @click="downloadDocument(doc?.document)"
                                    class="cursor-pointer rounded border px-2 py-1 text-sm"
                                >
                                    Download
                                </button>
                                <button
                                    @click="deleteDocument(doc?.document)"
                                    class="cursor-pointer rounded border px-2 py-1 text-sm text-rose-600"
                                >
                                    Delete
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- List view -->
                <div v-else class="mt-2 overflow-auto">
                    <table class="w-full table-auto border-collapse">
                        <thead>
                            <tr
                                class="border-b text-left text-xs text-muted-foreground"
                            >
                                <th class="py-2 pl-2">
                                    <!--                                <input type="checkbox" @change="($event) => $event.target.checked ? selectAllVisible() : clearSelection()" aria-label="Select all visible" />-->
                                </th>
                                <th class="py-2">Title</th>
                                <th class="py-2">Class</th>
                                <th class="py-2">Uploaded</th>
                                <th class="py-2">Status</th>
                                <th class="py-2 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="doc in filteredDocs"
                                :key="doc.id"
                                class="border-b hover:bg-gray-50"
                            >
                                <!--                            <td class="py-2 pl-2">-->
                                <!--                                <input type="checkbox" :checked="isSelected(doc.id)" @change="toggleSelect(doc.id)" aria-label="Select document row" />-->
                                <!--                            </td>-->
                                <td class="py-2">
                                    <div class="font-medium">
                                        {{
                                            doc.document.title ??
                                            doc.file_url?.split('/').pop() ??
                                            '-'
                                        }}
                                    </div>
                                    <div class="text-xs text-muted-foreground">
                                        {{ doc.document.description ?? '-' }}
                                    </div>
                                </td>
                                <td class="py-2">
                                    {{ doc.class_group?.name ?? '-' }}
                                </td>
                                <td class="py-2">
                                    {{
                                        doc.created_at
                                            ? new Date(
                                                  doc.created_at,
                                              ).toLocaleString()
                                            : '-'
                                    }}
                                </td>
                                <td class="py-2">
                                    {{ doc.document.status ?? '-' }}
                                </td>
                                <td class="py-2 text-right">
                                    <div class="inline-flex items-center gap-2">
                                        <button
                                            @click="openPreview(doc.document)"
                                            class="cursor-pointer rounded border px-2 py-1 text-sm"
                                        >
                                            Preview
                                        </button>
                                        <button
                                            @click="
                                                downloadDocument(doc.document)
                                            "
                                            class="cursor-pointer rounded border px-2 py-1 text-sm"
                                            :disabled="!doc.file_url"
                                        >
                                            Download
                                        </button>
                                        <button
                                            @click="deleteDocument(document)"
                                            class="cursor-pointer rounded border px-2 py-1 text-sm text-rose-600"
                                        >
                                            Delete
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="filteredDocs.length === 0">
                                <td
                                    colspan="6"
                                    class="py-6 text-center text-sm text-muted-foreground"
                                >
                                    No documents found
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <!-- rest of page / existing content -->
            <!-- Create Assignment Modal (keeps the same markup from your original file) -->
            <transition name="fade">
                <div
                    v-if="showCreateAssignment"
                    class="fixed inset-0 z-50 flex items-center justify-center"
                >
                    <div
                        class="absolute inset-0 bg-black/40"
                        @click="closeCreateAssignment"
                    ></div>

                    <div
                        class="relative z-10 w-full max-w-xl rounded-lg bg-white p-6 shadow-lg"
                    >
                        <div class="flex items-start justify-between">
                            <div>
                                <h3 class="text-lg font-medium">
                                    Create Assignment
                                </h3>
                                <p class="text-xs text-muted-foreground">
                                    Upload a document and assign it to a class
                                    (and optionally to a student).
                                </p>
                            </div>
                            <button
                                type="button"
                                @click="closeCreateAssignment"
                                class="text-muted-foreground"
                            >
                                Close
                            </button>
                        </div>

                        <form
                            @submit.prevent="submitAssignment"
                            class="mt-4 grid gap-3"
                        >
                            <div>
                                <label
                                    class="block text-xs font-medium text-muted-foreground"
                                    >Title</label
                                >
                                <input
                                    v-model="assignmentTitle"
                                    placeholder="Assignment title (optional)"
                                    class="mt-1 w-full rounded-md border px-3 py-2 text-sm"
                                />
                            </div>

                            <div>
                                <label
                                    class="block text-xs font-medium text-muted-foreground"
                                    >Description</label
                                >
                                <textarea
                                    v-model="assignmentDescription"
                                    rows="3"
                                    placeholder="Optional description"
                                    class="mt-1 w-full rounded-md border px-3 py-2 text-sm"
                                ></textarea>
                            </div>

                            <div>
                                <label
                                    class="block text-xs font-medium text-muted-foreground"
                                    >Class
                                    <span class="text-rose-600">*</span></label
                                >
                                <select
                                    v-model="assignmentClassId"
                                    class="mt-1 w-full rounded-md border px-3 py-2 text-sm"
                                    required
                                >
                                    <option value="" disabled>
                                        Select class
                                    </option>
                                    <option
                                        v-for="c in classList"
                                        :key="c.id"
                                        :value="c.id"
                                    >
                                        {{
                                            c.code
                                                ? `${c.code} — ${c.name}`
                                                : c.name
                                        }}
                                    </option>
                                </select>
                                <p
                                    v-if="assignmentErrors.class"
                                    class="mt-1 text-xs text-rose-600"
                                >
                                    {{ assignmentErrors.class }}
                                </p>
                            </div>

                            <div class="grid grid-cols-2 gap-3">
                                <div>
                                    <label
                                        class="block text-xs font-medium text-muted-foreground"
                                        >Due date</label
                                    >
                                    <input
                                        v-model="assignmentDueDate"
                                        type="date"
                                        class="mt-1 w-full rounded-md border px-3 py-2 text-sm"
                                    />
                                </div>

                                <div>
                                    <label
                                        class="block text-xs font-medium text-muted-foreground"
                                        >Max submissions</label
                                    >
                                    <input
                                        v-model.number="
                                            assignmentMaxSubmissions
                                        "
                                        type="number"
                                        min="1"
                                        placeholder="e.g. 1"
                                        class="mt-1 w-full rounded-md border px-3 py-2 text-sm"
                                    />
                                </div>
                            </div>

                            <div>
                                <label
                                    class="block text-xs font-medium text-muted-foreground"
                                    >Document
                                    <span class="text-rose-600">*</span></label
                                >
                                <input
                                    ref="fileInputRef"
                                    type="file"
                                    @change="onAssignmentFileChange"
                                    class="mt-1 w-full text-sm"
                                />
                                <p
                                    v-if="assignmentErrors.file"
                                    class="mt-1 text-xs text-rose-600"
                                >
                                    {{ assignmentErrors.file }}
                                </p>
                                <p
                                    v-else
                                    class="mt-1 text-xs text-muted-foreground"
                                >
                                    Allowed: pdf, doc, docx, png, jpg. Max: 15MB
                                </p>
                            </div>

                            <div v-if="assignmentUploading" class="mt-2">
                                <div
                                    class="relative h-2 overflow-hidden rounded bg-gray-200"
                                >
                                    <div
                                        class="absolute top-0 left-0 h-full bg-blue-600"
                                        :style="{
                                            width: assignmentProgress + '%',
                                        }"
                                    ></div>
                                </div>
                                <div class="mt-1 text-xs text-muted-foreground">
                                    {{ assignmentProgress }}%
                                </div>
                            </div>

                            <div class="mt-4 flex justify-end gap-2">
                                <button
                                    type="button"
                                    @click="closeCreateAssignment"
                                    class="rounded-md border px-3 py-2"
                                >
                                    Cancel
                                </button>
                                <button
                                    type="submit"
                                    :disabled="assignmentUploading"
                                    class="rounded-md bg-black px-3 py-2 text-white"
                                >
                                    {{
                                        assignmentUploading
                                            ? 'Uploading…'
                                            : 'Upload & Assign'
                                    }}
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </transition>

            <!-- Preview modal -->
            <transition name="fade">
                <div
                    v-if="showPreview"
                    class="fixed inset-0 z-50 flex items-center justify-center"
                >
                    <div
                        class="absolute inset-0 bg-black/40"
                        @click="closePreview"
                    ></div>

                    <div
                        class="relative z-10 h-[80vh] w-full max-w-4xl overflow-hidden rounded-lg bg-white p-4 shadow-lg"
                    >
                        <div class="mb-2 flex items-center justify-between">
                            <div>
                                <h3 class="font-medium">{{ previewTitle }}</h3>
                            </div>
                            <div class="flex items-center gap-2">
                                <button
                                    v-if="previewUrl"
                                    @click="
                                        previewUrl &&
                                        window.open(previewUrl, '_blank')
                                    "
                                    class="rounded border px-3 py-1 text-sm"
                                >
                                    Open in new tab
                                </button>
                                <button
                                    @click="closePreview"
                                    class="rounded border px-3 py-1 text-sm"
                                >
                                    Close
                                </button>
                            </div>
                        </div>

                        <div class="h-full">
                            <!-- PDF & generic iframe view -->
                            <iframe
                                v-if="
                                    previewType === 'pdf' ||
                                    previewType === 'iframe' ||
                                    previewType === 'office'
                                "
                                :src="previewUrl"
                                class="h-full w-full border"
                                frameborder="0"
                            ></iframe>

                            <!-- Image view -->
                            <div
                                v-else-if="previewType === 'image'"
                                class="flex h-full w-full items-center justify-center overflow-auto"
                            >
                                <img
                                    :src="previewUrl"
                                    alt="Preview image"
                                    class="max-h-full max-w-full"
                                />
                            </div>

                            <!-- DOCX converted HTML -->
                            <div
                                v-else-if="previewType === 'html'"
                                class="prose h-full max-w-full overflow-auto p-2"
                            >
                                <div v-html="docxHtml"></div>
                            </div>

                            <!-- nothing available -->
                            <div
                                v-else
                                class="flex h-full items-center justify-center text-muted-foreground"
                            >
                                No preview available
                            </div>
                        </div>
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
.fade-enter-active,
.fade-leave-active {
    transition: opacity 0.18s ease;
}
.fade-enter-from,
.fade-leave-to {
    opacity: 0;
}
</style>
