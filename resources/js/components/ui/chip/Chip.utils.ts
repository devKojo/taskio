export type Enrolment = {
    id?: string;
    class_group?: { [k: string]: any } | null;
    classGroup?: { [k: string]: any } | null;
    [k: string]: any;
};

export type ChipItem = { id: string | number; title: string };

export const formatEnrolmentsForChips = (
    enrolments: Enrolment[] = [],
    opts?: {
        limit?: number;
        titleFallbackFields?: string[];
    }
): { visible: ChipItem[]; overflowCount: number; all: ChipItem[] } => {
    const { limit = 0, titleFallbackFields = ['name', 'title', 'code'] } = opts ?? {};

    const map = new Map<string | number, ChipItem>();

    for (const e of enrolments) {
        const cg = (e as any)?.class_group ?? (e as any)?.classGroup ?? null;
        if (!cg) continue;

        const id = cg.id ?? cg.class_id ?? null;
        if (!id) continue;

        let title: string | null = null;
        for (const f of titleFallbackFields) {
            const v = cg[f];
            if (typeof v === 'string' && v.trim() !== '') {
                title = v.trim();
                break;
            }
        }
        if (!title) title = String(id);

        if (!map.has(id)) {
            map.set(id, { id, title });
        }
    }

    const all = Array.from(map.values());
    if (!limit || limit <= 0) {
        return { visible: all, overflowCount: 0, all };
    }

    const visible = all.slice(0, limit);
    const overflowCount = Math.max(0, all.length - limit);
    return { visible, overflowCount, all };
}
