import { StatusBadge } from '@/components/tickets/status-badge';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Command, CommandEmpty, CommandGroup, CommandInput, CommandItem, CommandList } from '@/components/ui/command';
import { Input } from '@/components/ui/input';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { toast } from 'sonner';
import {
  AlertTriangle,
  Award,
  BarChart3,
  Building2,
  CheckCircle2,
  Check,
  ChevronsUpDown,
  Clock,
  Crown,
  Download,
  ExternalLink,
  Filter,
  ListChecks,
  MessageSquare,
  Printer,
  Search,
  Send,
  Star,
  Ticket,
  TrendingUp,
  UserCheck,
  Users,
  XCircle,
} from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';

type PageProps = {
  filters: {
    period: string;
    month: string;
    status: string;
    department_id: string;
    reporting_department_id: string;
    start_date: string;
    end_date: string;
  };
  summary: {
    total_tickets: number;
    resolved_tickets: number;
    open_tickets: number;
    escalated_tickets: number;
    resolution_rate: number;
    avg_resolution_hours: number;
    avg_rating: number;
  };
  technicianPerformance: {
    id: number;
    name: string;
    email: string;
    department: string;
    assigned_count: number;
    resolved_count: number;
    avg_resolution_hours: number;
    avg_rating: number;
    completion_rate: number;
  }[];
  managerPerformance: {
    user_id: number;
    manager_name: string;
    email: string;
    department_id: number;
    department_name: string;
    total_tickets: number;
    resolved_tickets: number;
    open_tickets: number;
    escalated_tickets: number;
    avg_resolution_hours: number;
    resolution_rate: number;
  }[];
  resolutionByPriority: Record<string, { count: number; avg_hours: number }>;
  ratingDistribution: Record<number, number>;
  feedbackLog: {
    id: number;
    ticket_id: number;
    ticket_title: string;
    branch_name: string;
    user_name: string;
    stars: number;
    comment: string | null;
    created_at: string;
  }[];
  ticketDetails: {
    id: number;
    title: string;
    main_category: string;
    sub_category: string;
    asset_name: string | null;
    severity: string | null;
    department_name: string;
    reported_to: string;
    reporting_department: string;
    requestor_name: string;
    branch_name: string;
    beneficiary_branch: string | null;
    assignee_name: string;
    assigned_at: string | null;
    priority: string;
    status: string;
    reported_date: string | null;
    created_at: string | null;
    last_status_updated_at: string | null;
    last_status_updated_by: string | null;
    updated_at: string | null;
    resolved_at: string | null;
    deadline: string | null;
    rating: number | null;
  }[];
  options: {
    departments: { id: number; name: string }[];
    reportingDepartments: { id: number; name: string }[];
    months: { value: string; label: string }[];
    statuses: string[];
  };
};

const TICKET_STATUS_OPTIONS = [
  'pending_approval',
  'approved',
  'not_started',
  'in_progress',
  'hold',
  'escalated',
  'done',
  'ticket_approved',
  'closed',
  'rejected',
] as const;

const formatStatusLabel = (status: string) =>
  status
    .split('_')
    .map((w) => w.charAt(0).toUpperCase() + w.slice(1))
    .join(' ');

const formatDateTime = (iso: string | null) => {
  if (!iso) return '—';
  const d = new Date(iso);
  if (isNaN(d.getTime())) return '—';
  return `${d.toLocaleDateString()} ${d.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })}`;
};

const breadcrumbs: BreadcrumbItem[] = [
  { title: 'Ticketing', href: '/tickets' },
  { title: 'Ticketing Report', href: '/tickets/reports' },
];

export default function TicketingReport() {
  const {
    filters,
    summary,
    technicianPerformance,
    managerPerformance,
    resolutionByPriority,
    ratingDistribution,
    feedbackLog,
    ticketDetails = [],
    options,
  } = usePage<PageProps>().props;

  const [period, setPeriod] = useState(filters.period ?? 'monthly');
  const [month, setMonth] = useState(filters.month ?? 'all');
  const [statusFilter, setStatusFilter] = useState(filters.status ?? 'all');
  const [departmentId, setDepartmentId] = useState(filters.department_id ?? 'all');
  const [reportingDepartmentId, setReportingDepartmentId] = useState(filters.reporting_department_id ?? 'all');
  const [deptOpen, setDeptOpen] = useState(false);
  const [startDate, setStartDate] = useState(filters.start_date ?? '');
  const [endDate, setEndDate] = useState(filters.end_date ?? '');
  const [sentimentFilter, setSentimentFilter] = useState<'all' | 'positive' | 'neutral' | 'critical'>('all');
  const [ticketSearch, setTicketSearch] = useState('');
  const [ticketStatusFilter, setTicketStatusFilter] = useState('all');
  const [ticketReportedToFilter, setTicketReportedToFilter] = useState('all');
  const [ticketReportingDeptFilter, setTicketReportingDeptFilter] = useState('all');
  const [ticketPage, setTicketPage] = useState(1);
  const TICKETS_PER_PAGE = 25;

  useEffect(() => {
    setPeriod(filters.period ?? 'monthly');
    setMonth(filters.month ?? 'all');
    setStatusFilter(filters.status ?? 'all');
    setDepartmentId(filters.department_id ?? 'all');
    setReportingDepartmentId(filters.reporting_department_id ?? 'all');
    setStartDate(filters.start_date ?? '');
    setEndDate(filters.end_date ?? '');
  }, [filters]);

  const statusCounts = useMemo(() => {
    const counts: Record<string, number> = {};
    ticketDetails.forEach((t) => {
      counts[t.status] = (counts[t.status] || 0) + 1;
    });
    return counts;
  }, [ticketDetails]);

  const uniqueReportedTo = useMemo(
    () => Array.from(new Set(ticketDetails.map((t) => t.reported_to).filter((v) => v && v !== '—'))).sort(),
    [ticketDetails]
  );

  const uniqueReportingDepts = useMemo(
    () => Array.from(new Set(ticketDetails.map((t) => t.reporting_department).filter((v) => v && v !== '—'))).sort(),
    [ticketDetails]
  );

  const filteredTickets = useMemo(() => {
    const q = ticketSearch.trim().toLowerCase();
    return ticketDetails.filter((t) => {
      if (ticketStatusFilter !== 'all' && t.status !== ticketStatusFilter) {
        return false;
      }
      if (ticketReportedToFilter !== 'all' && t.reported_to !== ticketReportedToFilter) {
        return false;
      }
      if (ticketReportingDeptFilter !== 'all' && t.reporting_department !== ticketReportingDeptFilter) {
        return false;
      }
      if (!q) return true;
      const haystack = `#${t.id} ${t.id} ${t.title} ${t.main_category} ${t.sub_category} ${t.asset_name ?? ''} ${t.reported_to} ${t.reporting_department} ${t.requestor_name} ${t.branch_name} ${t.assignee_name} ${t.priority} ${t.severity ?? ''} ${t.status}`.toLowerCase();
      return haystack.includes(q);
    });
  }, [ticketDetails, ticketSearch, ticketStatusFilter, ticketReportedToFilter, ticketReportingDeptFilter]);

  const totalTicketPages = Math.max(1, Math.ceil(filteredTickets.length / TICKETS_PER_PAGE));
  const safeTicketPage = Math.min(ticketPage, totalTicketPages);
  const paginatedTickets = useMemo(() => {
    const start = (safeTicketPage - 1) * TICKETS_PER_PAGE;
    return filteredTickets.slice(start, start + TICKETS_PER_PAGE);
  }, [filteredTickets, safeTicketPage]);

  const handleApplyFilter = () => {
    router.get(
      '/tickets/reports',
      {
        period,
        month,
        status: statusFilter,
        department_id: departmentId,
        reporting_department_id: reportingDepartmentId,
        start_date: startDate,
        end_date: endDate,
      },
      { preserveState: true, replace: true }
    );
  };

  const handleResetFilter = () => {
    setPeriod('monthly');
    setMonth('all');
    setStatusFilter('all');
    setDepartmentId('all');
    setReportingDepartmentId('all');
    setStartDate('');
    setEndDate('');
    setTicketSearch('');
    setTicketStatusFilter('all');
    setTicketReportedToFilter('all');
    setTicketReportingDeptFilter('all');
    setTicketPage(1);
    router.get('/tickets/reports', {}, { replace: true });
  };

  const handleExportCsv = () => {
    const params = new URLSearchParams({
      period,
      month,
      status: statusFilter,
      department_id: departmentId,
      reporting_department_id: reportingDepartmentId,
      start_date: startDate,
      end_date: endDate,
      export: 'csv',
    });
    window.location.href = `/tickets/reports?${params.toString()}`;
  };

  const [sendingReport, setSendingReport] = useState<'weekly' | 'monthly' | null>(null);

  const handleSendTelegramReport = (type: 'weekly' | 'monthly') => {
    setSendingReport(type);
    router.post(
      '/tickets/reports/send-telegram',
      { period: type, department_id: departmentId },
      {
        onSuccess: () => {
          toast.success(`${type === 'weekly' ? 'Weekly' : 'Monthly'} performance report dispatched to Department Head(s) via Telegram!`);
        },
        onError: () => {
          toast.error('Failed to send Telegram report.');
        },
        onFinish: () => setSendingReport(null),
      }
    );
  };

  return (
    <AppLayout breadcrumbs={breadcrumbs}>
      <Head title="Ticketing Performance Report" />

      <div className="flex h-full flex-1 flex-col gap-6 p-4 md:p-6 lg:p-8">
        {/* Title Header */}
        <div className="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
          <div>
            <h1 className="text-2xl font-bold tracking-tight sm:text-3xl flex items-center gap-2">
              <BarChart3 className="size-7 text-primary" />
              Ticketing Performance & Analytics Report
            </h1>
            <p className="text-sm text-muted-foreground mt-1">
              Real-time daily, weekly, and monthly SLA, technical staff resolution speed, and manager department oversight.
            </p>
          </div>
          <div className="flex flex-wrap items-center gap-2 print:hidden">
            <Button
              variant="default"
              size="sm"
              disabled={sendingReport === 'weekly'}
              onClick={() => handleSendTelegramReport('weekly')}
              className="bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-xs h-9 shadow-sm"
            >
              <Send className="mr-1.5 size-3.5" />
              {sendingReport === 'weekly' ? 'Sending...' : 'Send Weekly Report'}
            </Button>
            <Button
              variant="default"
              size="sm"
              disabled={sendingReport === 'monthly'}
              onClick={() => handleSendTelegramReport('monthly')}
              className="bg-purple-600 hover:bg-purple-700 text-white font-bold text-xs h-9 shadow-sm"
            >
              <Send className="mr-1.5 size-3.5" />
              {sendingReport === 'monthly' ? 'Sending...' : 'Send Monthly Report'}
            </Button>
            <Button
              variant="outline"
              onClick={handleExportCsv}
              className="bg-white border-slate-200 text-slate-700 hover:bg-slate-50 font-semibold text-xs h-9 shadow-sm"
            >
              <Download className="mr-1.5 size-4 text-emerald-600" /> Export CSV
            </Button>
            <Button
              variant="outline"
              onClick={() => window.print()}
              className="bg-white border-slate-200 text-slate-700 hover:bg-slate-50 font-semibold text-xs h-9 shadow-sm"
            >
              <Printer className="mr-1.5 size-4 text-blue-600" /> Print / PDF
            </Button>
          </div>
        </div>

        {/* Filter Controls Card */}
        <Card className="bg-slate-50/80 border-slate-200 shadow-sm">
          <CardContent className="p-4 space-y-3">
            <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3 items-end">
              {/* Report Period */}
              <div className="space-y-1">
                <label className="text-xs font-bold text-slate-500 uppercase tracking-wider">Report Period</label>
                <Select
                  value={period}
                  onValueChange={(val) => {
                    setPeriod(val);
                    if (val === 'all' || val === 'daily' || val === 'weekly' || val === 'custom') {
                      setMonth('all');
                    } else if (val === 'monthly' && options.months.length > 0) {
                      setMonth(options.months[0].value);
                    }
                  }}
                >
                  <SelectTrigger className="bg-white border-slate-200 text-xs h-9">
                    <SelectValue placeholder="Select Period" />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectItem value="all">All Time</SelectItem>
                    <SelectItem value="daily">Daily (Today)</SelectItem>
                    <SelectItem value="weekly">Weekly (This Week)</SelectItem>
                    <SelectItem value="monthly">Monthly (This Month)</SelectItem>
                    <SelectItem value="month">Specific Month</SelectItem>
                    <SelectItem value="custom">Custom Date Range</SelectItem>
                  </SelectContent>
                </Select>
              </div>

              {/* Month Filter */}
              <div className="space-y-1">
                <label className="text-xs font-bold text-slate-500 uppercase tracking-wider">Month</label>
                <Select
                  value={month}
                  onValueChange={(val) => {
                    setMonth(val);
                    if (val === 'all') {
                      setPeriod('all');
                    } else {
                      setPeriod('month');
                    }
                  }}
                >
                  <SelectTrigger className="bg-white border-slate-200 text-xs h-9">
                    <SelectValue placeholder="All Months" />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectItem value="all">All Months</SelectItem>
                    {options.months.map((m) => (
                      <SelectItem key={m.value} value={m.value}>
                        {m.label}
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              </div>

              {/* Status Filter */}
              <div className="space-y-1">
                <label className="text-xs font-bold text-slate-500 uppercase tracking-wider">Status</label>
                <Select value={statusFilter} onValueChange={setStatusFilter}>
                  <SelectTrigger className="bg-white border-slate-200 text-xs h-9">
                    <SelectValue placeholder="All Statuses" />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectItem value="all">All Statuses</SelectItem>
                    {(options.statuses?.length ? options.statuses : [...TICKET_STATUS_OPTIONS]).map((st) => (
                      <SelectItem key={st} value={st}>
                        {formatStatusLabel(st)}
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              </div>

              {/* Reported To (Target Department) */}
              <div className="space-y-1">
                <label className="text-xs font-bold text-slate-500 uppercase tracking-wider">Reported To</label>
                <Popover open={deptOpen} onOpenChange={setDeptOpen}>
                  <PopoverTrigger asChild>
                    <Button
                      variant="outline"
                      role="combobox"
                      aria-expanded={deptOpen}
                      className="w-full justify-between bg-white border-slate-200 text-left font-normal text-xs h-9"
                    >
                      <span className="truncate">
                        {departmentId === 'all'
                          ? 'All Departments'
                          : options.departments.find((d) => String(d.id) === departmentId)?.name ?? 'Select Department'}
                      </span>
                      <ChevronsUpDown className="ml-2 h-4 w-4 shrink-0 opacity-50" />
                    </Button>
                  </PopoverTrigger>
                  <PopoverContent className="w-[260px] p-0" align="start">
                    <Command>
                      <CommandInput placeholder="Search department..." />
                      <CommandList>
                        <CommandEmpty>No department found.</CommandEmpty>
                        <CommandGroup>
                          <CommandItem
                            value="all All Departments"
                            onSelect={() => {
                              setDepartmentId('all');
                              setDeptOpen(false);
                            }}
                          >
                            <Check className={cn('mr-2 h-4 w-4', departmentId === 'all' ? 'opacity-100' : 'opacity-0')} />
                            All Departments
                          </CommandItem>
                          {options.departments.map((d) => (
                            <CommandItem
                              key={d.id}
                              value={`${d.id} ${d.name}`}
                              onSelect={() => {
                                setDepartmentId(String(d.id));
                                setDeptOpen(false);
                              }}
                            >
                              <Check className={cn('mr-2 h-4 w-4', departmentId === String(d.id) ? 'opacity-100' : 'opacity-0')} />
                              {d.name}
                            </CommandItem>
                          ))}
                        </CommandGroup>
                      </CommandList>
                    </Command>
                  </PopoverContent>
                </Popover>
              </div>

              {/* Reporting Department */}
              <div className="space-y-1">
                <label className="text-xs font-bold text-slate-500 uppercase tracking-wider">Reporting Dept</label>
                <Select value={reportingDepartmentId} onValueChange={setReportingDepartmentId}>
                  <SelectTrigger className="bg-white border-slate-200 text-xs h-9">
                    <SelectValue placeholder="All Reporting Depts" />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectItem value="all">All Reporting Depts</SelectItem>
                    {options.reportingDepartments.map((d) => (
                      <SelectItem key={d.id} value={String(d.id)}>
                        {d.name}
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              </div>

              {/* Filter & Reset Actions */}
              <div className="flex gap-2">
                <Button onClick={handleApplyFilter} className="flex-1 h-9 text-xs font-semibold">
                  <Filter className="mr-1.5 size-3.5" /> Filter Report
                </Button>
                <Button variant="outline" onClick={handleResetFilter} title="Reset Filter" className="h-9 px-2.5 bg-white">
                  <XCircle className="size-4" />
                </Button>
              </div>
            </div>

            {period === 'custom' && (
              <div className="flex flex-wrap items-center gap-3 pt-2 border-t border-slate-200/80">
                <div className="w-full sm:w-44 space-y-1">
                  <label className="text-xs font-bold text-slate-500 uppercase tracking-wider">From Date</label>
                  <Input
                    type="date"
                    value={startDate}
                    onChange={(e) => setStartDate(e.target.value)}
                    className="bg-white border-slate-200 h-9 text-xs"
                  />
                </div>
                <div className="w-full sm:w-44 space-y-1">
                  <label className="text-xs font-bold text-slate-500 uppercase tracking-wider">To Date</label>
                  <Input
                    type="date"
                    value={endDate}
                    onChange={(e) => setEndDate(e.target.value)}
                    className="bg-white border-slate-200 h-9 text-xs"
                  />
                </div>
              </div>
            )}
          </CardContent>
        </Card>

        {/* Top Executive Summary Cards */}
        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
          <Card className="border-l-4 border-l-blue-500 shadow-sm">
            <CardHeader className="p-4 pb-1">
              <CardDescription className="text-xs font-semibold uppercase tracking-wider">Total Tickets Created</CardDescription>
              <CardTitle className="text-2xl font-bold flex items-center justify-between">
                <span>{summary.total_tickets}</span>
                <Ticket className="size-6 text-blue-500 opacity-80" />
              </CardTitle>
            </CardHeader>
            <CardContent className="p-4 pt-1">
              <p className="text-xs text-muted-foreground">
                <span className="font-semibold text-blue-700">{summary.open_tickets}</span> currently open / active
              </p>
            </CardContent>
          </Card>

          <Card className="border-l-4 border-l-emerald-500 shadow-sm">
            <CardHeader className="p-4 pb-1">
              <CardDescription className="text-xs font-semibold uppercase tracking-wider">Resolved & Closed Rate</CardDescription>
              <CardTitle className="text-2xl font-bold flex items-center justify-between">
                <span>{summary.resolution_rate}%</span>
                <CheckCircle2 className="size-6 text-emerald-500 opacity-80" />
              </CardTitle>
            </CardHeader>
            <CardContent className="p-4 pt-1">
              <p className="text-xs text-muted-foreground">
                <span className="font-semibold text-emerald-700">{summary.resolved_tickets}</span> cases completed
              </p>
            </CardContent>
          </Card>

          <Card className="border-l-4 border-l-amber-500 shadow-sm">
            <CardHeader className="p-4 pb-1">
              <CardDescription className="text-xs font-semibold uppercase tracking-wider">Avg Case Resolution Time</CardDescription>
              <CardTitle className="text-2xl font-bold flex items-center justify-between">
                <span>{summary.avg_resolution_hours} hrs</span>
                <Clock className="size-6 text-amber-500 opacity-80" />
              </CardTitle>
            </CardHeader>
            <CardContent className="p-4 pt-1">
              <p className="text-xs text-muted-foreground">
                Average turnaround time from creation to resolution
              </p>
            </CardContent>
          </Card>

          <Card className="border-l-4 border-l-purple-500 shadow-sm">
            <CardHeader className="p-4 pb-1">
              <CardDescription className="text-xs font-semibold uppercase tracking-wider">Avg Customer Satisfaction</CardDescription>
              <CardTitle className="text-2xl font-bold flex items-center justify-between">
                <span className="flex items-center gap-1">
                  {summary.avg_rating} <Star className="size-5 fill-amber-400 text-amber-400 inline" />
                </span>
                <Award className="size-6 text-purple-500 opacity-80" />
              </CardTitle>
            </CardHeader>
            <CardContent className="p-4 pt-1">
              <p className="text-xs text-muted-foreground">
                Based on branch feedback ratings (out of 5.0)
              </p>
            </CardContent>
          </Card>
        </div>

        {/* Report Navigation Tabs */}
        <Tabs defaultValue="manager" className="w-full space-y-6">
          <TabsList className="bg-slate-200/80 p-1.5 rounded-lg border border-slate-300 inline-flex w-full md:w-auto">
            <TabsTrigger
              value="manager"
              className="flex-1 md:flex-initial flex items-center justify-center gap-2 px-5 py-2.5 font-bold text-sm data-[state=active]:bg-white data-[state=active]:text-amber-900 data-[state=active]:shadow-sm rounded-md transition-all"
            >
              <Crown className="size-4 text-amber-600" />
              Manager Performance Page
            </TabsTrigger>
            <TabsTrigger
              value="technician"
              className="flex-1 md:flex-initial flex items-center justify-center gap-2 px-5 py-2.5 font-bold text-sm data-[state=active]:bg-white data-[state=active]:text-primary data-[state=active]:shadow-sm rounded-md transition-all"
            >
              <UserCheck className="size-4 text-primary" />
              Technician Performance Page
            </TabsTrigger>
            <TabsTrigger
              value="tickets"
              className="flex-1 md:flex-initial flex items-center justify-center gap-2 px-5 py-2.5 font-bold text-sm data-[state=active]:bg-white data-[state=active]:text-blue-700 data-[state=active]:shadow-sm rounded-md transition-all"
            >
              <ListChecks className="size-4 text-blue-600" />
              Ticket Details
              <Badge variant="secondary" className="ml-1 text-[11px] px-1.5 py-0 font-mono">
                {ticketDetails.length}
              </Badge>
            </TabsTrigger>
          </TabsList>

          {/* Manager Report Page */}
          <TabsContent value="manager" className="space-y-6 mt-4">
            {/* Manager Performance Table Card */}
            <Card className="shadow-sm border-l-4 border-l-amber-500">
              <CardHeader className="border-b bg-slate-50/50">
                <div className="flex items-center justify-between">
                  <div>
                    <CardTitle className="text-lg font-bold flex items-center gap-2">
                      <Crown className="size-5 text-amber-600" />
                      Manager Performance Overview
                    </CardTitle>
                    <CardDescription>
                      Individual department manager workload, case resolution turnaround speed, and completion rate per Manager (filtered by selected target department).
                    </CardDescription>
                  </div>
                </div>
              </CardHeader>
              <CardContent className="p-0">
                <div className="overflow-x-auto">
                  <Table>
                    <TableHeader className="bg-slate-100">
                      <TableRow>
                        <TableHead className="font-bold text-slate-700">Manager</TableHead>
                        <TableHead className="font-bold text-slate-700">Managed Department</TableHead>
                        <TableHead className="font-bold text-slate-700 text-center">Total Managed Tickets</TableHead>
                        <TableHead className="font-bold text-slate-700 text-center">Resolved Cases</TableHead>
                        <TableHead className="font-bold text-slate-700 text-center">Open / Pending</TableHead>
                        <TableHead className="font-bold text-slate-700 text-center">Escalated</TableHead>
                        <TableHead className="font-bold text-slate-700 text-center">Avg Resolution Speed</TableHead>
                        <TableHead className="font-bold text-slate-700 text-right">Manager Completion Rate</TableHead>
                      </TableRow>
                    </TableHeader>
                    <TableBody>
                      {managerPerformance.length === 0 ? (
                        <TableRow>
                          <TableCell colSpan={8} className="h-28 text-center text-slate-400 italic">
                            No manager records found for the selected department/period.
                          </TableCell>
                        </TableRow>
                      ) : (
                        managerPerformance.map((mgr) => (
                          <TableRow key={`${mgr.user_id}-${mgr.department_id}`} className="hover:bg-slate-50">
                            <TableCell className="font-medium">
                              <div className="flex items-center gap-1.5">
                                <span>{mgr.manager_name}</span>
                                {(mgr.avg_resolution_hours > 24 || (mgr.resolution_rate < 70 && mgr.total_tickets > 0)) && (
                                  <Badge variant="outline" className="bg-red-50 text-red-700 border-red-200 text-[10px] px-1.5 py-0 font-bold inline-flex items-center gap-0.5">
                                    <AlertTriangle className="size-3 text-red-600" /> SLA Breach
                                  </Badge>
                                )}
                              </div>
                              <div className="text-xs text-muted-foreground">{mgr.email}</div>
                            </TableCell>
                            <TableCell>
                              <Badge variant="outline" className="font-semibold bg-amber-50 text-amber-900 border-amber-300">
                                {mgr.department_name}
                              </Badge>
                            </TableCell>
                            <TableCell className="text-center font-bold">{mgr.total_tickets}</TableCell>
                            <TableCell className="text-center font-semibold text-emerald-700">{mgr.resolved_tickets}</TableCell>
                            <TableCell className="text-center font-semibold text-blue-700">{mgr.open_tickets}</TableCell>
                            <TableCell className="text-center font-semibold text-red-600">{mgr.escalated_tickets}</TableCell>
                            <TableCell className="text-center font-mono text-xs">
                              {mgr.avg_resolution_hours > 0 ? `${mgr.avg_resolution_hours} hrs` : '—'}
                            </TableCell>
                            <TableCell className="text-right font-bold">
                              <span className={`px-2.5 py-0.5 rounded-full text-xs ${mgr.resolution_rate >= 80 ? 'bg-emerald-100 text-emerald-800' : mgr.resolution_rate >= 50 ? 'bg-amber-100 text-amber-800' : 'bg-red-100 text-red-800'}`}>
                                {mgr.resolution_rate}%
                              </span>
                            </TableCell>
                          </TableRow>
                        ))
                      )}
                    </TableBody>
                  </Table>
                </div>
              </CardContent>
            </Card>
          </TabsContent>

          {/* Technician Report Page */}
          <TabsContent value="technician" className="space-y-6 mt-4">
            {/* Technician Performance Table */}
            <Card className="shadow-sm">
              <CardHeader className="border-b bg-slate-50/50">
                <div className="flex items-center justify-between">
                  <div>
                    <CardTitle className="text-lg font-bold flex items-center gap-2">
                      <UserCheck className="size-5 text-primary" />
                      Technician Performance Overview
                    </CardTitle>
                    <CardDescription>
                      Workload distribution, case completion rates, average resolution speed, and average rating per technical staff.
                    </CardDescription>
                  </div>
                </div>
              </CardHeader>
              <CardContent className="p-0">
                <div className="overflow-x-auto">
                  <Table>
                    <TableHeader className="bg-slate-100">
                      <TableRow>
                        <TableHead className="font-bold text-slate-700">Technician</TableHead>
                        <TableHead className="font-bold text-slate-700">Department</TableHead>
                        <TableHead className="font-bold text-slate-700 text-center">Assigned</TableHead>
                        <TableHead className="font-bold text-slate-700 text-center">Resolved</TableHead>
                        <TableHead className="font-bold text-slate-700 text-center">Completion Rate</TableHead>
                        <TableHead className="font-bold text-slate-700 text-center">Avg Resolution Time</TableHead>
                        <TableHead className="font-bold text-slate-700 text-right">Avg Customer Rating</TableHead>
                      </TableRow>
                    </TableHeader>
                    <TableBody>
                      {technicianPerformance.length === 0 ? (
                        <TableRow>
                          <TableCell colSpan={7} className="h-32 text-center text-slate-400 italic">
                            No technician activity recorded for the selected period.
                          </TableCell>
                        </TableRow>
                      ) : (
                        technicianPerformance.map((tech) => (
                          <TableRow key={tech.id} className="hover:bg-slate-50">
                            <TableCell className="font-medium">
                              <div className="flex items-center gap-1.5">
                                <span>{tech.name}</span>
                                {(tech.avg_resolution_hours > 24 || (tech.completion_rate < 70 && tech.assigned_count > 0)) && (
                                  <Badge variant="outline" className="bg-amber-50 text-amber-800 border-amber-300 text-[10px] px-1.5 py-0 font-bold inline-flex items-center gap-0.5">
                                    <AlertTriangle className="size-3 text-amber-600" /> SLA Warning
                                  </Badge>
                                )}
                              </div>
                              <div className="text-xs text-muted-foreground">{tech.email}</div>
                            </TableCell>
                            <TableCell>
                              <Badge variant="secondary" className="text-xs">
                                {tech.department}
                              </Badge>
                            </TableCell>
                            <TableCell className="text-center font-semibold">{tech.assigned_count}</TableCell>
                            <TableCell className="text-center font-semibold text-emerald-700">{tech.resolved_count}</TableCell>
                            <TableCell className="text-center font-bold">
                              <span className={`px-2 py-0.5 rounded-full text-xs ${tech.completion_rate >= 80 ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800'}`}>
                                {tech.completion_rate}%
                              </span>
                            </TableCell>
                            <TableCell className="text-center font-mono text-xs">
                              {tech.avg_resolution_hours > 0 ? `${tech.avg_resolution_hours} hrs` : '—'}
                            </TableCell>
                            <TableCell className="text-right">
                              {tech.avg_rating > 0 ? (
                                <span className="font-bold text-amber-700 inline-flex items-center gap-1">
                                  {tech.avg_rating} <Star className="size-3.5 fill-amber-400 text-amber-400" />
                                </span>
                              ) : (
                                <span className="text-xs text-muted-foreground">Unrated</span>
                              )}
                            </TableCell>
                          </TableRow>
                        ))
                      )}
                    </TableBody>
                  </Table>
                </div>
              </CardContent>
            </Card>

            {/* Breakdown Section: Resolution Time by Priority & Rating Distribution */}
            <div className="grid grid-cols-1 gap-6 lg:grid-cols-2">
              {/* Resolution Time by Priority */}
              <Card className="shadow-sm">
                <CardHeader className="border-b bg-slate-50/50">
                  <CardTitle className="text-base font-bold flex items-center gap-2">
                    <Clock className="size-5 text-primary" />
                    Average Resolution Time by Case Priority
                  </CardTitle>
                  <CardDescription>Average hours required to resolve tickets by priority level.</CardDescription>
                </CardHeader>
                <CardContent className="p-4 space-y-4">
                  {['urgent', 'high', 'medium', 'low'].map((pri) => {
                    const data = resolutionByPriority[pri] ?? { count: 0, avg_hours: 0 };
                    const priColors: Record<string, string> = {
                      urgent: 'bg-red-500',
                      high: 'bg-orange-500',
                      medium: 'bg-blue-500',
                      low: 'bg-slate-400',
                    };
                    return (
                      <div key={pri} className="space-y-1">
                        <div className="flex justify-between text-xs font-semibold">
                          <span className="uppercase tracking-wider">{pri} Priority</span>
                          <span>
                            {data.avg_hours} hrs ({data.count} cases)
                          </span>
                        </div>
                        <div className="w-full bg-slate-100 rounded-full h-2.5 overflow-hidden">
                          <div
                            className={`h-2.5 rounded-full ${priColors[pri]}`}
                            style={{ width: `${Math.min(100, (data.avg_hours / 48) * 100)}%` }}
                          ></div>
                        </div>
                      </div>
                    );
                  })}
                </CardContent>
              </Card>

              {/* Rating Distribution */}
              <Card className="shadow-sm">
                <CardHeader className="border-b bg-slate-50/50">
                  <CardTitle className="text-base font-bold flex items-center gap-2">
                    <Star className="size-5 text-amber-500 fill-amber-500" />
                    Branch Feedback Rating Distribution
                  </CardTitle>
                  <CardDescription>Customer feedback star breakdown across evaluated tickets.</CardDescription>
                </CardHeader>
                <CardContent className="p-4 space-y-3">
                  {[5, 4, 3, 2, 1].map((star) => {
                    const count = ratingDistribution[star] ?? 0;
                    const totalRatings = Object.values(ratingDistribution).reduce((a, b) => a + b, 0);
                    const percent = totalRatings > 0 ? round((count / totalRatings) * 100, 1) : 0;
                    return (
                      <div key={star} className="flex items-center gap-3 text-xs">
                        <span className="w-12 font-bold flex items-center gap-1">
                          {star} <Star className="size-3.5 fill-amber-400 text-amber-400" />
                        </span>
                        <div className="flex-1 bg-slate-100 rounded-full h-2.5 overflow-hidden">
                          <div className="bg-amber-400 h-2.5 rounded-full" style={{ width: `${percent}%` }}></div>
                        </div>
                        <span className="w-16 text-right font-medium text-muted-foreground">
                          {count} ({percent}%)
                        </span>
                      </div>
                    );
                  })}
                </CardContent>
              </Card>
            </div>

            {/* Recent Branch Feedback Comments Log */}
            <Card className="shadow-sm">
              <CardHeader className="border-b bg-slate-50/50 flex flex-col md:flex-row md:items-center justify-between gap-4">
                <div>
                  <CardTitle className="text-base font-bold flex items-center gap-2">
                    <MessageSquare className="size-5 text-primary" />
                    Recent Branch Service Ratings & Comments
                  </CardTitle>
                  <CardDescription>Direct feedback and ratings submitted by branches upon approving tickets.</CardDescription>
                </div>
                <div className="flex items-center gap-1 bg-slate-100 p-1 rounded-lg border border-slate-200 self-start md:self-auto">
                  <Button
                    size="sm"
                    variant={sentimentFilter === 'all' ? 'default' : 'ghost'}
                    className="h-7 text-xs font-semibold px-2.5"
                    onClick={() => setSentimentFilter('all')}
                  >
                    All ({feedbackLog.length})
                  </Button>
                  <Button
                    size="sm"
                    variant={sentimentFilter === 'positive' ? 'default' : 'ghost'}
                    className="h-7 text-xs font-semibold px-2.5 text-emerald-700 hover:text-emerald-800"
                    onClick={() => setSentimentFilter('positive')}
                  >
                    Positive 4-5★ ({feedbackLog.filter((f) => f.stars >= 4).length})
                  </Button>
                  <Button
                    size="sm"
                    variant={sentimentFilter === 'neutral' ? 'default' : 'ghost'}
                    className="h-7 text-xs font-semibold px-2.5 text-amber-700 hover:text-amber-800"
                    onClick={() => setSentimentFilter('neutral')}
                  >
                    Neutral 3★ ({feedbackLog.filter((f) => f.stars === 3).length})
                  </Button>
                  <Button
                    size="sm"
                    variant={sentimentFilter === 'critical' ? 'default' : 'ghost'}
                    className="h-7 text-xs font-semibold px-2.5 text-red-700 hover:text-red-800"
                    onClick={() => setSentimentFilter('critical')}
                  >
                    Critical 1-2★ ({feedbackLog.filter((f) => f.stars <= 2).length})
                  </Button>
                </div>
              </CardHeader>
              <CardContent className="p-0">
                <div className="overflow-x-auto">
                  <Table>
                    <TableHeader className="bg-slate-100">
                      <TableRow>
                        <TableHead className="font-bold text-slate-700">Ticket</TableHead>
                        <TableHead className="font-bold text-slate-700">Branch</TableHead>
                        <TableHead className="font-bold text-slate-700">Submitted By</TableHead>
                        <TableHead className="font-bold text-slate-700 text-center">Rating</TableHead>
                        <TableHead className="font-bold text-slate-700">Comment / Feedback</TableHead>
                        <TableHead className="font-bold text-slate-700 text-right">Date</TableHead>
                      </TableRow>
                    </TableHeader>
                    <TableBody>
                      {(() => {
                        const filteredList = feedbackLog.filter((fb) => {
                          if (sentimentFilter === 'positive') return fb.stars >= 4;
                          if (sentimentFilter === 'neutral') return fb.stars === 3;
                          if (sentimentFilter === 'critical') return fb.stars <= 2;
                          return true;
                        });

                        if (filteredList.length === 0) {
                          return (
                            <TableRow>
                              <TableCell colSpan={6} className="h-28 text-center text-slate-400 italic">
                                No ratings matching the selected sentiment filter.
                              </TableCell>
                            </TableRow>
                          );
                        }

                        return filteredList.map((fb) => (
                          <TableRow key={fb.id} className="hover:bg-slate-50">
                            <TableCell className="font-semibold text-xs">#{fb.ticket_id} - {fb.ticket_title}</TableCell>
                            <TableCell className="font-medium text-xs">{fb.branch_name}</TableCell>
                            <TableCell className="text-xs text-slate-600">{fb.user_name}</TableCell>
                            <TableCell className="text-center">
                              <span className="font-bold text-amber-600 inline-flex items-center gap-0.5 text-xs">
                                {fb.stars} <Star className="size-3.5 fill-amber-400 text-amber-400" />
                              </span>
                            </TableCell>
                            <TableCell className="text-xs text-slate-700 max-w-xs italic">
                              "{fb.comment || 'No comment provided'}"
                            </TableCell>
                            <TableCell className="text-right text-xs text-slate-500">
                              {fb.created_at ? new Date(fb.created_at).toLocaleDateString() : '—'}
                            </TableCell>
                          </TableRow>
                        ));
                      })()}
                    </TableBody>
                  </Table>
                </div>
              </CardContent>
            </Card>
          </TabsContent>

          {/* Ticket Details Page */}
          <TabsContent value="tickets" className="space-y-6 mt-4">
            <Card className="shadow-sm border-l-4 border-l-blue-500">
              <CardHeader className="border-b bg-slate-50/50 space-y-4">
                <div className="flex flex-col md:flex-row md:items-center md:justify-between gap-2">
                  <div>
                    <CardTitle className="text-lg font-bold flex items-center gap-2">
                      <ListChecks className="size-5 text-blue-600" />
                      All Tickets & Status Details
                    </CardTitle>
                    <CardDescription>
                      Detailed list of all tickets matching the selected period and department, including current workflow status, priority, assignee, and resolution timestamps.
                    </CardDescription>
                  </div>
                  <Badge variant="outline" className="self-start md:self-auto font-mono text-xs">
                    Showing {filteredTickets.length} of {ticketDetails.length} tickets
                  </Badge>
                </div>

                {/* Search & Quick Table Filters */}
                <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-2.5 items-center print:hidden">
                  <div className="relative sm:col-span-2">
                    <Search className="absolute left-2.5 top-2.5 size-4 text-slate-400" />
                    <Input
                      placeholder="Search ticket #, title, category, asset, requestor, branch, assignee..."
                      value={ticketSearch}
                      onChange={(e) => {
                        setTicketSearch(e.target.value);
                        setTicketPage(1);
                      }}
                      className="pl-8 bg-white border-slate-200 text-xs h-9"
                    />
                  </div>
                  <div>
                    <Select
                      value={ticketStatusFilter}
                      onValueChange={(val) => {
                        setTicketStatusFilter(val);
                        setTicketPage(1);
                      }}
                    >
                      <SelectTrigger className="bg-white border-slate-200 text-xs h-9">
                        <SelectValue placeholder="Status" />
                      </SelectTrigger>
                      <SelectContent>
                        <SelectItem value="all">All Statuses</SelectItem>
                        {TICKET_STATUS_OPTIONS.map((st) => (
                          <SelectItem key={st} value={st}>
                            {formatStatusLabel(st)} ({statusCounts[st] ?? 0})
                          </SelectItem>
                        ))}
                      </SelectContent>
                    </Select>
                  </div>
                  <div>
                    <Select
                      value={ticketReportedToFilter}
                      onValueChange={(val) => {
                        setTicketReportedToFilter(val);
                        setTicketPage(1);
                      }}
                    >
                      <SelectTrigger className="bg-white border-slate-200 text-xs h-9">
                        <SelectValue placeholder="Reported To" />
                      </SelectTrigger>
                      <SelectContent>
                        <SelectItem value="all">All Reported To</SelectItem>
                        {uniqueReportedTo.map((dept) => (
                          <SelectItem key={dept} value={dept}>
                            {dept}
                          </SelectItem>
                        ))}
                      </SelectContent>
                    </Select>
                  </div>
                  <div className="flex items-center gap-2">
                    <Select
                      value={ticketReportingDeptFilter}
                      onValueChange={(val) => {
                        setTicketReportingDeptFilter(val);
                        setTicketPage(1);
                      }}
                    >
                      <SelectTrigger className="bg-white border-slate-200 text-xs h-9 flex-1">
                        <SelectValue placeholder="Reporting Dept" />
                      </SelectTrigger>
                      <SelectContent>
                        <SelectItem value="all">All Reporting Depts</SelectItem>
                        {uniqueReportingDepts.map((dept) => (
                          <SelectItem key={dept} value={dept}>
                            {dept}
                          </SelectItem>
                        ))}
                      </SelectContent>
                    </Select>
                    {(ticketSearch !== '' || ticketStatusFilter !== 'all' || ticketReportedToFilter !== 'all' || ticketReportingDeptFilter !== 'all') && (
                      <Button
                        variant="outline"
                        size="sm"
                        onClick={() => {
                          setTicketSearch('');
                          setTicketStatusFilter('all');
                          setTicketReportedToFilter('all');
                          setTicketReportingDeptFilter('all');
                          setTicketPage(1);
                        }}
                        className="h-9 px-2.5 text-xs bg-white shrink-0"
                        title="Clear table filters"
                      >
                        <XCircle className="size-3.5" />
                      </Button>
                    )}
                  </div>
                </div>
              </CardHeader>

              <CardContent className="p-0">
                <div className="overflow-x-auto">
                  <Table>
                    <TableHeader className="bg-slate-100">
                      <TableRow>
                        <TableHead className="font-bold text-slate-700 w-[80px]">Ticket #</TableHead>
                        <TableHead className="font-bold text-slate-700 min-w-[230px]">Ticket & Metadata</TableHead>
                        <TableHead className="font-bold text-slate-700">Reporting Dept & Requestor</TableHead>
                        <TableHead className="font-bold text-slate-700">Reported To</TableHead>
                        <TableHead className="font-bold text-slate-700">Assigned To</TableHead>
                        <TableHead className="font-bold text-slate-700 text-center">Priority</TableHead>
                        <TableHead className="font-bold text-slate-700 text-center">Current Status</TableHead>
                        <TableHead className="font-bold text-slate-700 text-right whitespace-nowrap">Reported Date</TableHead>
                        <TableHead className="font-bold text-slate-700 text-right whitespace-nowrap">Last Status Updated</TableHead>
                      </TableRow>
                    </TableHeader>
                    <TableBody>
                      {paginatedTickets.length === 0 ? (
                        <TableRow>
                          <TableCell colSpan={9} className="h-28 text-center text-slate-400 italic">
                            No tickets found matching the selected filters.
                          </TableCell>
                        </TableRow>
                      ) : (
                        paginatedTickets.map((t) => {
                          const pri = (t.priority || 'medium').toLowerCase();
                          const priCls =
                            pri === 'urgent'
                              ? 'bg-red-50 text-red-700 border-red-200'
                              : pri === 'high'
                              ? 'bg-orange-50 text-orange-700 border-orange-200'
                              : pri === 'medium'
                              ? 'bg-blue-50 text-blue-700 border-blue-200'
                              : 'bg-slate-50 text-slate-700 border-slate-200';

                          return (
                            <TableRow key={t.id} className="hover:bg-slate-50 align-top">
                              <TableCell className="font-mono text-xs font-semibold text-slate-600 py-3">
                                <Link
                                  href={`/tickets/${t.id}`}
                                  className="text-blue-600 hover:text-blue-800 hover:underline inline-flex items-center gap-1"
                                >
                                  #{t.id}
                                  <ExternalLink className="size-3 opacity-70" />
                                </Link>
                              </TableCell>
                              <TableCell className="py-3 max-w-[300px]">
                                <Link
                                  href={`/tickets/${t.id}`}
                                  className="font-semibold text-sm text-slate-900 hover:text-blue-700 hover:underline line-clamp-1"
                                  title={t.title}
                                >
                                  {t.title}
                                </Link>
                                <div className="text-xs text-muted-foreground mt-0.5 truncate">
                                  {t.main_category}
                                  {t.sub_category && t.sub_category !== '—' ? ` / ${t.sub_category}` : ''}
                                </div>
                                {(t.asset_name || t.severity || t.deadline || t.rating) && (
                                  <div className="flex flex-wrap items-center gap-1.5 mt-1">
                                    {t.asset_name && (
                                      <Badge variant="secondary" className="text-[10px] px-1.5 py-0 font-normal">
                                        Asset: {t.asset_name}
                                      </Badge>
                                    )}
                                    {t.severity && (
                                      <Badge variant="outline" className="text-[10px] px-1.5 py-0 capitalize text-slate-600">
                                        {t.severity}
                                      </Badge>
                                    )}
                                    {t.deadline && (
                                      <span className="text-[10px] text-amber-700 font-medium">
                                        Due: {t.deadline}
                                      </span>
                                    )}
                                    {t.rating && (
                                      <span className="text-[10px] font-bold text-amber-600 inline-flex items-center gap-0.5">
                                        {t.rating} <Star className="size-2.5 fill-amber-400 text-amber-400" />
                                      </span>
                                    )}
                                  </div>
                                )}
                              </TableCell>
                              <TableCell className="py-3">
                                <Badge variant="outline" className="font-medium bg-indigo-50/70 text-indigo-800 border-indigo-200 text-[11px] mb-1">
                                  {t.reporting_department}
                                </Badge>
                                <div className="text-xs font-medium text-slate-800">{t.requestor_name}</div>
                                <div className="text-[11px] text-muted-foreground flex items-center gap-1 mt-0.5">
                                  <Building2 className="size-3 shrink-0" />
                                  <span>{t.branch_name}</span>
                                </div>
                              </TableCell>
                              <TableCell className="py-3">
                                <Badge variant="outline" className="font-medium bg-amber-50 text-amber-900 border-amber-200 text-xs">
                                  {t.reported_to}
                                </Badge>
                              </TableCell>
                              <TableCell className="py-3 text-xs">
                                {t.assignee_name !== 'Unassigned' ? (
                                  <div>
                                    <div className="font-medium text-slate-800">{t.assignee_name}</div>
                                    {t.assigned_at && (
                                      <div className="text-[11px] text-muted-foreground mt-0.5">
                                        {formatDateTime(t.assigned_at)}
                                      </div>
                                    )}
                                  </div>
                                ) : (
                                  <span className="text-slate-400 italic">Unassigned</span>
                                )}
                              </TableCell>
                              <TableCell className="py-3 text-center">
                                <span className={`text-[11px] font-bold px-2 py-0.5 rounded-full border ${priCls}`}>
                                  {pri.toUpperCase()}
                                </span>
                              </TableCell>
                              <TableCell className="py-3 text-center whitespace-nowrap">
                                <StatusBadge status={t.status} />
                              </TableCell>
                              <TableCell className="py-3 text-right text-xs whitespace-nowrap font-medium text-slate-700">
                                {formatDateTime(t.reported_date)}
                              </TableCell>
                              <TableCell className="py-3 text-right text-xs whitespace-nowrap">
                                <div className="font-medium text-slate-700">{formatDateTime(t.last_status_updated_at)}</div>
                                {t.last_status_updated_by && (
                                  <div className="text-[11px] text-muted-foreground mt-0.5">
                                    by {t.last_status_updated_by}
                                  </div>
                                )}
                              </TableCell>
                            </TableRow>
                          );
                        })
                      )}
                    </TableBody>
                  </Table>
                </div>

                {totalTicketPages > 1 && (
                  <div className="flex items-center justify-between px-4 py-3 border-t bg-slate-50/50 text-xs print:hidden">
                    <span className="text-muted-foreground">
                      Page {safeTicketPage} of {totalTicketPages} ({filteredTickets.length} tickets)
                    </span>
                    <div className="flex items-center gap-2">
                      <Button
                        variant="outline"
                        size="sm"
                        disabled={safeTicketPage <= 1}
                        onClick={() => setTicketPage((p) => Math.max(1, p - 1))}
                        className="h-7 px-2.5 text-xs bg-white"
                      >
                        Previous
                      </Button>
                      <Button
                        variant="outline"
                        size="sm"
                        disabled={safeTicketPage >= totalTicketPages}
                        onClick={() => setTicketPage((p) => Math.min(totalTicketPages, p + 1))}
                        className="h-7 px-2.5 text-xs bg-white"
                      >
                        Next
                      </Button>
                    </div>
                  </div>
                )}
              </CardContent>
            </Card>
          </TabsContent>
        </Tabs>
      </div>
    </AppLayout>
  );
}

function round(val: number, decimals: number): number {
  return Number(Math.round(Number(val + 'e' + decimals)) + 'e-' + decimals);
}
