import React, { useState, useMemo } from 'react';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, router, Link } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Tabs, TabsList, TabsTrigger, TabsContent } from '@/components/ui/tabs';
import {
    ShoppingBag,
    Users,
    Building2,
    TrendingUp,
    Search,
    Download,
    FilterX,
    CheckCircle2,
    AlertCircle,
    Calendar,
    ExternalLink,
    BarChart3,
    FileText,
    ArrowUpRight,
    ArrowDownRight,
    Activity,
    Plus,
    Minus,
    ChevronsDownUp,
    ChevronsUpDown,
    FileSpreadsheet,
} from 'lucide-react';
import {
    BarChart,
    Bar,
    XAxis,
    YAxis,
    CartesianGrid,
    Tooltip,
    ResponsiveContainer,
    LabelList,
    Cell,
} from 'recharts';

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Dashboard',
        href: '/dashboard',
    },
    {
        title: 'Reports',
        href: '/reports/employee-evaluations',
    },
    {
        title: 'Shoppers Summary',
        href: '/reports/shoppers-summary',
    },
];

interface BadResponseItem {
    question_id: number;
    question: string;
    answer: string;
}

interface ShopperRow {
    id: number;
    date: string;
    raw_date: string;
    branch_id: number | null;
    branch_name: string;
    waiter_id: number | null;
    waiter_name: string;
    waiter_code: string | null;
    manager_name: string;
    inspector_name: string;
    bad_responses: BadResponseItem[];
    score: number | null;
    earned_points: number | null;
    total_points: number | null;
}

interface TopMissedQuestion {
    question: string;
    count: number;
    percentage: number;
}

interface BranchManagerVisitItem {
    manager_name: string;
    visits: number;
    avg_score: number | null;
    prev_score?: number | null;
    change?: number | null;
    last_visit?: string | null;
}

interface BranchVisitItem {
    branch_name: string;
    branch_id: number | null;
    visits: number;
    avg_score: number | null;
    prev_score?: number | null;
    change?: number | null;
    last_visit?: string | null;
    managers?: BranchManagerVisitItem[];
}

interface DailyTrendBranchItem {
    branch_name: string;
    waiter_name?: string | null;
    score: number | null;
}

interface DailyTrendItem {
    date: string;
    label: string;
    visits: number;
    avg_score: number | null;
    branches?: DailyTrendBranchItem[];
}

interface ShoppersSummaryProps {
    rows: ShopperRow[];
    metrics: {
        total_submissions: number;
        avg_score: number | null;
        unique_branches: number;
        unique_waiters: number;
    };
    topMissedQuestions: TopMissedQuestion[];
    topAnsweredQuestions?: TopMissedQuestion[];
    allServiceQuestions?: string[];
    branchVisits?: BranchVisitItem[];
    topBranches?: BranchVisitItem[];
    bottomBranches?: BranchVisitItem[];
    dailyTrend?: DailyTrendItem[];
    prevFiscalMonthName?: string | null;
    filters: {
        branch_id: string;
        search: string;
        start_date: string;
        end_date: string;
    };
    branches: Array<{ id: number; name: string }>;
}

function BranchPerformanceTable({
    branches,
    filters,
    prevFiscalMonthName,
}: {
    branches: BranchVisitItem[];
    filters: { branch_id: string; search: string; start_date: string; end_date: string };
    prevFiscalMonthName?: string | null;
}) {
    const [sortField, setSortField] = useState<'branch_name' | 'manager_count' | 'avg_score' | 'prev_score' | 'change' | 'visits' | 'last_visit'>('visits');
    const [sortDir, setSortDir] = useState<'asc' | 'desc'>('desc');
    const [filterQuery, setFilterQuery] = useState('');
    const [expandedBranches, setExpandedBranches] = useState<Record<string, boolean>>({});

    const sortedBranches = useMemo(() => {
        let list = [...branches];
        if (filterQuery.trim()) {
            const q = filterQuery.toLowerCase().trim();
            list = list.filter(b =>
                b.branch_name.toLowerCase().includes(q) ||
                (b.managers ?? []).some(m => m.manager_name.toLowerCase().includes(q))
            );
        }

        list.sort((a, b) => {
            if (sortField === 'branch_name') {
                const cmp = (a.branch_name || '').localeCompare(b.branch_name || '');
                return sortDir === 'asc' ? cmp : -cmp;
            }
            if (sortField === 'manager_count') {
                const lenA = a.managers?.length ?? 0;
                const lenB = b.managers?.length ?? 0;
                return sortDir === 'asc' ? lenA - lenB : lenB - lenA;
            }

            let valA: any = a[sortField];
            let valB: any = b[sortField];

            if (valA === null || valA === undefined) valA = sortDir === 'asc' ? 999999 : -999999;
            if (valB === null || valB === undefined) valB = sortDir === 'asc' ? 999999 : -999999;

            if (valA < valB) return sortDir === 'asc' ? -1 : 1;
            if (valA > valB) return sortDir === 'asc' ? 1 : -1;
            return 0;
        });

        return list;
    }, [branches, sortField, sortDir, filterQuery]);

    const handleSort = (field: typeof sortField) => {
        if (sortField === field) {
            setSortDir(prev => prev === 'asc' ? 'desc' : 'asc');
        } else {
            setSortField(field);
            setSortDir(field === 'branch_name' ? 'asc' : 'desc');
        }
    };

    const toggleBranch = (branchName: string) => {
        setExpandedBranches(prev => ({
            ...prev,
            [branchName]: !prev[branchName],
        }));
    };

    const expandAllBranches = () => {
        const next: Record<string, boolean> = {};
        sortedBranches.forEach(b => {
            next[b.branch_name] = true;
        });
        setExpandedBranches(next);
    };

    const collapseAllBranches = () => {
        setExpandedBranches({});
    };

    const renderMetricCells = (
        metric: { avg_score: number | null; prev_score?: number | null; change?: number | null; visits: number; last_visit?: string | null },
        isChildRow = false
    ) => {
        const hasScore = metric.avg_score !== null && metric.avg_score !== undefined;
        const hasPrev = metric.prev_score !== null && metric.prev_score !== undefined;
        const changeVal = metric.change !== null && metric.change !== undefined ? metric.change : null;

        return (
            <>
                <TableCell className={`text-right py-2.5 w-14 text-xs ${isChildRow ? 'font-semibold text-foreground/90' : 'font-bold'}`}>
                    {hasScore ? `${metric.avg_score}%` : '—'}
                </TableCell>
                <TableCell className="py-2.5 w-36 sm:w-48 pl-2 pr-4">
                    {hasScore ? (
                        <div className="w-full bg-emerald-100/70 dark:bg-emerald-950/40 rounded-sm h-4 border border-emerald-300 dark:border-emerald-800 p-0.5 overflow-hidden">
                            <div
                                className={`h-full rounded-xs transition-all duration-500 ${isChildRow ? 'bg-gradient-to-r from-emerald-500/80 to-emerald-400/80' : 'bg-gradient-to-r from-emerald-500 to-emerald-400'}`}
                                style={{ width: `${Math.min(100, Math.max(0, metric.avg_score!))}%` }}
                            />
                        </div>
                    ) : (
                        <span className="text-muted-foreground">—</span>
                    )}
                </TableCell>
                <TableCell className="text-center font-medium py-2.5 text-muted-foreground">
                    {hasPrev ? `${metric.prev_score}%` : '—'}
                </TableCell>
                <TableCell className="text-center py-2.5 whitespace-nowrap font-medium">
                    {changeVal !== null ? (
                        changeVal > 0 ? (
                            <span className="inline-flex items-center gap-0.5 font-bold text-emerald-600 dark:text-emerald-400 text-xs">
                                <span>▲</span> {Math.abs(changeVal)}%
                            </span>
                        ) : changeVal < 0 ? (
                            <span className="inline-flex items-center gap-0.5 font-bold text-rose-600 dark:text-rose-400 text-xs">
                                <span>▼</span> {Math.abs(changeVal)}%
                            </span>
                        ) : (
                            <span className="text-muted-foreground font-semibold text-xs">0%</span>
                        )
                    ) : (
                        <span className="text-muted-foreground">—</span>
                    )}
                </TableCell>
                <TableCell className="text-center font-bold py-2.5">
                    <Badge variant={isChildRow ? 'outline' : 'secondary'} className="px-2.5 py-0.5 text-xs font-mono font-semibold">
                        {metric.visits}
                    </Badge>
                </TableCell>
                <TableCell className="text-right py-2.5 font-medium text-xs text-muted-foreground whitespace-nowrap">
                    {metric.last_visit ?? '—'}
                </TableCell>
            </>
        );
    };

    if (branches.length === 0) {
        return (
            <div className="text-center py-10 text-xs text-muted-foreground">
                No branch visit data available for the selected period.
            </div>
        );
    }

    const allExpanded = sortedBranches.length > 0 && sortedBranches.every(b => expandedBranches[b.branch_name]);

    const branchExportUrl = useMemo(() => {
        const params = new URLSearchParams();
        if (filters.branch_id && filters.branch_id !== 'all') {
            params.append('branch_id', filters.branch_id);
        }
        if (filters.search) {
            params.append('search', filters.search);
        }
        params.append('start_date', filters.start_date ?? '');
        params.append('end_date', filters.end_date ?? '');

        if (filterQuery.trim()) {
            params.append('table_search', filterQuery.trim());
        }
        params.append('sort_field', sortField);
        params.append('sort_dir', sortDir);

        const activeExpanded = sortedBranches
            .filter(b => expandedBranches[b.branch_name])
            .map(b => b.branch_name);

        if (allExpanded) {
            params.append('expand_mode', 'all');
        } else if (activeExpanded.length === 0) {
            params.append('expand_mode', 'none');
        } else {
            params.append('expand_mode', 'custom');
            activeExpanded.forEach(name => params.append('expanded_branches[]', name));
        }

        return `/reports/shoppers-summary/export-branches?${params.toString()}`;
    }, [filters, filterQuery, sortField, sortDir, expandedBranches, sortedBranches, allExpanded]);

    return (
        <div className="space-y-3">
            <div className="px-4 sm:px-0 flex flex-wrap items-center justify-between gap-3">
                <div className="flex items-center gap-3 flex-1 min-w-[200px]">
                    {branches.length > 6 && (
                        <div className="relative max-w-xs w-full">
                            <Search className="absolute left-2.5 top-2.5 h-3.5 w-3.5 text-muted-foreground" />
                            <Input
                                placeholder="Filter branch or manager..."
                                value={filterQuery}
                                onChange={e => setFilterQuery(e.target.value)}
                                className="pl-8 h-8 text-xs"
                            />
                        </div>
                    )}
                    <span className="text-xs text-muted-foreground whitespace-nowrap">
                        Showing {sortedBranches.length} of {branches.length} branches
                    </span>
                </div>

                <div className="flex flex-wrap items-center gap-2">
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        onClick={expandAllBranches}
                        disabled={allExpanded}
                        className="h-8 px-2.5 text-xs flex items-center gap-1.5"
                    >
                        <ChevronsDownUp className="h-3.5 w-3.5" />
                        Expand All
                    </Button>
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        onClick={collapseAllBranches}
                        disabled={Object.values(expandedBranches).every(v => !v)}
                        className="h-8 px-2.5 text-xs flex items-center gap-1.5"
                    >
                        <ChevronsUpDown className="h-3.5 w-3.5" />
                        Collapse All
                    </Button>
                    <a href={branchExportUrl} download>
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            className="h-8 px-3 text-xs font-semibold flex items-center gap-1.5 border-emerald-200 hover:bg-emerald-50 text-emerald-700 dark:border-emerald-800 dark:text-emerald-400 dark:hover:bg-emerald-950/50"
                        >
                            <FileSpreadsheet className="h-3.5 w-3.5 text-emerald-600 dark:text-emerald-400" />
                            Export Excel
                        </Button>
                    </a>
                </div>
            </div>

            <div className="overflow-x-auto rounded-md border border-border/50">
                <Table className="text-xs">
                    <TableHeader className="bg-muted/50">
                        <TableRow>
                            <TableHead
                                className="font-bold py-3 cursor-pointer hover:bg-muted/80 select-none"
                                onClick={() => handleSort('branch_name')}
                            >
                                <span className="flex items-center gap-1.5">
                                    Branch
                                    {sortField === 'branch_name' && (
                                        <span>{sortDir === 'asc' ? '↑' : '↓'}</span>
                                    )}
                                </span>
                            </TableHead>
                            <TableHead
                                className="font-bold py-3 cursor-pointer hover:bg-muted/80 select-none"
                                onClick={() => handleSort('manager_count')}
                            >
                                <div className="flex flex-col leading-tight">
                                    <span className="flex items-center gap-1.5">
                                        Branch Manager
                                        {sortField === 'manager_count' && (
                                            <span>{sortDir === 'asc' ? '↑' : '↓'}</span>
                                        )}
                                    </span>
                                    <span className="text-[11px] font-normal text-muted-foreground">
                                        (በዕለቱ የነበረው ኃላፊ ስም)
                                    </span>
                                </div>
                            </TableHead>
                            <TableHead
                                className="font-bold py-3 text-center cursor-pointer hover:bg-muted/80 select-none"
                                colSpan={2}
                                onClick={() => handleSort('avg_score')}
                            >
                                <span className="inline-flex items-center gap-1.5">
                                    % Score
                                    {sortField === 'avg_score' && (
                                        <span>{sortDir === 'asc' ? '↑' : '↓'}</span>
                                    )}
                                </span>
                            </TableHead>
                            <TableHead
                                className="font-bold py-3 text-center whitespace-nowrap cursor-pointer hover:bg-muted/80 select-none"
                                onClick={() => handleSort('prev_score')}
                            >
                                <div className="flex flex-col leading-tight items-center">
                                    <span className="inline-flex items-center gap-1.5">
                                        Previous Month Score
                                        {sortField === 'prev_score' && (
                                            <span>{sortDir === 'asc' ? '↑' : '↓'}</span>
                                        )}
                                    </span>
                                    {prevFiscalMonthName && (
                                        <span className="text-[11px] font-normal text-muted-foreground">
                                            ({prevFiscalMonthName})
                                        </span>
                                    )}
                                </div>
                            </TableHead>
                            <TableHead
                                className="font-bold py-3 text-center whitespace-nowrap cursor-pointer hover:bg-muted/80 select-none"
                                onClick={() => handleSort('change')}
                            >
                                <div className="flex flex-col leading-tight items-center">
                                    <span className="inline-flex items-center gap-1.5">
                                        Change from PM
                                        {sortField === 'change' && (
                                            <span>{sortDir === 'asc' ? '↑' : '↓'}</span>
                                        )}
                                    </span>
                                    {prevFiscalMonthName && (
                                        <span className="text-[11px] font-normal text-muted-foreground">
                                            (vs {prevFiscalMonthName})
                                        </span>
                                    )}
                                </div>
                            </TableHead>
                            <TableHead
                                className="font-bold py-3 text-center cursor-pointer hover:bg-muted/80 select-none"
                                onClick={() => handleSort('visits')}
                            >
                                <span className="inline-flex items-center gap-1.5">
                                    # Visit
                                    {sortField === 'visits' && (
                                        <span>{sortDir === 'asc' ? '↑' : '↓'}</span>
                                    )}
                                </span>
                            </TableHead>
                            <TableHead
                                className="font-bold py-3 text-right whitespace-nowrap cursor-pointer hover:bg-muted/80 select-none"
                                onClick={() => handleSort('last_visit')}
                            >
                                <span className="inline-flex items-center justify-end gap-1.5 w-full">
                                    Last Visit
                                    {sortField === 'last_visit' && (
                                        <span>{sortDir === 'asc' ? '↑' : '↓'}</span>
                                    )}
                                </span>
                            </TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {sortedBranches.length === 0 ? (
                            <TableRow>
                                <TableCell colSpan={8} className="text-center py-6 text-muted-foreground">
                                    No branches or managers match your search filter.
                                </TableCell>
                            </TableRow>
                        ) : (
                            sortedBranches.map((item, idx) => {
                                const managers = item.managers ?? [];
                                const isExpanded = !!expandedBranches[item.branch_name];

                                return (
                                    <React.Fragment key={item.branch_name || idx}>
                                        <TableRow
                                            className="hover:bg-muted/40 cursor-pointer select-none transition-colors"
                                            onClick={() => toggleBranch(item.branch_name)}
                                        >
                                            <TableCell className="font-semibold text-foreground py-2.5 max-w-[220px]">
                                                <div className="flex items-center gap-2">
                                                    <button
                                                        type="button"
                                                        onClick={e => {
                                                            e.stopPropagation();
                                                            toggleBranch(item.branch_name);
                                                        }}
                                                        aria-label={isExpanded ? `Collapse ${item.branch_name}` : `Expand ${item.branch_name}`}
                                                        className="inline-flex items-center justify-center h-5 w-5 rounded border border-border bg-background hover:bg-muted text-foreground shrink-0"
                                                    >
                                                        {isExpanded ? (
                                                            <Minus className="h-3 w-3" />
                                                        ) : (
                                                            <Plus className="h-3 w-3" />
                                                        )}
                                                    </button>
                                                    <span className="truncate" title={item.branch_name}>
                                                        {item.branch_name}
                                                    </span>
                                                </div>
                                            </TableCell>
                                            <TableCell className="py-2.5 text-muted-foreground">
                                                <span className="text-xs italic">
                                                    {managers.length} {managers.length === 1 ? 'manager / shift leader' : 'managers / shift leaders'}
                                                </span>
                                            </TableCell>
                                            {renderMetricCells(item, false)}
                                        </TableRow>

                                        {isExpanded && managers.map((mgr, mIdx) => (
                                            <TableRow key={`${item.branch_name}-mgr-${mIdx}`} className="bg-muted/20 hover:bg-muted/35">
                                                <TableCell className="py-2 pl-8 text-muted-foreground text-xs">
                                                    <span className="inline-flex items-center gap-1.5 text-muted-foreground/70">
                                                        <span>↳</span>
                                                        <span className="truncate max-w-[140px]" title={item.branch_name}>
                                                            {item.branch_name}
                                                        </span>
                                                    </span>
                                                </TableCell>
                                                <TableCell className="py-2 font-semibold text-foreground">
                                                    <div className="flex items-center gap-1.5">
                                                        <Users className="h-3.5 w-3.5 text-amber-600 dark:text-amber-400 shrink-0" />
                                                        <span>{mgr.manager_name}</span>
                                                    </div>
                                                </TableCell>
                                                {renderMetricCells(mgr, true)}
                                            </TableRow>
                                        ))}
                                    </React.Fragment>
                                );
                            })
                        )}
                    </TableBody>
                </Table>
            </div>
        </div>
    );
}

interface QuestionStandardsCardProps {
    title: string;
    description: string;
    badgeLabel: string;
    badgeClassName: string;
    rankBadgeClassName: string;
    barTrackClassName: string;
    barFillClassName: string;
    icon: React.ReactNode;
    items: TopMissedQuestion[];
    emptyMessage: string;
}

function QuestionStandardsCard({
    title,
    description,
    badgeLabel,
    badgeClassName,
    rankBadgeClassName,
    barTrackClassName,
    barFillClassName,
    icon,
    items,
    emptyMessage,
}: QuestionStandardsCardProps) {
    return (
        <Card className="shadow-sm flex flex-col">
            <CardHeader className="pb-2">
                <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                    <div>
                        <CardTitle className="text-base font-bold flex items-center gap-2">
                            {icon}
                            {title}
                        </CardTitle>
                        <CardDescription className="text-xs">
                            {description}
                        </CardDescription>
                    </div>
                    <Badge variant="secondary" className={`${badgeClassName} text-xs font-semibold self-start sm:self-auto shrink-0`}>
                        {badgeLabel}
                    </Badge>
                </div>
            </CardHeader>
            <CardContent className="pt-2 px-0 sm:px-6 flex-1">
                {items.length === 0 ? (
                    <div className="text-center py-10 text-xs text-muted-foreground">
                        {emptyMessage}
                    </div>
                ) : (
                    <div className="overflow-x-auto rounded-md border border-border/50">
                        <Table className="text-xs sm:text-sm">
                            <TableBody>
                                {items.map((item, idx) => (
                                    <TableRow key={idx} className="hover:bg-muted/30">
                                        <TableCell className="font-medium text-foreground py-3 min-w-[180px]">
                                            <div className="flex items-start gap-2.5">
                                                <span className={`flex-shrink-0 flex items-center justify-center h-5 w-5 rounded-full text-xs font-bold font-mono ${rankBadgeClassName}`}>
                                                    {idx + 1}
                                                </span>
                                                <span className="font-semibold text-foreground leading-snug">
                                                    {item.question}
                                                </span>
                                            </div>
                                        </TableCell>
                                        <TableCell className="py-3 w-24 xl:w-32 shrink-0">
                                            <div className={`w-full rounded-sm h-5 border p-0.5 overflow-hidden shadow-xs ${barTrackClassName}`}>
                                                <div
                                                    className={`h-full rounded-xs transition-all duration-500 relative flex items-center justify-end pr-1.5 ${barFillClassName}`}
                                                    style={{ width: `${Math.min(100, Math.max(0, item.percentage))}%` }}
                                                >
                                                    {item.percentage >= 30 && (
                                                        <span className="text-[10px] font-bold text-white drop-shadow-xs font-mono">
                                                            {item.percentage}%
                                                        </span>
                                                    )}
                                                </div>
                                            </div>
                                        </TableCell>
                                        <TableCell className="py-3 font-mono font-bold text-foreground whitespace-nowrap w-28 xl:w-36 text-right">
                                            {item.percentage}% <span className="font-normal text-muted-foreground text-xs font-sans">({item.count} {item.count === 1 ? 'Visit' : 'Visits'})</span>
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </div>
                )}
            </CardContent>
        </Card>
    );
}

export default function ShoppersSummary({
    rows = [],
    metrics = { total_submissions: 0, avg_score: null, unique_branches: 0, unique_waiters: 0 },
    topMissedQuestions = [],
    topAnsweredQuestions = [],
    allServiceQuestions = [],
    branchVisits = [],
    topBranches = [],
    bottomBranches = [],
    dailyTrend = [],
    prevFiscalMonthName = null,
    filters,
    branches = [],
}: ShoppersSummaryProps) {
    const [activeTab, setActiveTab] = useState<'analytics' | 'report'>('analytics');
    const [trendChartMode, setTrendChartMode] = useState<'branches' | 'daily'>('branches');
    const [searchTerm, setSearchTerm] = useState(filters.search || '');
    const [selectedBranch, setSelectedBranch] = useState(filters.branch_id || 'all');
    const [startDate, setStartDate] = useState(filters.start_date || '');
    const [endDate, setEndDate] = useState(filters.end_date || '');

    // Sync state if filters prop changes from navigation (or refresh stale HMR props)
    React.useEffect(() => {
        const rawFilters = filters as Record<string, unknown>;
        if ('fiscal_year_id' in rawFilters || 'fiscal_month_id' in rawFilters) {
            router.get('/reports/shoppers-summary', {}, { replace: true });
            return;
        }
        setSelectedBranch(filters.branch_id || 'all');
        setSearchTerm(filters.search || '');
        setStartDate(filters.start_date || '');
        setEndDate(filters.end_date || '');
    }, [filters]);

    const applyFilters = (newFilters: Record<string, string | undefined>) => {
        const merged: Record<string, string> = {
            branch_id: selectedBranch,
            search: searchTerm,
            start_date: startDate,
            end_date: endDate,
        };

        Object.entries(newFilters).forEach(([k, v]) => {
            if (v !== undefined) {
                merged[k] = v;
            }
        });

        const cleaned: Record<string, string> = {
            start_date: merged.start_date ?? '',
            end_date: merged.end_date ?? '',
        };
        if (merged.branch_id && merged.branch_id !== 'all') {
            cleaned.branch_id = merged.branch_id;
        }
        if (merged.search) {
            cleaned.search = merged.search;
        }

        router.get('/reports/shoppers-summary', cleaned, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    const handleSearchSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        applyFilters({ search: searchTerm, start_date: startDate, end_date: endDate });
    };

    const handleReset = () => {
        setSearchTerm('');
        setSelectedBranch('all');
        router.get('/reports/shoppers-summary', {}, { replace: true });
    };

    const exportUrl = useMemo(() => {
        const params = new URLSearchParams();
        if (selectedBranch && selectedBranch !== 'all') params.append('branch_id', selectedBranch);
        if (searchTerm) params.append('search', searchTerm);
        params.append('start_date', startDate);
        params.append('end_date', endDate);
        return `/reports/shoppers-summary/export?${params.toString()}`;
    }, [selectedBranch, searchTerm, startDate, endDate]);

    // 1. Daily Inspection Trend (active days with at least 1 inspection, up to 30 bars)
    const computedDailyTrend = useMemo(() => {
        if (rows.length === 0) {
            return [];
        }

        if (dailyTrend && dailyTrend.length > 0) {
            return dailyTrend.slice(-30);
        }

        const formatYmdLabel = (ymd: string) => {
            const [y, m, d] = ymd.split('-').map(Number);
            if (!y || !m || !d) return ymd;
            return new Date(y, m - 1, d).toLocaleDateString('en-US', { month: 'short', day: 'numeric' });
        };

        const map: Record<string, {
            date: string;
            label: string;
            visits: number;
            scores: number[];
            branches: DailyTrendBranchItem[];
        }> = {};

        rows.forEach(r => {
            const dateKey = r.date ? r.date.slice(0, 10) : '';
            if (!dateKey || dateKey.length !== 10) return;
            if (!map[dateKey]) {
                map[dateKey] = { date: dateKey, label: formatYmdLabel(dateKey), visits: 0, scores: [], branches: [] };
            }
            map[dateKey].visits++;
            if (r.score !== null) {
                map[dateKey].scores.push(r.score);
            }
            map[dateKey].branches.push({
                branch_name: r.branch_name && r.branch_name !== '—' ? r.branch_name : 'Unknown Branch',
                waiter_name: r.waiter_name && r.waiter_name !== '—' ? r.waiter_name : null,
                score: r.score,
            });
        });

        const list = Object.values(map).sort((a, b) => a.date.localeCompare(b.date));
        return list.slice(-30).map(item => ({
            date: item.date,
            label: item.label,
            visits: item.visits,
            avg_score: item.scores.length > 0 ? Math.round((item.scores.reduce((a, b) => a + b, 0) / item.scores.length) * 10) / 10 : null,
            branches: item.branches,
        }));
    }, [rows, dailyTrend]);

    // 2. Top 5 Missed Questions
    const computedTopMissed = useMemo(() => {
        if (rows.length === 0) {
            return [];
        }

        const counter: Record<string, number> = {};
        rows.forEach(r => {
            r.bad_responses.forEach(b => {
                if (b.question) {
                    counter[b.question] = (counter[b.question] || 0) + 1;
                }
            });
        });

        const total = rows.length;
        const sorted = Object.entries(counter)
            .map(([question, count]) => ({
                question,
                count,
                percentage: total > 0 ? Math.round((count / total) * 1000) / 10 : 0,
            }))
            .sort((a, b) => b.count - a.count || a.question.localeCompare(b.question))
            .slice(0, 5);

        return sorted;
    }, [rows]);

    const displayTopMissed = computedTopMissed.length > 0 ? computedTopMissed : topMissedQuestions;

    // 3. Visited Branches Performance (with per-branch Manager / Shift Leader breakdown)
    const branchVisitStats = useMemo(() => {
        const prevScoresMap: Record<string, number | null> = {};
        const prevManagerScoresMap: Record<string, Record<string, number | null>> = {};

        branchVisits.forEach(bv => {
            if (bv.branch_name) {
                prevScoresMap[bv.branch_name] = bv.prev_score ?? null;
                prevManagerScoresMap[bv.branch_name] = {};
                (bv.managers ?? []).forEach(m => {
                    prevManagerScoresMap[bv.branch_name][m.manager_name] = m.prev_score ?? null;
                });
            }
        });

        const map: Record<string, {
            branch_name: string;
            branch_id: number | null;
            visits: number;
            scores: number[];
            last_visit: string | null;
            last_visit_time: number;
            managers: Record<string, {
                manager_name: string;
                visits: number;
                scores: number[];
                last_visit: string | null;
                last_visit_time: number;
            }>;
        }> = {};

        rows.forEach(r => {
            if (!r.branch_name || r.branch_name === '—') return;
            if (!map[r.branch_name]) {
                map[r.branch_name] = {
                    branch_name: r.branch_name,
                    branch_id: r.branch_id,
                    visits: 0,
                    scores: [],
                    last_visit: null,
                    last_visit_time: 0,
                    managers: {},
                };
            }
            map[r.branch_name].visits++;
            if (r.score !== null) {
                map[r.branch_name].scores.push(r.score);
            }

            const mName = r.manager_name && r.manager_name.trim() ? r.manager_name.trim() : '—';
            if (!map[r.branch_name].managers[mName]) {
                map[r.branch_name].managers[mName] = {
                    manager_name: mName,
                    visits: 0,
                    scores: [],
                    last_visit: null,
                    last_visit_time: 0,
                };
            }
            map[r.branch_name].managers[mName].visits++;
            if (r.score !== null) {
                map[r.branch_name].managers[mName].scores.push(r.score);
            }

            const raw = r.raw_date ? new Date(r.raw_date) : new Date(r.date);
            if (!isNaN(raw.getTime())) {
                const formatted = raw.toLocaleDateString('en-US', { month: 'short', day: '2-digit' }).replace(' ', '-');
                if (raw.getTime() > map[r.branch_name].last_visit_time) {
                    map[r.branch_name].last_visit = formatted;
                    map[r.branch_name].last_visit_time = raw.getTime();
                }
                if (raw.getTime() > map[r.branch_name].managers[mName].last_visit_time) {
                    map[r.branch_name].managers[mName].last_visit = formatted;
                    map[r.branch_name].managers[mName].last_visit_time = raw.getTime();
                }
            }
        });

        const list: BranchVisitItem[] = Object.values(map).map(item => {
            const currentAvg = item.scores.length > 0 ? Math.round((item.scores.reduce((a, b) => a + b, 0) / item.scores.length) * 10) / 10 : null;
            const prev = prevScoresMap[item.branch_name] ?? null;
            const change = (currentAvg !== null && prev !== null) ? Math.round((currentAvg - prev) * 10) / 10 : null;

            const managersList: BranchManagerVisitItem[] = Object.values(item.managers).map(mItem => {
                const mAvg = mItem.scores.length > 0 ? Math.round((mItem.scores.reduce((a, b) => a + b, 0) / mItem.scores.length) * 10) / 10 : null;
                const mPrev = prevManagerScoresMap[item.branch_name]?.[mItem.manager_name] ?? null;
                const mChange = (mAvg !== null && mPrev !== null) ? Math.round((mAvg - mPrev) * 10) / 10 : null;
                return {
                    manager_name: mItem.manager_name,
                    visits: mItem.visits,
                    avg_score: mAvg,
                    prev_score: mPrev,
                    change: mChange,
                    last_visit: mItem.last_visit,
                };
            });

            managersList.sort((a, b) => (b.avg_score ?? -1) - (a.avg_score ?? -1) || b.visits - a.visits || a.manager_name.localeCompare(b.manager_name));

            return {
                branch_name: item.branch_name,
                branch_id: item.branch_id,
                visits: item.visits,
                avg_score: currentAvg,
                prev_score: prev,
                change: change,
                last_visit: item.last_visit,
                managers: managersList,
            };
        });

        list.sort((a, b) => b.visits - a.visits || (b.avg_score ?? 0) - (a.avg_score ?? 0) || a.branch_name.localeCompare(b.branch_name));
        return list;
    }, [rows, branchVisits]);

    const getScoreBadge = (score: number | null) => {
        if (score === null) {
            return <Badge variant="outline" className="text-muted-foreground">—</Badge>;
        }
        if (score >= 85) {
            return (
                <Badge className="bg-emerald-600 hover:bg-emerald-700 text-white font-bold">
                    {score}%
                </Badge>
            );
        }
        if (score >= 70) {
            return (
                <Badge className="bg-amber-600 hover:bg-amber-700 text-white font-bold">
                    {score}%
                </Badge>
            );
        }
        return (
            <Badge className="bg-rose-600 hover:bg-rose-700 text-white font-bold">
                {score}%
            </Badge>
        );
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Shoppers Summary Report" />

            <div className="space-y-6 p-4 md:p-8 max-w-[1600px] mx-auto">
                {/* Header */}
                <div className="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
                    <div>
                        <h1 className="text-2xl md:text-3xl font-extrabold tracking-tight flex items-center gap-2 text-foreground">
                            <ShoppingBag className="h-7 w-7 text-amber-600 dark:text-amber-400" />
                            Shoppers Summary Report
                        </h1>
                        <p className="text-sm text-muted-foreground mt-1">
                            Mystery shopper evaluations, waiter performance, manager on duty, and question-level incorrect response tracking.
                        </p>
                    </div>
                    <div className="flex items-center gap-2">
                        <a href={exportUrl} download>
                            <Button variant="outline" className="flex items-center gap-2 shadow-sm">
                                <Download className="h-4 w-4 text-emerald-600" />
                                Export CSV
                            </Button>
                        </a>
                    </div>
                </div>

                {/* Filters Toolbar (Single Row, Gregorian Date Filter) */}
                <Card className="shadow-sm">
                    <CardContent className="p-4">
                        <form onSubmit={handleSearchSubmit} className="flex flex-col lg:flex-row lg:items-center gap-2.5">
                            {/* Search */}
                            <div className="relative flex-1 min-w-[180px]">
                                <Search className="absolute left-2.5 top-2.5 h-4 w-4 text-muted-foreground" />
                                <Input
                                    placeholder="Search waiter, manager, branch, inspector..."
                                    value={searchTerm}
                                    onChange={e => setSearchTerm(e.target.value)}
                                    className="pl-8 h-9 text-xs"
                                />
                            </div>

                            {/* Branch Filter */}
                            <div className="w-full lg:w-[190px] shrink-0">
                                <Select
                                    value={selectedBranch}
                                    onValueChange={val => {
                                        setSelectedBranch(val);
                                        applyFilters({ branch_id: val });
                                    }}
                                >
                                    <SelectTrigger className="h-9 text-xs">
                                        <SelectValue placeholder="All Branches" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">All Branches</SelectItem>
                                        {branches.map(b => (
                                            <SelectItem key={b.id} value={String(b.id)}>
                                                {b.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>

                            {/* Gregorian Date Range */}
                            <div className="flex items-center gap-2 shrink-0">
                                <span className="text-muted-foreground hidden xl:flex items-center gap-1 text-xs font-medium whitespace-nowrap">
                                    <Calendar className="h-3.5 w-3.5" /> Date:
                                </span>
                                <Input
                                    type="date"
                                    value={startDate}
                                    onChange={e => setStartDate(e.target.value)}
                                    aria-label="Start Date"
                                    title="Start Date (Gregorian)"
                                    className="h-9 w-full sm:w-[138px] text-xs"
                                />
                                <span className="text-muted-foreground text-xs shrink-0">to</span>
                                <Input
                                    type="date"
                                    value={endDate}
                                    onChange={e => setEndDate(e.target.value)}
                                    aria-label="End Date"
                                    title="End Date (Gregorian)"
                                    className="h-9 w-full sm:w-[138px] text-xs"
                                />
                            </div>

                            {/* Actions: Apply & Reset */}
                            <div className="flex items-center gap-2 shrink-0">
                                <Button
                                    type="submit"
                                    size="sm"
                                    variant="secondary"
                                    className="h-9 px-3.5 text-xs font-semibold flex-1 lg:flex-initial"
                                >
                                    Apply
                                </Button>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    onClick={handleReset}
                                    className="h-9 px-3 text-xs flex items-center justify-center gap-1.5 flex-1 lg:flex-initial"
                                    title="Reset all filters"
                                >
                                    <FilterX className="h-3.5 w-3.5" />
                                    Reset
                                </Button>
                            </div>
                        </form>
                    </CardContent>
                </Card>

                {/* KPI Metrics */}
                <div className="grid grid-cols-2 md:grid-cols-4 gap-4">
                    <Card className="shadow-sm border-l-4 border-l-amber-500">
                        <CardHeader className="flex flex-row items-center justify-between pb-2 space-y-0">
                            <CardTitle className="text-xs font-semibold text-muted-foreground uppercase tracking-wider">
                                Total Evaluations
                            </CardTitle>
                            <ShoppingBag className="h-4 w-4 text-amber-500" />
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold">{metrics.total_submissions}</div>
                            <p className="text-xs text-muted-foreground mt-1">Completed shopper visits</p>
                        </CardContent>
                    </Card>

                    <Card className="shadow-sm border-l-4 border-l-emerald-500">
                        <CardHeader className="flex flex-row items-center justify-between pb-2 space-y-0">
                            <CardTitle className="text-xs font-semibold text-muted-foreground uppercase tracking-wider">
                                Average Score
                            </CardTitle>
                            <TrendingUp className="h-4 w-4 text-emerald-500" />
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold text-emerald-600 dark:text-emerald-400">
                                {metrics.avg_score !== null ? `${metrics.avg_score}%` : '—'}
                            </div>
                            <p className="text-xs text-muted-foreground mt-1">Overall shopper quality score</p>
                        </CardContent>
                    </Card>

                    <Card className="shadow-sm border-l-4 border-l-blue-500">
                        <CardHeader className="flex flex-row items-center justify-between pb-2 space-y-0">
                            <CardTitle className="text-xs font-semibold text-muted-foreground uppercase tracking-wider">
                                Branches Evaluated
                            </CardTitle>
                            <Building2 className="h-4 w-4 text-blue-500" />
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold">{metrics.unique_branches}</div>
                            <p className="text-xs text-muted-foreground mt-1">Distinct branches visited</p>
                        </CardContent>
                    </Card>

                    <Card className="shadow-sm border-l-4 border-l-purple-500">
                        <CardHeader className="flex flex-row items-center justify-between pb-2 space-y-0">
                            <CardTitle className="text-xs font-semibold text-muted-foreground uppercase tracking-wider">
                                Waiters Evaluated
                            </CardTitle>
                            <Users className="h-4 w-4 text-purple-500" />
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold">{metrics.unique_waiters}</div>
                            <p className="text-xs text-muted-foreground mt-1">Service staff assessed</p>
                        </CardContent>
                    </Card>
                </div>

                {/* Tabs: Analytics vs Report (Table) */}
                <Tabs value={activeTab} onValueChange={(val: any) => setActiveTab(val)} className="space-y-6">
                    <TabsList className="bg-muted p-1 rounded-lg w-full sm:w-auto grid grid-cols-2 sm:inline-flex">
                        <TabsTrigger value="analytics" className="flex items-center gap-2 px-5 py-2 text-sm font-semibold">
                            <BarChart3 className="h-4 w-4 text-amber-500" />
                            Analytics
                        </TabsTrigger>
                        <TabsTrigger value="report" className="flex items-center gap-2 px-5 py-2 text-sm font-semibold">
                            <FileText className="h-4 w-4 text-blue-500" />
                            Report (Table)
                            <Badge variant="secondary" className="ml-1 text-[11px] px-1.5 py-0 font-mono">
                                {rows.length}
                            </Badge>
                        </TabsTrigger>
                    </TabsList>

                    {/* TAB 1: ANALYTICS */}
                    <TabsContent value="analytics" className="space-y-6">
                        {/* 1. Inspection Charts Toggle: Branches Visited / Daily Inspection Trend */}
                        <Card className="shadow-sm">
                            <CardHeader className="pb-2">
                                <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                                    <div>
                                        <CardTitle className="text-base font-bold flex items-center gap-2">
                                            {trendChartMode === 'branches' ? (
                                                <>
                                                    <Building2 className="h-5 w-5 text-amber-500" />
                                                    Branches Visited
                                                </>
                                            ) : (
                                                <>
                                                    <Activity className="h-5 w-5 text-amber-500" />
                                                    Daily Inspection Trend
                                                </>
                                            )}
                                        </CardTitle>
                                        <CardDescription className="text-xs">
                                            {trendChartMode === 'branches'
                                                ? 'All visited branches and how many times each was inspected'
                                                : 'Mystery shopper inspections conducted per day (daily visits distribution)'}
                                        </CardDescription>
                                    </div>
                                    <div className="flex items-center gap-2 self-start sm:self-auto flex-wrap">
                                        <Badge variant="outline" className="font-mono text-xs">
                                            {trendChartMode === 'branches'
                                                ? `${branchVisitStats.length} ${branchVisitStats.length === 1 ? 'branch' : 'branches'}`
                                                : `${computedDailyTrend.length} active ${computedDailyTrend.length === 1 ? 'day' : 'days'}`}
                                        </Badge>
                                        <div className="inline-flex items-center rounded-md border bg-muted p-0.5">
                                            <button
                                                type="button"
                                                onClick={() => setTrendChartMode('branches')}
                                                className={`px-2.5 py-1 rounded text-xs font-medium transition-colors flex items-center gap-1.5 ${
                                                    trendChartMode === 'branches'
                                                        ? 'bg-background text-foreground shadow-sm'
                                                        : 'text-muted-foreground hover:text-foreground'
                                                }`}
                                            >
                                                <Building2 className="h-3.5 w-3.5" />
                                                Branches Visited
                                            </button>
                                            <button
                                                type="button"
                                                onClick={() => setTrendChartMode('daily')}
                                                className={`px-2.5 py-1 rounded text-xs font-medium transition-colors flex items-center gap-1.5 ${
                                                    trendChartMode === 'daily'
                                                        ? 'bg-background text-foreground shadow-sm'
                                                        : 'text-muted-foreground hover:text-foreground'
                                                }`}
                                            >
                                                <Activity className="h-3.5 w-3.5" />
                                                Daily Trend
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </CardHeader>
                            <CardContent className="pt-2">
                                {trendChartMode === 'branches' ? (
                                    branchVisitStats.length === 0 ? (
                                        <div className="text-center py-10 text-xs text-muted-foreground">
                                            No visited branch data available for the selected filters.
                                        </div>
                                    ) : (
                                        <div className="w-full overflow-x-auto pb-1">
                                            <div
                                                className="h-80"
                                                style={{
                                                    minWidth: branchVisitStats.length > 18 ? `${branchVisitStats.length * 46}px` : '100%',
                                                }}
                                            >
                                                <ResponsiveContainer width="100%" height="100%">
                                                    <BarChart
                                                        data={branchVisitStats}
                                                        margin={{ top: 20, right: 15, left: -10, bottom: 45 }}
                                                    >
                                                        <CartesianGrid strokeDasharray="3 3" vertical={false} opacity={0.25} />
                                                        <XAxis
                                                            dataKey="branch_name"
                                                            tick={{ fontSize: 10, fill: 'currentColor' }}
                                                            interval={0}
                                                            angle={branchVisitStats.length > 6 ? -40 : 0}
                                                            textAnchor={branchVisitStats.length > 6 ? 'end' : 'middle'}
                                                            height={branchVisitStats.length > 6 ? 78 : 28}
                                                        />
                                                        <YAxis
                                                            allowDecimals={false}
                                                            tick={{ fontSize: 11, fill: 'currentColor' }}
                                                        />
                                                        <Tooltip
                                                            content={({ active, payload }) => {
                                                                if (active && payload && payload.length) {
                                                                    const item = payload[0].payload as BranchVisitItem;
                                                                    return (
                                                                        <div className="bg-popover text-popover-foreground border shadow-lg rounded-lg p-3 text-xs space-y-2 min-w-[220px] max-w-[320px] z-50">
                                                                            <div className="flex items-center justify-between gap-3 pb-1.5 border-b border-border/60">
                                                                                <div className="font-bold text-foreground text-sm flex items-center gap-1.5">
                                                                                    <Building2 className="h-4 w-4 text-amber-500 shrink-0" />
                                                                                    <span>{item.branch_name}</span>
                                                                                </div>
                                                                                <Badge variant="secondary" className="font-mono text-[11px] px-1.5 py-0 bg-amber-100 text-amber-800 dark:bg-amber-950/60 dark:text-amber-300 font-semibold shrink-0">
                                                                                    {item.visits} {item.visits === 1 ? 'visit' : 'visits'}
                                                                                </Badge>
                                                                            </div>
                                                                            <div className="flex items-center justify-between gap-3">
                                                                                <span className="text-muted-foreground">Average Score</span>
                                                                                <span
                                                                                    className={`font-mono font-bold ${
                                                                                        item.avg_score !== null
                                                                                            ? item.avg_score >= 80
                                                                                                ? 'text-emerald-600 dark:text-emerald-400'
                                                                                                : item.avg_score >= 60
                                                                                                ? 'text-amber-600 dark:text-amber-400'
                                                                                                : 'text-rose-600 dark:text-rose-400'
                                                                                            : 'text-muted-foreground'
                                                                                    }`}
                                                                                >
                                                                                    {item.avg_score !== null ? `${item.avg_score}%` : '—'}
                                                                                </span>
                                                                            </div>
                                                                            {item.last_visit && item.last_visit !== '—' && (
                                                                                <div className="flex items-center justify-between gap-3">
                                                                                    <span className="text-muted-foreground">Last Visit</span>
                                                                                    <span className="font-mono text-foreground">{item.last_visit}</span>
                                                                                </div>
                                                                            )}
                                                                        </div>
                                                                    );
                                                                }
                                                                return null;
                                                            }}
                                                        />
                                                        <Bar
                                                            dataKey="visits"
                                                            name="Visits"
                                                            fill="#f59e0b"
                                                            radius={[4, 4, 0, 0]}
                                                            maxBarSize={36}
                                                        >
                                                            <LabelList
                                                                dataKey="visits"
                                                                position="top"
                                                                fill="currentColor"
                                                                fontSize={11}
                                                                fontWeight={600}
                                                                formatter={(val: unknown) => (Number(val) > 0 ? String(val) : '')}
                                                            />
                                                        </Bar>
                                                    </BarChart>
                                                </ResponsiveContainer>
                                            </div>
                                        </div>
                                    )
                                ) : computedDailyTrend.length === 0 ? (
                                    <div className="text-center py-10 text-xs text-muted-foreground">
                                        No daily inspection data available for the selected filters.
                                    </div>
                                ) : (
                                    <div className="h-72 w-full">
                                        <ResponsiveContainer width="100%" height="100%">
                                            <BarChart
                                                data={computedDailyTrend}
                                                margin={{ top: 15, right: 15, left: -10, bottom: 20 }}
                                            >
                                                <CartesianGrid strokeDasharray="3 3" vertical={false} opacity={0.25} />
                                                <XAxis
                                                    dataKey="label"
                                                    tick={{ fontSize: 10, fill: 'currentColor' }}
                                                    interval={0}
                                                    angle={computedDailyTrend.length > 12 ? -45 : 0}
                                                    textAnchor={computedDailyTrend.length > 12 ? 'end' : 'middle'}
                                                    height={computedDailyTrend.length > 12 ? 48 : 25}
                                                />
                                                <YAxis
                                                    allowDecimals={false}
                                                    tick={{ fontSize: 11, fill: 'currentColor' }}
                                                />
                                                <Tooltip
                                                    content={({ active, payload }) => {
                                                        if (active && payload && payload.length) {
                                                            const item = payload[0].payload as DailyTrendItem;
                                                            return (
                                                                <div className="bg-popover text-popover-foreground border shadow-lg rounded-lg p-3 text-xs space-y-2 min-w-[240px] max-w-[340px] z-50">
                                                                    <div className="flex items-center justify-between pb-1.5 border-b border-border/60">
                                                                        <div className="font-bold text-foreground text-sm flex items-center gap-1.5">
                                                                            <Calendar className="h-4 w-4 text-amber-500" />
                                                                            {item.label}
                                                                        </div>
                                                                        <Badge variant="secondary" className="font-mono text-[11px] px-1.5 py-0 bg-amber-100 text-amber-800 dark:bg-amber-950/60 dark:text-amber-300 font-semibold">
                                                                            {item.visits} {item.visits === 1 ? 'visit' : 'visits'}
                                                                        </Badge>
                                                                    </div>

                                                                    <div className="space-y-1.5">
                                                                        <div className="text-[11px] font-semibold text-muted-foreground uppercase tracking-wider flex items-center justify-between">
                                                                            <span>Visited Branch</span>
                                                                            <span>Score</span>
                                                                        </div>
                                                                        <div className="space-y-1 max-h-56 overflow-y-auto pr-0.5">
                                                                            {item.branches && item.branches.length > 0 ? (
                                                                                item.branches.map((b, bIdx) => (
                                                                                    <div
                                                                                        key={bIdx}
                                                                                        className="flex items-center justify-between gap-3 py-1 px-1.5 rounded hover:bg-muted/50 transition-colors"
                                                                                    >
                                                                                        <div className="flex items-center gap-1.5 truncate">
                                                                                            <Building2 className="h-3 w-3 text-muted-foreground shrink-0" />
                                                                                            <span
                                                                                                className="font-medium text-foreground truncate"
                                                                                                title={b.waiter_name ? `${b.branch_name} (${b.waiter_name})` : b.branch_name}
                                                                                            >
                                                                                                {b.branch_name}
                                                                                                {b.waiter_name && (
                                                                                                    <span className="text-[11px] text-muted-foreground font-normal ml-1">
                                                                                                        ({b.waiter_name})
                                                                                                    </span>
                                                                                                )}
                                                                                            </span>
                                                                                        </div>
                                                                                        <span
                                                                                            className={`font-mono font-bold shrink-0 text-xs ${
                                                                                                b.score !== null
                                                                                                    ? b.score >= 80
                                                                                                        ? 'text-emerald-600 dark:text-emerald-400'
                                                                                                        : b.score >= 60
                                                                                                        ? 'text-amber-600 dark:text-amber-400'
                                                                                                        : 'text-rose-600 dark:text-rose-400'
                                                                                                    : 'text-muted-foreground'
                                                                                            }`}
                                                                                        >
                                                                                            {b.score !== null ? `${b.score}%` : '—'}
                                                                                        </span>
                                                                                    </div>
                                                                                ))
                                                                            ) : (
                                                                                <div className="text-muted-foreground text-xs italic">No inspections conducted on this day</div>
                                                                            )}
                                                                        </div>
                                                                    </div>
                                                                </div>
                                                            );
                                                        }
                                                        return null;
                                                    }}
                                                />
                                                <Bar
                                                    dataKey="visits"
                                                    name="Visits"
                                                    fill="#f59e0b"
                                                    radius={[4, 4, 0, 0]}
                                                    maxBarSize={36}
                                                >
                                                    <LabelList
                                                        dataKey="visits"
                                                        position="top"
                                                        fill="currentColor"
                                                        fontSize={11}
                                                        fontWeight={600}
                                                        formatter={(val: unknown) => (Number(val) > 0 ? String(val) : '')}
                                                    />
                                                </Bar>
                                            </BarChart>
                                        </ResponsiveContainer>
                                    </div>
                                )}
                            </CardContent>
                        </Card>

                        {/* 2. Top 5 Missed Questions & Top 5 Answered Questions */}
                        <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
                            <QuestionStandardsCard
                                title="Top 5 Missed Questions (Service Standards)"
                                description="The most common checklist questions where service staff failed or got incorrect responses"
                                badgeLabel="Priority Improvement"
                                badgeClassName="bg-rose-100 text-rose-700 dark:bg-rose-950/60 dark:text-rose-300"
                                rankBadgeClassName="bg-rose-100 text-rose-700 dark:bg-rose-950/70 dark:text-rose-300"
                                barTrackClassName="bg-rose-100/70 dark:bg-rose-950/40 border-rose-300 dark:border-rose-800"
                                barFillClassName="bg-gradient-to-r from-rose-500 to-red-400"
                                icon={<AlertCircle className="h-5 w-5 text-rose-500" />}
                                items={displayTopMissed}
                                emptyMessage="No missed questions recorded for the selected period."
                            />

                            <QuestionStandardsCard
                                title="Top 5 Answered Questions (Service Standards)"
                                description="The most consistently achieved checklist questions where service staff met standards"
                                badgeLabel="Top Strengths"
                                badgeClassName="bg-emerald-100 text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300"
                                rankBadgeClassName="bg-emerald-100 text-emerald-700 dark:bg-emerald-950/70 dark:text-emerald-300"
                                barTrackClassName="bg-emerald-100/70 dark:bg-emerald-950/40 border-emerald-300 dark:border-emerald-800"
                                barFillClassName="bg-gradient-to-r from-emerald-500 to-emerald-400"
                                icon={<CheckCircle2 className="h-5 w-5 text-emerald-500" />}
                                items={topAnsweredQuestions}
                                emptyMessage="No answered questions recorded for the selected period."
                            />
                        </div>

                        {/* 3. Visited Branches Performance (Single Consolidated Table) */}
                        <Card className="shadow-sm">
                            <CardHeader className="pb-2">
                                <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                                    <div>
                                        <CardTitle className="text-base font-bold flex items-center gap-2">
                                            <Building2 className="h-5 w-5 text-emerald-500" />
                                            Visited Branches Performance
                                        </CardTitle>
                                        <CardDescription className="text-xs">
                                            Mystery shopper quality scores, previous month comparisons, and visit counts across all evaluated branches
                                        </CardDescription>
                                    </div>
                                    <Badge variant="outline" className="self-start sm:self-auto font-mono text-xs">
                                        {branchVisitStats.length} {branchVisitStats.length === 1 ? 'branch' : 'branches'} visited
                                    </Badge>
                                </div>
                            </CardHeader>
                            <CardContent className="pt-2 px-0 sm:px-6">
                                <BranchPerformanceTable branches={branchVisitStats} filters={filters} prevFiscalMonthName={prevFiscalMonthName} />
                            </CardContent>
                        </Card>
                    </TabsContent>

                    {/* TAB 2: REPORT (TABLE) */}
                    <TabsContent value="report" className="space-y-4">
                        <Card className="shadow-sm overflow-hidden">
                            <CardHeader className="bg-muted/40 py-3.5 px-4 flex flex-row items-center justify-between border-b">
                                <div className="flex items-center gap-2">
                                    <CardTitle className="text-base font-bold">Shoppers Evaluation Records</CardTitle>
                                    <Badge variant="outline" className="text-xs">
                                        {rows.length} {rows.length === 1 ? 'record' : 'records'}
                                    </Badge>
                                </div>
                            </CardHeader>
                            <div className="overflow-x-auto">
                                <Table>
                                    <TableHeader>
                                        <TableRow className="bg-muted/60 hover:bg-muted/60">
                                            <TableHead className="w-[180px] font-bold">Branch Name</TableHead>
                                            <TableHead className="w-[200px] font-bold">Waiter Name<br /><span className="text-[11px] font-normal text-muted-foreground">(ያስተናጋጅ ስም ከነአባት)</span></TableHead>
                                            <TableHead className="w-[180px] font-bold">Branch Manager<br /><span className="text-[11px] font-normal text-muted-foreground">(በዕለቱ የነበረው ኃላፊ ስም)</span></TableHead>
                                            <TableHead className="w-[180px] font-bold">Inspector Name<br /><span className="text-[11px] font-normal text-muted-foreground">(Submitted By)</span></TableHead>
                                            <TableHead className="min-w-[320px] font-bold">Bad Response<br /><span className="text-[11px] font-normal text-muted-foreground">(Questions with incorrect answers)</span></TableHead>
                                            <TableHead className="w-[130px] font-bold text-center">Score<br /><span className="text-[11px] font-normal text-muted-foreground">(Total Point)</span></TableHead>
                                            <TableHead className="w-[80px] text-right font-bold">View</TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {rows.length === 0 ? (
                                            <TableRow>
                                                <TableCell colSpan={7} className="text-center py-12 text-muted-foreground">
                                                    <div className="flex flex-col items-center justify-center space-y-2">
                                                        <ShoppingBag className="h-8 w-8 text-muted-foreground/50" />
                                                        <p className="text-sm font-medium">No shopper evaluation records found matching your filters.</p>
                                                        <Button size="sm" variant="ghost" onClick={handleReset} className="text-xs text-primary">
                                                            Reset all filters
                                                        </Button>
                                                    </div>
                                                </TableCell>
                                            </TableRow>
                                        ) : (
                                            rows.map(row => {
                                                const badCount = row.bad_responses.length;

                                                return (
                                                    <TableRow key={row.id} className="hover:bg-muted/30 transition-colors align-top">
                                                        {/* Branch Name */}
                                                        <TableCell className="font-semibold text-foreground py-3">
                                                            <div className="flex items-center gap-1.5">
                                                                <Building2 className="h-3.5 w-3.5 text-muted-foreground shrink-0" />
                                                                <span>{row.branch_name}</span>
                                                            </div>
                                                        </TableCell>

                                                        {/* Waiter Name */}
                                                        <TableCell className="py-3">
                                                            <div className="font-medium text-foreground">
                                                                {row.waiter_name}
                                                            </div>
                                                            {row.waiter_code && (
                                                                <div className="text-[11px] font-mono text-muted-foreground mt-0.5">
                                                                    {row.waiter_code}
                                                                </div>
                                                            )}
                                                        </TableCell>

                                                        {/* Branch Manager */}
                                                        <TableCell className="py-3">
                                                            <div className="text-sm text-foreground">
                                                                {row.manager_name}
                                                            </div>
                                                            <div className="text-[11px] text-muted-foreground mt-0.5">
                                                                On-duty Manager
                                                            </div>
                                                        </TableCell>

                                                        {/* Inspector Name & Date */}
                                                        <TableCell className="py-3">
                                                            <div className="font-medium text-sm text-foreground">
                                                                {row.inspector_name}
                                                            </div>
                                                            <div className="text-[11px] text-muted-foreground mt-0.5">
                                                                {row.date}
                                                            </div>
                                                        </TableCell>

                                                        {/* Bad Responses */}
                                                        <TableCell className="py-3">
                                                            {badCount === 0 ? (
                                                                <div className="flex items-center gap-1.5 text-xs text-emerald-600 dark:text-emerald-400 font-medium">
                                                                    <CheckCircle2 className="h-4 w-4 shrink-0" />
                                                                    <span>None (All Correct Responses)</span>
                                                                </div>
                                                            ) : (
                                                                <div className="space-y-1.5">
                                                                    <div className="flex items-center gap-2">
                                                                        <Badge
                                                                            variant="secondary"
                                                                            className="bg-rose-100 text-rose-700 dark:bg-rose-950/60 dark:text-rose-300 font-mono text-[11px] px-1.5 py-0.2"
                                                                        >
                                                                            {badCount} incorrect {badCount === 1 ? 'item' : 'items'}
                                                                        </Badge>
                                                                    </div>
                                                                    <ul className="space-y-1">
                                                                        {row.bad_responses.map((bad, bIdx) => (
                                                                            <li
                                                                                key={bIdx}
                                                                                className="text-xs bg-rose-50/70 dark:bg-rose-950/30 border border-rose-200/50 dark:border-rose-900/40 rounded px-2 py-1 text-rose-900 dark:text-rose-200 flex items-start gap-1.5"
                                                                            >
                                                                                <span className="text-rose-500 font-bold shrink-0">•</span>
                                                                                <span className="flex-1">
                                                                                    {bad.question}
                                                                                </span>
                                                                            </li>
                                                                        ))}
                                                                    </ul>
                                                                </div>
                                                            )}
                                                        </TableCell>

                                                        {/* Score (Total Point) */}
                                                        <TableCell className="text-center py-3">
                                                            <div className="flex flex-col items-center justify-center gap-0.5">
                                                                {getScoreBadge(row.score)}
                                                                {row.earned_points !== null && row.total_points !== null && (
                                                                    <span className="text-[11px] text-muted-foreground font-mono">
                                                                        {row.earned_points} / {row.total_points} pts
                                                                    </span>
                                                                )}
                                                            </div>
                                                        </TableCell>

                                                        {/* Action Link */}
                                                        <TableCell className="text-right py-3">
                                                            <Link
                                                                href={`/submissions/${row.id}`}
                                                                className="inline-flex items-center gap-1 text-xs text-primary hover:underline font-medium"
                                                                title="View full submission details"
                                                            >
                                                                View
                                                                <ExternalLink className="h-3 w-3" />
                                                            </Link>
                                                        </TableCell>
                                                    </TableRow>
                                                );
                                            })
                                        )}
                                    </TableBody>
                                </Table>
                            </div>
                        </Card>
                    </TabsContent>
                </Tabs>
            </div>
        </AppLayout>
    );
}
