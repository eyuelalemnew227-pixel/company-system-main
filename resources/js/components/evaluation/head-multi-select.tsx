import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { useMemo, useState } from 'react';

export type HeadOption = {
    id: number;
    title: string;
    unit?: { name: string };
};

export default function HeadMultiSelect({
    heads,
    selectedIds,
    onChange,
    searchPlaceholder,
}: {
    heads: HeadOption[];
    selectedIds: number[];
    onChange: (ids: number[]) => void;
    searchPlaceholder: string;
}) {
    const [search, setSearch] = useState('');
    const visibleHeads = useMemo(() => {
        const needle = search.trim().toLowerCase();
        return heads
            .filter((head) => {
                if (!needle) return true;
                return `${head.title} ${head.unit?.name ?? ''}`.toLowerCase().includes(needle);
            })
            .sort((a, b) => `${a.title} ${a.unit?.name ?? ''}`.localeCompare(`${b.title} ${b.unit?.name ?? ''}`, undefined, { sensitivity: 'base' }));
    }, [heads, search]);

    function toggle(id: number, checked: boolean) {
        onChange(checked ? [...selectedIds, id] : selectedIds.filter((selectedId) => selectedId !== id));
    }

    return (
        <div className="space-y-2">
            <Input value={search} onChange={(e) => setSearch(e.target.value)} placeholder={searchPlaceholder} />
            <div className="max-h-72 overflow-y-auto rounded-md border">
                {visibleHeads.map((head) => {
                    const checked = selectedIds.includes(head.id);
                    return (
                        <label
                            key={head.id}
                            className={`flex cursor-pointer items-start gap-2 px-3 py-2 text-sm hover:bg-muted ${checked ? 'bg-muted font-medium' : ''}`}
                        >
                            <Checkbox
                                checked={checked}
                                onCheckedChange={(value) => toggle(head.id, value === true)}
                                className="mt-0.5"
                            />
                            <span>
                                {head.title}
                                {head.unit?.name ? ` · ${head.unit.name}` : ''}
                            </span>
                        </label>
                    );
                })}
                {visibleHeads.length === 0 && (
                    <p className="px-3 py-2 text-sm text-muted-foreground">No department head found.</p>
                )}
            </div>
            <p className="text-xs text-muted-foreground">{selectedIds.length} selected</p>
        </div>
    );
}
