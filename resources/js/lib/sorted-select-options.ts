export function sortedSelectOptions(
    items: Array<{ id: string | number; name: string }>,
): Array<{ id: string | number; name: string }> {
    return [...items].sort((a, b) => a.name.localeCompare(b.name, undefined, { sensitivity: 'base' }));
}
