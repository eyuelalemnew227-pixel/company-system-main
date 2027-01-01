import { SuccessModal } from '@/components/tickets/success-modal';
import { StatusBadge } from '@/components/tickets/status-badge';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle, CardDescription } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { Separator } from '@/components/ui/separator';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, useForm, usePage, router } from '@inertiajs/react';
import React from 'react';
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog';
import {
  Clock,
  User,
  Tag,
  AlertCircle,
  Calendar,
  CheckCircle2,
  MessageSquare,
  History,
  Send,
  Star,
  ArrowLeft,
  ChevronRight,
  UserPlus,
  Trash2,
  Check,
  CheckCheck,
  ChevronsUpDown,
  ShoppingBag,
  Download,
  Wrench,
  Users,
  Lock,
  Copy,
  ExternalLink,
  MessageCircle,
  Play,
  Pause,
  AlertTriangle,
  XCircle,
} from 'lucide-react';
import { toast } from 'sonner';
import { Command, CommandEmpty, CommandGroup, CommandInput, CommandItem, CommandList } from '@/components/ui/command';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { PopupNotification } from '@/components/shared/popup-notification';

type Activity = {
  id: number;
  action: string;
  old_status?: string | null;
  new_status?: string | null;
  reason?: string | null;
  created_at: string;
  user?: { name: string };
  meta?: Record<string, unknown>;
};

type StatusHistory = {
  id: number;
  old_status: string | null;
  new_status: string;
  reason: string | null;
  created_at: string;
  user?: { name: string };
};

type Ticket = {
  id: number;
  title: string;
  description: string;
  image_path?: string | null;
  image_url?: string | null;
  status: string;
  severity: string;
  ticket_main_category_id: number;
  priority: string;
  department_id: number;
  department?: { name: string };
  mainCategory?: { name: string };
  subCategory?: { name: string; is_hiring_request?: boolean };
  main_category?: { name: string };
  sub_category?: { name: string; is_hiring_request?: boolean };
  asset?: { id?: number; name: string; bar_code?: string | null; article_code?: string | null } | null;
  created_at: string;
  assigned_at?: string | null;
  in_progress_at?: string | null;
  done_at?: string | null;
  closed_at?: string | null;
  requestor_full_name?: string;
  requestor_phone?: string | null;
  requestor_department_id?: number | null;
  requestor_branch_id?: number | null;
  requestor_branch?: { name: string };
  requestor_department?: { name: string };
  requestorBranch?: { name: string };
  requestorDepartment?: { name: string };
  beneficiary_branch?: { name: string } | null;
  beneficiaryBranch?: { name: string } | null;
  beneficiary_department?: { name: string } | null;
  beneficiaryDepartment?: { name: string } | null;
  fiscal_year?: { name: string } | null;
  fiscalYear?: { name: string } | null;
  fiscal_month?: { name: string } | null;
  fiscalMonth?: { name: string } | null;
  activity_logs: Activity[];
  status_history: StatusHistory[];
  preferred_deadline?: string | null;
  experience?: string | null;
  hiring_actions?: {
    id: number;
    action_taken: string;
    other_detail?: string | null;
    remark?: string | null;
    expected_date?: string | null;
    created_at: string;
    user?: { id: number; name: string } | null;
  }[];
  deadline?: string | null;
  ratings: { stars: number; comment?: string | null }[];
  product_requests?: {
    id: number;
    product?: {
      product_name: string;
      product_code?: string | null;
      child_category?: { child_name: string } | null;
    } | null;
    spare_part?: {
      name: string;
      article_code?: string | null;
      category?: { name: string } | null;
    } | null;
    quantity: string;
    uom?: string | null;
  }[];
  telegram_group?: {
    id: number;
    name: string;
    chat_id?: string | null;
    username?: string | null;
    group_type: string;
    category?: string | null;
    status: string;
    invite_link?: string | null;
    qr_code_path?: string | null;
  } | null;
};

type AssetOption = {
  id: number;
  name: string;
  bar_code?: string | null;
  article_code?: string | null;
};

type PageProps = {
  auth?: any;
  ticket: Ticket;
  statuses: string[];
  currentAssignment?: { assignee?: { id: number; name: string; email?: string } } | null;
  staffOptions: { id: number; name: string; email: string }[];
  priorityOptions: string[];
  assetOptions: AssetOption[];
  abilities: {
    canAssign: boolean;
    canUpdateStatus: boolean;
    canRate: boolean;
    hasRated: boolean;
    isRequestor: boolean;
    canApproveReject: boolean;
    canDelete: boolean;
    canUpdateAsset: boolean;
    canUpdateDeadline: boolean;
    canUpdatePriority: boolean;
    hasManagerPower: boolean;
    canRequestSparePart: boolean;
    isAssignee?: boolean;
    canManageTelegram?: boolean;
    canRecordHiringAction?: boolean;
  };
  flash: { message: string | null; just_created?: boolean | null };
};

export default function TicketShow() {
  const { auth, ticket, statuses, currentAssignment, abilities, staffOptions, assetOptions, priorityOptions, flash } = usePage<PageProps>().props;

  const remainingStatuses = React.useMemo(() => {
    return (statuses ?? []).filter((s) => s !== ticket.status);
  }, [statuses, ticket.status]);

  const activityLogs = React.useMemo(() => {
    return (ticket.activity_logs || []).filter(
      (log) => log.action !== 'chat_comment' && log.action !== 'commented'
    );
  }, [ticket.activity_logs]);

  const isHiringRequest = Boolean(
    ticket.sub_category?.is_hiring_request ?? ticket.subCategory?.is_hiring_request
  );

  const { data: hiringActionData, setData: setHiringActionData, post: postHiringAction, processing: savingHiringAction, errors: hiringActionErrors, reset: resetHiringAction } = useForm({
    action_taken: '',
    other_detail: '',
    remark: '',
    expected_date: '',
  });

  const submitHiringAction = (e: React.FormEvent) => {
    e.preventDefault();
    postHiringAction(route('tickets.hiring-actions.store', ticket.id), {
      preserveScroll: true,
      onSuccess: () => resetHiringAction(),
    });
  };

  const isTelegramRequest = React.useMemo(() => {
    const sub = (ticket.sub_category?.name ?? ticket.subCategory?.name ?? '').toLowerCase();
    const main = (ticket.main_category?.name ?? ticket.mainCategory?.name ?? '').toLowerCase();
    const title = (ticket.title ?? '').toLowerCase();
    return sub.includes('telegram') || main.includes('telegram') || title.includes('telegram') || !!ticket.telegram_group;
  }, [ticket]);

  const { data: updateData, setData: setUpdateData, post: postQuickUpdate, processing: updatingQuick, errors: updateErrors } = useForm({
    status: (statuses ?? []).filter((s) => s !== ticket.status)[0] ?? '',
    assigned_to: currentAssignment?.assignee?.id?.toString() ?? '',
    comment: '',
  });

  const [isUpdateModalOpen, setIsUpdateModalOpen] = React.useState(false);
  const [statusReasonModal, setStatusReasonModal] = React.useState<'hold' | 'escalated' | null>(null);
  const [statusReason, setStatusReason] = React.useState('');
  const [submittingWorkflow, setSubmittingWorkflow] = React.useState(false);
  const [assignUserId, setAssignUserId] = React.useState('');

  React.useEffect(() => {
    setAssignUserId('');
  }, [ticket.status]);

  const submitDirectStatus = (nextStatus: string, reason?: string) => {
    setSubmittingWorkflow(true);
    router.post(
      route('tickets.status', ticket.id),
      { status: nextStatus, reason: reason || undefined },
      {
        preserveScroll: true,
        onSuccess: () => {
          setStatusReasonModal(null);
          setStatusReason('');
          setSuccessModal({
            open: true,
            title:
              nextStatus === 'in_progress'
                ? 'Ticket Marked In Progress'
                : nextStatus === 'done'
                ? 'Ticket Marked Done'
                : nextStatus === 'hold'
                ? 'Ticket Put On Hold'
                : nextStatus === 'escalated'
                ? 'Ticket Escalated'
                : 'Status Updated Successfully',
            description:
              nextStatus === 'escalated'
                ? 'You can now assign another employee to handle this escalated ticket.'
                : 'The ticket status has been changed to:',
            status: nextStatus,
          });
        },
        onError: (errs) => {
          const msg = Object.values(errs)[0];
          if (msg) toast.error(String(msg));
        },
        onFinish: () => setSubmittingWorkflow(false),
      }
    );
  };

  const submitDirectAssign = () => {
    if (!assignUserId) return;
    setSubmittingWorkflow(true);
    const chosenName = staffOptions.find((s) => String(s.id) === assignUserId)?.name ?? null;
    router.post(
      route('tickets.assign', ticket.id),
      { assigned_to: assignUserId },
      {
        preserveScroll: true,
        onSuccess: () => {
          setAssignUserId('');
          setSuccessModal({
            open: true,
            title: ticket.status === 'escalated' ? 'Employee Assigned Successfully' : 'Staff Assigned Successfully',
            description: 'The ticket has been assigned to:',
            status: 'not_started',
            assigneeName: chosenName,
          });
        },
        onError: (errs) => {
          const msg = Object.values(errs)[0];
          if (msg) toast.error(String(msg));
        },
        onFinish: () => setSubmittingWorkflow(false),
      }
    );
  };

  React.useEffect(() => {
    if (isUpdateModalOpen) {
      const defaultStatus = remainingStatuses[0] ?? '';
      setUpdateData((prev) => ({
        ...prev,
        status: remainingStatuses.includes(prev.status) ? prev.status : defaultStatus,
      }));
    }
  }, [isUpdateModalOpen, remainingStatuses]);
  const [successModal, setSuccessModal] = React.useState<{
    open: boolean;
    title?: string;
    description?: string;
    status?: string | null;
    assigneeName?: string | null;
  }>({ open: false });

  const handleQuickUpdateSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    postQuickUpdate(route('tickets.quick-update', ticket.id), {
      onSuccess: () => {
        setIsUpdateModalOpen(false);
        if (updateData.status === 'ticket_approved') {
          setIsRatingModalOpen(true);
          setSuccessModal({ open: false });
        } else {
          const assignedStaff = staffOptions.find((s) => String(s.id) === updateData.assigned_to)?.name;
          const isAssigning = !!updateData.assigned_to && updateData.assigned_to !== (currentAssignment?.assignee?.id?.toString() ?? '');
          const isStatusChanging = !!updateData.status && updateData.status !== ticket.status;

          setSuccessModal({
            open: true,
            title: isAssigning ? 'Technician Assigned Successfully' : isStatusChanging ? 'Status Updated Successfully' : 'Case Updated Successfully',
            description: isAssigning
              ? 'The ticket technician assignment has been updated to:'
              : isStatusChanging
              ? 'The ticket status has been changed to:'
              : 'Your case update has been recorded successfully.',
            status: updateData.status || ticket.status,
            assigneeName: assignedStaff ?? currentAssignment?.assignee?.name ?? null,
          });
        }
      },
    });
  };

  const { data: assignData, setData: setAssignData, post: postAssign, processing: assigning } = useForm({
    assigned_to: currentAssignment?.assignee?.id?.toString() ?? '',
  });

  const { data: ratingData, setData: setRatingData, post: postRating, processing: ratingProcessing } = useForm({
    stars: 0,
    comment: '',
  });

  const { data: assetData, setData: setAssetData, post: postAsset, processing: assetProcessing } = useForm({
    ticket_asset_id: ticket.asset?.id?.toString() ?? '',
  });

  const { data: deadlineData, setData: setDeadlineData, post: postDeadline, processing: deadlineProcessing } = useForm({
    deadline: ticket.deadline ? new Date(ticket.deadline).toISOString().split('T')[0] : '',
  });

  const { data: priorityData, setData: setPriorityData, post: postPriority, processing: updatingPriority } = useForm({
    priority: ticket.priority ?? 'medium',
  });

  const [isRejectModalOpen, setIsRejectModalOpen] = React.useState(false);
  const [rejectReason, setRejectReason] = React.useState('');
  const [isRatingModalOpen, setIsRatingModalOpen] = React.useState(false);
  const [assetOpen, setAssetOpen] = React.useState(false);
  const [isProductsModalOpen, setIsProductsModalOpen] = React.useState(false);

  const groupedProducts = React.useMemo(() => {
    if (!ticket.product_requests) return {};
    return ticket.product_requests.reduce((acc, req) => {
      const catName = req.spare_part
        ? (req.spare_part.category?.name || 'Uncategorized Spare Parts')
        : (req.product?.child_category?.child_name || 'Uncategorized Products');
      if (!acc[catName]) acc[catName] = [];
      acc[catName].push(req);
      return acc;
    }, {} as Record<string, typeof ticket.product_requests>);
  }, [ticket.product_requests]);

  React.useEffect(() => {
    if (abilities.canRate && !abilities.hasRated && !(ticket as any).rating && ticket.status === 'ticket_approved') {
      setIsRatingModalOpen(true);
      setSuccessModal({ open: false });
      return;
    }

    if (flash?.just_created) {
      setSuccessModal({
        open: true,
        title: 'Ticket Submitted Successfully',
        description: 'Your ticket has been created and is now:',
        status: ticket.status,
      });
    } else if (flash?.message && ticket.status !== 'ticket_approved') {
      const msg = flash.message.toLowerCase();
      const isAssign = msg.includes('assign');
      const isStatus = msg.includes('status') || msg.includes('case');
      setSuccessModal({
        open: true,
        title: isAssign ? 'Technician Assigned Successfully' : isStatus ? 'Status Updated Successfully' : 'Action Completed Successfully',
        description: isAssign
          ? 'The ticket technician assignment is now:'
          : isStatus
          ? 'The ticket status has been changed to:'
          : flash.message,
        status: ticket.status,
        assigneeName: currentAssignment?.assignee?.name ?? null,
      });
    }
  }, [flash?.just_created, flash?.message, ticket.status, currentAssignment, abilities.canRate]);

  const submitAsset = () => {
    postAsset(route('tickets.update-asset', ticket.id));
  };

  const submitDeadline = () => {
    postDeadline(route('tickets.update-deadline', ticket.id));
  };

  const submitPriority = () => {
    postPriority(route('tickets.update-priority', ticket.id));
  };

  const submitRating = (e: React.FormEvent) => {
    e.preventDefault();
    postRating(route('tickets.rate', ticket.id), {
      onSuccess: () => {
        setIsRatingModalOpen(false);
        setSuccessModal({
          open: true,
          title: 'Rating Submitted Successfully',
          description: 'Thank you for your feedback! The department manager will be notified to officially close the ticket.',
          status: 'ticket_approved',
        });
      },
    });
  };

  const approveCompletion = () => {
    const canOfficiallyClose = (abilities as any).canClose || abilities.hasManagerPower;
    let nextStatus = 'approved';
    if (ticket.status === 'done') {
      nextStatus = canOfficiallyClose ? 'closed' : 'ticket_approved';
    } else if (ticket.status === 'ticket_approved') {
      nextStatus = 'closed';
    }
    router.post(route('tickets.approve-completion', ticket.id), {}, {
      onSuccess: () => {
        if (!canOfficiallyClose) {
          setIsRatingModalOpen(true);
          setSuccessModal({ open: false });
        } else {
          setSuccessModal({
            open: true,
            title: 'Status Updated Successfully',
            description: 'The ticket status has been changed to:',
            status: nextStatus,
          });
        }
      }
    });
  };

  const rejectCompletion = () => {
    setIsRejectModalOpen(true);
  };

  const confirmRejection = () => {
    if (!rejectReason.trim()) {
      alert('Please provide a reason for rejection.');
      return;
    }
    const nextStatus = ticket.status === 'pending_approval' ? 'rejected' : 'in_progress';
    router.post(route('tickets.reject-completion', ticket.id), { reason: rejectReason }, {
      onSuccess: () => {
        setIsRejectModalOpen(false);
        setRejectReason('');
        setSuccessModal({
          open: true,
          title: 'Status Updated Successfully',
          description: 'The ticket status has been changed to:',
          status: nextStatus,
        });
      }
    });
  };

  const deleteTicket = () => {
    if (confirm('Are you sure you want to delete this ticket? This action cannot be undone.')) {
      router.delete(route('tickets.destroy', ticket.id));
    }
  };

  const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Tickets', href: '/tickets' },
    { title: `#${ticket.id}`, href: `/tickets/${ticket.id}` },
  ];

  const avgRating =
    ticket.ratings && ticket.ratings.length
      ? ticket.ratings.reduce((acc, r) => acc + r.stars, 0) / ticket.ratings.length
      : null;

  return (
    <AppLayout breadcrumbs={breadcrumbs}>
      <Head title={`Ticket #${ticket.id} - ${ticket.main_category?.name ?? ticket.mainCategory?.name ?? ticket.title}`} />

      <div className="mx-auto max-w-7xl p-4 md:p-6 lg:p-8">
        <div className="mb-6 flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
          <div>
            <div className="flex items-center gap-2 text-sm text-muted-foreground mb-1">
              <span className="font-mono font-medium">#{ticket.id}</span>
              <ChevronRight className="h-4 w-4" />
              <span>{ticket.department?.name}</span>
              {ticket.priority && (
                <>
                  <ChevronRight className="h-4 w-4" />
                  <span className={`px-2 py-0.5 rounded-full text-[10px] font-bold uppercase transition-colors tracking-wider border shadow-sm ${ticket.priority === 'urgent' ? 'bg-red-50 text-red-700 border-red-200 ring-red-500/10' :
                    ticket.priority === 'high' ? 'bg-orange-50 text-orange-700 border-orange-200 ring-orange-500/10' :
                      ticket.priority === 'medium' ? 'bg-blue-50 text-blue-700 border-blue-200 ring-blue-500/10' :
                        'bg-slate-50 text-slate-700 border-slate-200 ring-slate-500/10'
                    }`}>
                    {ticket.priority} Priority
                  </span>
                </>
              )}
            </div>
            <h1 className="text-2xl font-bold tracking-tight text-foreground sm:text-3xl">
              {ticket.main_category?.name ?? ticket.mainCategory?.name ?? ticket.title}
            </h1>
          </div>
          <div className="flex items-center gap-2">
            <Button asChild variant="outline" size="sm" className="hidden sm:flex">
              <Link href={route('tickets.index')}>
                <ArrowLeft className="mr-2 h-4 w-4" />
                Back to List
              </Link>
            </Button>
          </div>
        </div>

        {/* Status Workflow Progress Stepper */}
        <Card className="mb-6 border-slate-200 shadow-sm bg-slate-50/50">
          <CardContent className="p-4">
            <div className="text-xs font-bold text-slate-500 uppercase tracking-wider mb-3">Case Workflow Lifecycle Progress</div>
            <div className="grid grid-cols-2 md:grid-cols-5 gap-2">
              {[
                { key: 'created', label: '1. Ticket Created', done: true },
                { key: 'assigned', label: '2. Assigned Technical', done: ['in_progress', 'hold', 'escalated', 'done', 'ticket_approved', 'closed'].includes(ticket.status) },
                { key: 'done', label: '3. Technical Done', done: ['done', 'ticket_approved', 'closed'].includes(ticket.status) },
                { key: 'approved', label: '4. Branch Approved', done: ['ticket_approved', 'closed'].includes(ticket.status) },
                { key: 'closed', label: '5. Manager Closed', done: ticket.status === 'closed' },
              ].map((step, idx) => (
                <div
                  key={step.key}
                  className={`flex items-center gap-2 p-2.5 rounded-lg border text-xs font-semibold transition-all ${
                    step.done
                      ? 'bg-emerald-50 text-emerald-800 border-emerald-200 shadow-sm'
                      : 'bg-white text-slate-400 border-slate-200 opacity-70'
                  }`}
                >
                  <div
                    className={`flex items-center justify-center size-5 rounded-full text-[10px] font-bold shrink-0 ${
                      step.done ? 'bg-emerald-600 text-white' : 'bg-slate-200 text-slate-600'
                    }`}
                  >
                    {step.done ? '✓' : idx + 1}
                  </div>
                  <span className="truncate">{step.label}</span>
                </div>
              ))}
            </div>
          </CardContent>
        </Card>

        {isHiringRequest ? (
          <HiringTicketView
            ticket={ticket}
            currentAssignment={currentAssignment}
            activityLogs={activityLogs}
            canRecord={Boolean(abilities.canRecordHiringAction) && !['ticket_approved', 'closed'].includes(ticket.status)}
            actionData={hiringActionData}
            setActionData={(key, value) => setHiringActionData(key, value)}
            onSubmit={submitHiringAction}
            processing={savingHiringAction}
            errors={hiringActionErrors}
          />
        ) : (
        <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
          {/* Primary Management Info */}
          <div className="lg:col-span-2 space-y-6">
            <Card className="border-none shadow-md">
              <CardHeader className="pb-3 border-b">
                <CardTitle className="text-base font-bold flex items-center gap-2">
                  <Clock className="h-4 w-4 text-primary" />
                  Overview
                </CardTitle>
              </CardHeader>
              <CardContent className="pt-4 space-y-4">
                <div className="flex items-center justify-between">
                  <span className="text-sm text-muted-foreground">Status</span>
                  <StatusBadge status={ticket.status} />
                </div>
                <div className="flex items-center justify-between border-t pt-3">
                  <span className="text-sm text-muted-foreground">Priority</span>
                  <span className={`px-2 py-1 rounded-md text-xs font-bold uppercase ${ticket.priority === 'urgent' ? 'bg-red-100 text-red-700' :
                    ticket.priority === 'high' ? 'bg-orange-100 text-orange-700' :
                      ticket.priority === 'medium' ? 'bg-blue-100 text-blue-700' :
                        'bg-slate-100 text-slate-700'
                    }`}>
                    {ticket.priority}
                  </span>
                </div>
                <div className="flex items-center gap-2 border-t pt-3">
                  <Tag className="h-4 w-4 text-muted-foreground" />
                  <span className="text-sm font-medium">Category:</span>
                  <span className="text-sm">{ticket.main_category?.name ?? ticket.mainCategory?.name ?? '—'}</span>
                </div>
                {isHiringRequest && (
                  <div className="flex items-center gap-2">
                    <Tag className="h-4 w-4 text-muted-foreground" />
                    <span className="text-sm font-medium">Position:</span>
                    <span className="text-sm">{ticket.title || '—'}</span>
                  </div>
                )}
                {(ticket.main_category?.name ?? ticket.mainCategory?.name) !== 'Purchase Request' && (
                  <div className="flex items-center gap-2">
                    <Tag className="h-4 w-4 text-muted-foreground" />
                    <span className="text-sm font-medium">{isHiringRequest ? 'Reason for request:' : 'Sub Category:'}</span>
                    <span className="text-sm">{ticket.sub_category?.name ?? ticket.subCategory?.name ?? '—'}</span>
                  </div>
                )}

                {(ticket.fiscal_year?.name ?? ticket.fiscalYear?.name) && (
                  <div className="flex items-center gap-2">
                    <Calendar className="h-4 w-4 text-muted-foreground" />
                    <span className="text-sm font-medium">Fiscal Period:</span>
                    <span className="text-sm">
                      {ticket.fiscal_year?.name ?? ticket.fiscalYear?.name}
                      {(ticket.fiscal_month?.name ?? ticket.fiscalMonth?.name) && ` — ${ticket.fiscal_month?.name ?? ticket.fiscalMonth?.name}`}
                    </span>
                  </div>
                )}

                <div className="flex flex-col gap-2 border-t pt-3">
                  <div className="flex items-center justify-between">
                    <span className="text-sm text-muted-foreground flex items-center gap-1">
                      <User className="h-4 w-4" />
                      {isHiringRequest ? 'Branch / Head Office' : 'Requested For Branch'}
                    </span>
                    <span className="text-sm font-semibold text-primary">{ticket.beneficiary_branch?.name ?? ticket.beneficiaryBranch?.name ?? '—'}</span>
                  </div>
                  {(ticket.beneficiary_department?.name ?? ticket.beneficiaryDepartment?.name) && (
                    <div className="flex items-center justify-between">
                      <span className="text-sm text-muted-foreground flex items-center gap-1">
                        <Users className="h-4 w-4" />
                        Requested For Dept
                      </span>
                      <span className="text-sm font-semibold">{ticket.beneficiary_department?.name ?? ticket.beneficiaryDepartment?.name}</span>
                    </div>
                  )}
                </div>

                <div className="flex flex-col gap-3 border-t pt-3">
                  {isHiringRequest && (
                    <div className="flex items-center justify-between">
                      <span className="text-xs text-muted-foreground">Experience</span>
                      <span className="text-sm font-medium">{ticket.experience || '—'}</span>
                    </div>
                  )}
                  {ticket.preferred_deadline && (
                    <div className="flex items-center justify-between">
                      <span className="text-xs text-muted-foreground flex items-center gap-1">
                        <Calendar className="h-3.5 w-3.5" />
                        {isHiringRequest ? 'Preferred start date' : 'Preferred Deadline'}
                      </span>
                      <span className="text-sm font-medium text-blue-600">
                        {new Date(ticket.preferred_deadline).toLocaleDateString()}
                      </span>
                    </div>
                  )}

                  <div className="flex flex-col gap-2">
                    <div className="flex items-center justify-between">
                      <span className="text-xs text-muted-foreground flex items-center gap-1">
                        <Calendar className="h-3.5 w-3.5" />
                        Deadline
                      </span>
                      {!abilities.canUpdateDeadline && (
                        <span className="text-sm font-medium text-indigo-600">
                          {ticket.deadline ? new Date(ticket.deadline).toLocaleDateString() : 'Not Set'}
                        </span>
                      )}
                    </div>
                    {abilities.canUpdateDeadline && (
                      <div className="flex items-center gap-2">
                        <Input
                          type="date"
                          className="h-8 text-xs flex-1"
                          value={deadlineData.deadline}
                          onChange={(e) => setDeadlineData('deadline', e.target.value)}
                        />
                        <Button
                          size="sm"
                          variant="ghost"
                          className="h-8 px-2 text-xs text-indigo-600 hover:text-indigo-700 hover:bg-indigo-50 font-bold"
                          onClick={submitDeadline}
                          disabled={deadlineProcessing}
                        >
                          Save
                        </Button>
                      </div>
                    )}
                  </div>
                </div>

                {!isHiringRequest && (
                  <div className="flex items-center justify-between border-t pt-3">
                    <span className="text-sm text-muted-foreground flex items-center gap-1">
                      <AlertCircle className="h-4 w-4" />
                      Severity
                    </span>
                    <span className={`text-sm font-semibold ${getSeverityClass(ticket.severity)}`}>
                      {ticket.severity}
                    </span>
                  </div>
                )}
                {['127', '13706'].includes(String(ticket.department_id)) && (ticket.asset || abilities.canUpdateAsset) && (
                  <div className="flex flex-col gap-2 border-t pt-3">
                    <span className="text-sm text-muted-foreground flex items-center gap-1 mb-1">
                      <CheckCircle2 className="h-4 w-4" />
                      Asset
                    </span>
                    {ticket.asset && (
                      <div className="flex flex-col gap-0.5">
                        <span className="text-sm font-medium">{ticket.asset.name}</span>
                        {ticket.asset.bar_code && (
                          <span className="text-[11px] text-muted-foreground">Bar Code: {ticket.asset.bar_code}</span>
                        )}
                        {ticket.asset.article_code && (
                          <span className="text-[11px] text-muted-foreground">Article Code: {ticket.asset.article_code}</span>
                        )}
                      </div>
                    )}
                    {abilities.canUpdateAsset && (
                      <div className="mt-1 flex flex-col gap-2">
                        <Popover open={assetOpen} onOpenChange={setAssetOpen}>
                          <PopoverTrigger asChild>
                            <Button
                              variant="outline"
                              role="combobox"
                              aria-expanded={assetOpen}
                              className="w-full justify-between font-normal h-9 text-sm"
                            >
                              <span className="truncate">
                                {assetData.ticket_asset_id
                                  ? assetOptions.find((a) => String(a.id) === assetData.ticket_asset_id)?.name
                                  : "— No asset —"}
                              </span>
                              <ChevronsUpDown className="ml-2 h-4 w-4 shrink-0 opacity-50" />
                            </Button>
                          </PopoverTrigger>
                          <PopoverContent className="w-[var(--radix-popover-trigger-width)] p-0" align="start">
                            <Command filter={(value, search) => {
                              if (value.toLowerCase().includes(search.toLowerCase())) return 1
                              return 0
                            }}>
                              <CommandInput placeholder="Search assets..." />
                              <CommandList className="max-h-[200px]">
                                <CommandEmpty>No asset found.</CommandEmpty>
                                <CommandGroup>
                                  <div className="flex items-center px-2 py-1.5 text-[10px] font-bold uppercase tracking-wider text-muted-foreground border-b bg-muted/30">
                                    <div className="mr-6 w-4"></div>
                                    <div className="grid grid-cols-6 gap-2 w-full">
                                      <span className="col-span-3">Name</span>
                                      <span className="col-span-1.5">Article</span>
                                      <span className="col-span-1.5 text-right">Barcode</span>
                                    </div>
                                  </div>
                                  <CommandItem
                                    value="none"
                                    onSelect={() => {
                                      setAssetData('ticket_asset_id', "");
                                      setAssetOpen(false);
                                    }}
                                  >
                                    <Check
                                      className={`mr-2 h-4 w-4 shrink-0 ${!assetData.ticket_asset_id ? "opacity-100" : "opacity-0"}`}
                                    />
                                    <div className="grid grid-cols-6 gap-2 w-full text-xs">
                                      <span className="col-span-full italic text-muted-foreground">— No asset —</span>
                                    </div>
                                  </CommandItem>
                                  {assetOptions.map((a) => (
                                    <CommandItem
                                      key={a.id}
                                      value={`${a.name} ${a.bar_code || ''} ${a.article_code || ''}`}
                                      onSelect={() => {
                                        setAssetData('ticket_asset_id', String(a.id));
                                        setAssetOpen(false);
                                      }}
                                      className="flex items-center"
                                    >
                                      <Check
                                        className={`mr-2 h-4 w-4 shrink-0 ${assetData.ticket_asset_id === String(a.id) ? "opacity-100" : "opacity-0"}`}
                                      />
                                      <div className="grid grid-cols-6 gap-2 w-full text-xs">
                                        <span className="col-span-3 font-medium truncate">{a.name}</span>
                                        <span className="col-span-1.5 text-muted-foreground tabular-nums truncate">
                                          {a.article_code || "—"}
                                        </span>
                                        <span className="col-span-1.5 text-muted-foreground tabular-nums truncate text-right">
                                          {a.bar_code || "—"}
                                        </span>
                                      </div>
                                    </CommandItem>
                                  ))}
                                </CommandGroup>
                              </CommandList>
                            </Command>
                          </PopoverContent>
                        </Popover>
                        <Button
                          size="sm"
                          variant="outline"
                          className="w-full h-8 text-xs"
                          onClick={submitAsset}
                          disabled={assetProcessing}
                        >
                          Save Asset
                        </Button>
                      </div>
                    )}
                  </div>
                )}
              </CardContent>
            </Card>

            <Card className="border-none shadow-md overflow-hidden">
              <CardHeader className="pb-3 border-b bg-primary/5">
                <CardTitle className="text-base font-bold flex items-center gap-2">
                  <User className="h-4 w-4 text-primary" />
                  Stakeholders
                </CardTitle>
              </CardHeader>
              <CardContent className="pt-4 space-y-3">
                <div className="space-y-1">
                  <p className="text-xs text-muted-foreground uppercase tracking-wider font-semibold">Requestor</p>
                  <p className="text-sm font-bold text-foreground">{ticket.requestor_full_name ?? 'Unknown User'}</p>
                  <div className="flex flex-col gap-0.5 mt-1">
                    <p className="text-xs text-muted-foreground flex items-center gap-1">
                      <Tag className="h-3 w-3" />
                      {ticket.requestor_department?.name ?? 'No Department'}
                    </p>
                    <p className="text-xs text-muted-foreground flex items-center gap-1">
                      <Tag className="h-3 w-3" />
                      {ticket.requestor_branch?.name ?? 'No Branch'}
                    </p>
                    <p className="text-xs text-muted-foreground">{ticket.requestor_phone ?? 'No contact info'}</p>
                  </div>
                </div>
                <Separator />
                <div className="space-y-1">
                  <p className="text-xs text-muted-foreground uppercase tracking-wider font-semibold">Current Assignee</p>
                  {currentAssignment?.assignee ? (
                    <p className="text-sm font-bold text-foreground flex items-center gap-2">
                      <span className="h-2 w-2 rounded-full bg-green-500 animate-pulse"></span>
                      {currentAssignment.assignee.name}
                    </p>
                  ) : (
                    <p className="text-sm font-medium text-orange-600 italic">Unassigned</p>
                  )}
                </div>
              </CardContent>
            </Card>

            {/* Actions Section */}
            <div className="space-y-4">
              <h3 className="text-sm font-bold uppercase tracking-wider text-muted-foreground px-1">Actions</h3>

              {/* Step 1: Pending Approval -> Manager sees ONLY Approve and Reject buttons */}
              {ticket.status === 'pending_approval' && (statuses.includes('approved') || statuses.includes('rejected')) && (
                <Card className="border-amber-200 bg-amber-50/40 dark:bg-amber-950/20 shadow-sm p-4 space-y-3">
                  <p className="text-xs font-medium text-muted-foreground">
                    Review this request. After approving, you will be able to assign a staff member.
                  </p>
                  <div className="flex flex-col gap-2">
                    {statuses.includes('approved') && (
                      <Button
                        onClick={() => approveCompletion()}
                        disabled={submittingWorkflow}
                        className="w-full h-11 text-sm font-bold bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg shadow-sm flex items-center justify-center gap-2"
                      >
                        <CheckCircle2 className="size-4" />
                        Approve
                      </Button>
                    )}
                    {statuses.includes('rejected') && (
                      <Button
                        variant="destructive"
                        onClick={() => rejectCompletion()}
                        disabled={submittingWorkflow}
                        className="w-full h-11 text-sm font-bold bg-red-600 hover:bg-red-700 text-white rounded-lg shadow-sm flex items-center justify-center gap-2"
                      >
                        <XCircle className="size-4" />
                        Reject
                      </Button>
                    )}
                  </div>
                </Card>
              )}

              {/* Step 2 / Step 4c: Approved or Escalated -> Assign dropdown */}
              {abilities.canAssign && (ticket.status === 'approved' || ticket.status === 'escalated') && (
                <Card className="border-blue-200 bg-blue-50/40 dark:bg-blue-950/20 shadow-sm overflow-hidden">
                  <CardHeader className="p-4 pb-2">
                    <CardTitle className="text-sm font-bold flex items-center gap-2 text-blue-700 dark:text-blue-300">
                      <UserPlus className="h-4 w-4" />
                      {ticket.status === 'escalated' ? 'Assign Escalated Ticket' : 'Assign Staff'}
                    </CardTitle>
                    <CardDescription className="text-xs">
                      {ticket.status === 'escalated'
                        ? 'Select an employee to take over this escalated ticket.'
                        : 'Select a staff member to work on this approved ticket.'}
                    </CardDescription>
                  </CardHeader>
                  <CardContent className="p-4 pt-2 space-y-3">
                    <select
                      className="w-full h-10 rounded-lg border border-input bg-background px-3 py-2 text-sm font-medium focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                      value={assignUserId}
                      onChange={(e) => setAssignUserId(e.target.value)}
                    >
                      <option value="">Select employee...</option>
                      {staffOptions.map((s) => (
                        <option key={s.id} value={String(s.id)}>
                          {s.name} ({s.email})
                        </option>
                      ))}
                    </select>
                    <Button
                      onClick={submitDirectAssign}
                      disabled={!assignUserId || submittingWorkflow}
                      className="w-full h-10 text-sm font-bold bg-blue-600 hover:bg-blue-700 text-white rounded-lg shadow-sm flex items-center justify-center gap-2"
                    >
                      <UserPlus className="size-4" />
                      {submittingWorkflow ? 'Assigning...' : ticket.status === 'escalated' ? 'Assign Employee' : 'Assign Staff'}
                    </Button>
                  </CardContent>
                </Card>
              )}

              {/* Step 3: Assigned (not_started) -> Assigned staff sees ONLY In Progress button */}
              {ticket.status === 'not_started' && statuses.includes('in_progress') && (
                <Button
                  onClick={() => submitDirectStatus('in_progress')}
                  disabled={submittingWorkflow}
                  className="w-full h-11 text-sm font-bold bg-blue-600 hover:bg-blue-700 text-white rounded-lg shadow-sm flex items-center justify-center gap-2"
                >
                  <Play className="size-4" />
                  In Progress
                </Button>
              )}

              {/* Step 4 / 4b: In Progress or Hold -> Assigned staff sees Done, Hold, Escalate (and In Progress to resume from Hold) */}
              {(ticket.status === 'in_progress' || ticket.status === 'hold') && (statuses.includes('done') || statuses.includes('hold') || statuses.includes('escalated') || statuses.includes('in_progress')) && (
                <Card className="border-slate-200 shadow-sm p-4 space-y-2.5">
                  <p className="text-xs font-medium text-muted-foreground">
                    Update your progress on this ticket:
                  </p>
                  {ticket.status === 'hold' && statuses.includes('in_progress') && (
                    <Button
                      onClick={() => submitDirectStatus('in_progress')}
                      disabled={submittingWorkflow}
                      className="w-full h-10 text-sm font-bold bg-blue-600 hover:bg-blue-700 text-white rounded-lg shadow-sm flex items-center justify-center gap-2"
                    >
                      <Play className="size-4" />
                      Resume In Progress
                    </Button>
                  )}
                  {statuses.includes('done') && (
                    <Button
                      onClick={() => submitDirectStatus('done')}
                      disabled={submittingWorkflow}
                      className="w-full h-10 text-sm font-bold bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg shadow-sm flex items-center justify-center gap-2"
                    >
                      <CheckCircle2 className="size-4" />
                      Done
                    </Button>
                  )}
                  {statuses.includes('hold') && (
                    <Button
                      variant="outline"
                      onClick={() => {
                        setStatusReason('');
                        setStatusReasonModal('hold');
                      }}
                      disabled={submittingWorkflow}
                      className="w-full h-10 text-sm font-bold border-amber-400 text-amber-700 hover:bg-amber-50 dark:text-amber-300 dark:hover:bg-amber-950/30 rounded-lg flex items-center justify-center gap-2"
                    >
                      <Pause className="size-4" />
                      Hold
                    </Button>
                  )}
                  {statuses.includes('escalated') && (
                    <Button
                      variant="outline"
                      onClick={() => {
                        setStatusReason('');
                        setStatusReasonModal('escalated');
                      }}
                      disabled={submittingWorkflow}
                      className="w-full h-10 text-sm font-bold border-orange-400 text-orange-700 hover:bg-orange-50 dark:text-orange-300 dark:hover:bg-orange-950/30 rounded-lg flex items-center justify-center gap-2"
                    >
                      <AlertTriangle className="size-4" />
                      Escalate
                    </Button>
                  )}
                </Card>
              )}

              {/* Read-only lock notice for managers during staff execution */}
              {['not_started', 'in_progress', 'hold'].includes(ticket.status) && statuses.length === 0 && !abilities.canAssign && (
                <div className="p-3.5 rounded-lg border border-slate-200 bg-slate-50 dark:bg-slate-900/50 text-xs text-muted-foreground flex items-start gap-2.5">
                  <Lock className="h-4 w-4 shrink-0 mt-0.5 text-slate-400" />
                  <span>
                    This ticket is currently assigned to{' '}
                    <strong className="text-foreground">
                      {currentAssignment?.assignee?.name ?? 'assigned staff'}
                    </strong>
                    . Actions are locked to the assigned staff member.
                  </span>
                </div>
              )}

              {/* Read-only notice for non-managers while waiting approval/assignment */}
              {ticket.status === 'pending_approval' && !statuses.includes('approved') && !statuses.includes('rejected') && (
                <div className="p-3.5 rounded-lg border border-amber-200 bg-amber-50/40 text-xs text-amber-800 dark:text-amber-300 flex items-start gap-2.5">
                  <Clock className="h-4 w-4 shrink-0 mt-0.5" />
                  <span>Waiting for Department Manager approval.</span>
                </div>
              )}

              {ticket.status === 'approved' && !abilities.canAssign && (
                <div className="p-3.5 rounded-lg border border-blue-200 bg-blue-50/40 text-xs text-blue-800 dark:text-blue-300 flex items-start gap-2.5">
                  <Clock className="h-4 w-4 shrink-0 mt-0.5" />
                  <span>Approved. Waiting for Department Manager to assign staff.</span>
                </div>
              )}

              {ticket.status === 'done' && !statuses.includes('closed') && (
                <div className="p-3.5 rounded-lg border border-emerald-200 bg-emerald-50/40 text-xs text-emerald-800 dark:text-emerald-300 flex items-start gap-2.5">
                  <Lock className="h-4 w-4 shrink-0 mt-0.5" />
                  <span>Work completed. Waiting for the Branch Manager to rate and close this ticket.</span>
                </div>
              )}

              {abilities.canUpdatePriority && (
                  <Card className="border-orange-200 shadow-sm overflow-hidden bg-orange-50/20">
                    <CardHeader className="p-4 pb-2">
                      <CardTitle className="text-sm font-bold flex items-center gap-2 text-orange-700">
                        <AlertCircle className="h-4 w-4" />
                        Manage Priority
                      </CardTitle>
                    </CardHeader>
                    <CardContent className="p-4 pt-2">
                      <div className="flex flex-col sm:flex-row gap-2 items-end">
                        <div className="flex-1 w-full space-y-1">
                          <Label htmlFor="priority" className="text-[10px] text-muted-foreground uppercase font-bold px-1">Priority Level</Label>
                          <Select value={priorityData.priority} onValueChange={(v) => setPriorityData('priority', v)}>
                            <SelectTrigger id="priority" className="h-9 text-sm bg-background/50">
                              <SelectValue placeholder="Select priority" />
                            </SelectTrigger>
                            <SelectContent>
                              {priorityOptions.map((opt) => (
                                <SelectItem key={opt} value={opt}>
                                  {opt.charAt(0).toUpperCase() + opt.slice(1)}
                                </SelectItem>
                              ))}
                            </SelectContent>
                          </Select>
                        </div>
                        <Button
                          size="sm"
                          className="w-full sm:w-auto bg-orange-600 hover:bg-orange-700 text-white font-bold h-9"
                          onClick={submitPriority}
                          disabled={updatingPriority}
                        >
                          Update
                        </Button>
                      </div>
                    </CardContent>
                  </Card>
                )}

                {abilities.canDelete && (
                  <Button
                    variant="ghost"
                    size="sm"
                    className="w-full text-red-600 hover:text-red-700 hover:bg-red-50 flex items-center justify-center gap-2 mt-4"
                    onClick={deleteTicket}
                  >
                    <Trash2 className="h-4 w-4" />
                    Delete Ticket
                  </Button>
                )}
            </div>
          </div>

          {/* Secondary Details & History */}
          <div className="space-y-6">
            {/* Single Rate & Close Card when Ticket Status is Done (Branch Manager / Requestor ONLY) */}
            {ticket.status === 'done' && statuses.includes('closed') && (
              <Card className="border-2 border-emerald-500 bg-emerald-50/50 dark:bg-emerald-950/40 shadow-lg p-5 space-y-4">
                <div>
                  <div className="flex items-center gap-2 mb-1">
                    <Star className="h-5 w-5 text-amber-500 fill-amber-400" />
                    <h3 className="text-base font-bold text-emerald-950 dark:text-emerald-200">Rate &amp; Close Ticket</h3>
                  </div>
                  <p className="text-xs text-emerald-800 dark:text-emerald-300 leading-relaxed">
                    The staff has marked this ticket as done. Please rate the service quality to close the ticket, or reject to reopen it.
                  </p>
                </div>

                {/* Inline 1-5 Star Rating */}
                <div className="space-y-2">
                  <Label className="text-xs font-semibold text-emerald-950 dark:text-emerald-200">
                    Service Rating <span className="text-red-500">*</span>
                  </Label>
                  <div className="flex items-center gap-2">
                    {[1, 2, 3, 4, 5].map((star) => (
                      <button
                        key={star}
                        type="button"
                        onClick={() => setRatingData('stars', star)}
                        className="p-1 rounded-md transition-transform hover:scale-110 focus:outline-none focus-visible:ring-2 focus-visible:ring-amber-400"
                        aria-label={`Rate ${star} star${star > 1 ? 's' : ''}`}
                      >
                        <Star
                          className={`h-8 w-8 transition-colors ${
                            star <= ratingData.stars
                              ? 'text-amber-400 fill-amber-400'
                              : 'text-slate-300 dark:text-slate-600'
                          }`}
                        />
                      </button>
                    ))}
                    {ratingData.stars > 0 && (
                      <span className="text-xs font-bold text-amber-700 dark:text-amber-300 ml-1">
                        {ratingData.stars} / 5
                      </span>
                    )}
                  </div>
                </div>

                {/* Optional Comment */}
                <div className="space-y-1.5">
                  <Label htmlFor="rate-close-comment" className="text-xs font-semibold text-emerald-950 dark:text-emerald-200">
                    Feedback (Optional)
                  </Label>
                  <Textarea
                    id="rate-close-comment"
                    placeholder="Share feedback on the completed service..."
                    value={ratingData.comment}
                    onChange={(e) => setRatingData('comment', e.target.value)}
                    className="min-h-[80px] bg-background text-sm"
                  />
                </div>

                <div className="flex flex-col sm:flex-row gap-2">
                  <Button
                    type="button"
                    disabled={ratingData.stars < 1 || submittingWorkflow}
                    onClick={() => {
                      setSubmittingWorkflow(true);
                      router.post(
                        route('tickets.approve-rate', ticket.id),
                        { rating: ratingData.stars, comment: ratingData.comment },
                        {
                          preserveScroll: true,
                          onSuccess: () => {
                            setSuccessModal({
                              open: true,
                              title: 'Ticket Rated & Closed',
                              description: 'Thank you for your feedback. This ticket has been closed.',
                              status: 'closed',
                            });
                          },
                          onError: (errs) => {
                            const msg = Object.values(errs)[0];
                            if (msg) toast.error(String(msg));
                          },
                          onFinish: () => setSubmittingWorkflow(false),
                        }
                      );
                    }}
                    className="flex-1 bg-emerald-600 hover:bg-emerald-700 text-white font-bold h-11 gap-2 text-sm shadow-md"
                  >
                    <CheckCircle2 className="h-4 w-4" />
                    {submittingWorkflow ? 'Closing...' : 'Rate & Close Ticket'}
                  </Button>
                  <Button
                    type="button"
                    variant="destructive"
                    disabled={submittingWorkflow}
                    onClick={() => rejectCompletion()}
                    className="sm:w-auto bg-red-600 hover:bg-red-700 text-white font-bold h-11 gap-2 text-sm shadow-md"
                  >
                    <XCircle className="h-4 w-4" />
                    Reject
                  </Button>
                </div>
              </Card>
            )}

            {/* Official Close Ticket Card when Branch Approved */}
            {ticket.status === 'ticket_approved' && statuses.includes('closed') && (
              <Card className="border-2 border-indigo-500 bg-indigo-50/50 dark:bg-indigo-950/40 shadow-lg p-5">
                <div className="flex items-center gap-2 mb-2">
                  <CheckCircle2 className="h-6 w-6 text-indigo-600" />
                  <h3 className="text-base font-bold text-indigo-950 dark:text-indigo-200">Officially Close Ticket</h3>
                </div>
                <p className="text-xs text-indigo-800 dark:text-indigo-300 mb-4 leading-relaxed">
                  Completion has been approved by the requestor. You can now finalize and officially close this case.
                </p>
                <Button
                  onClick={() => approveCompletion()}
                  className="w-full bg-indigo-600 hover:bg-indigo-700 text-white font-bold h-11 gap-2 text-sm shadow-md"
                >
                  <CheckCircle2 className="h-4 w-4" />
                  Close Ticket
                </Button>
              </Card>
            )}

            {/* Ticket Discussion Chat (Telegram / WhatsApp Styled) */}
            <TicketChatSection ticket={ticket} auth={auth} />

            {ticket.description && (
              <Card className="overflow-hidden border-none shadow-md">
                <CardHeader className="bg-slate-50/50 dark:bg-slate-900/50 border-b">
                  <div className="flex items-center gap-2">
                    <MessageSquare className="h-5 w-5 text-primary" />
                    <CardTitle className="text-lg">Description</CardTitle>
                  </div>
                </CardHeader>
                <CardContent className="pt-6">
                  <p className="whitespace-pre-wrap text-base font-bold leading-relaxed text-emerald-700 dark:text-emerald-400">
                    {ticket.description}
                  </p>
                </CardContent>
              </Card>
            )}

            {isTelegramRequest && (
              <Card className="overflow-hidden border shadow-md bg-gradient-to-br from-blue-50/60 via-background to-sky-50/30 border-blue-200/80 dark:border-blue-900/50 dark:from-blue-950/20 dark:via-background dark:to-sky-950/20">
                <CardHeader className="bg-blue-50/40 dark:bg-blue-950/30 border-b border-blue-100 dark:border-blue-900/40 pb-3">
                  <div className="flex items-center justify-between">
                    <div className="flex items-center gap-2.5">
                      <div className="flex h-9 w-9 items-center justify-center rounded-xl bg-gradient-to-br from-blue-500 to-sky-400 text-white shadow-sm">
                        <MessageCircle className="h-5 w-5" />
                      </div>
                      <div>
                        <CardTitle className="text-base font-bold text-foreground">
                          Telegram Group Service
                        </CardTitle>
                        <CardDescription className="text-xs">
                          {ticket.telegram_group
                            ? 'Official Telegram group registered for this request'
                            : 'Telegram group creation request'}
                        </CardDescription>
                      </div>
                    </div>
                    {ticket.telegram_group ? (
                      <Badge className="bg-emerald-100 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300 border-emerald-300">
                        Registered
                      </Badge>
                    ) : (
                      <Badge variant="outline" className="border-blue-300 text-blue-700 dark:text-blue-300">
                        Pending Registration
                      </Badge>
                    )}
                  </div>
                </CardHeader>
                <CardContent className="pt-4 space-y-4">
                  {ticket.telegram_group ? (
                    <div className="space-y-3">
                      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3 p-3.5 rounded-xl border border-slate-200 dark:border-slate-800 bg-background/80 shadow-xs">
                        <div>
                          <p className="text-[11px] text-muted-foreground uppercase tracking-wider font-bold">Group Name</p>
                          <p className="font-bold text-base text-foreground mt-0.5">{ticket.telegram_group.name}</p>
                          <div className="flex items-center gap-2 mt-1">
                            <Badge variant="secondary" className="text-[10px]">
                              {ticket.telegram_group.group_type}
                            </Badge>
                            {ticket.telegram_group.chat_id && (
                              <span className="text-xs font-mono text-muted-foreground">ID: {ticket.telegram_group.chat_id}</span>
                            )}
                          </div>
                        </div>
                        {ticket.telegram_group.invite_link && (
                          <div className="flex items-center gap-2 shrink-0">
                            <Button
                              size="sm"
                              variant="outline"
                              onClick={() => {
                                navigator.clipboard.writeText(ticket.telegram_group!.invite_link!);
                                toast.success('Invite link copied to clipboard!');
                              }}
                              className="gap-1.5 text-xs font-semibold"
                            >
                              <Copy className="h-3.5 w-3.5" />
                              Copy Link
                            </Button>
                            <Button
                              size="sm"
                              asChild
                              className="gap-1.5 bg-blue-600 hover:bg-blue-700 text-white font-semibold text-xs"
                            >
                              <a href={ticket.telegram_group.invite_link} target="_blank" rel="noopener noreferrer">
                                <ExternalLink className="h-3.5 w-3.5" />
                                Open Group
                              </a>
                            </Button>
                          </div>
                        )}
                      </div>
                      {(abilities.canManageTelegram || abilities.hasManagerPower) && (
                        <div className="flex justify-end pt-1">
                          <Link
                            href="/telecom/telegram-groups"
                            className="text-xs font-semibold text-blue-600 hover:underline dark:text-blue-400"
                          >
                            Manage in Telecom Module →
                          </Link>
                        </div>
                      )}
                    </div>
                  ) : (
                    <div className="space-y-3">
                      <p className="text-xs text-muted-foreground leading-relaxed">
                        {abilities.canManageTelegram || abilities.canUpdateStatus || abilities.hasManagerPower
                          ? 'This ticket requests a new Telegram Group. As authorized staff, you can click below to automatically pre-fill the Telecom registration form and register the group with its invite link and QR code.'
                          : 'Your Telegram Group creation request is in progress with the IT / Telecom department. Once configured, your invite link and QR code will appear here.'}
                      </p>
                      {(abilities.canManageTelegram || abilities.canUpdateStatus || abilities.hasManagerPower) && (
                        <div className="pt-1">
                          <Button asChild className="gap-2 bg-blue-600 hover:bg-blue-700 text-white font-bold shadow-sm">
                            <Link href={`/telecom/telegram-groups/create?ticket_id=${ticket.id}`}>
                              <MessageCircle className="h-4 w-4" />
                              Create Telegram Group from Ticket
                            </Link>
                          </Button>
                        </div>
                      )}
                    </div>
                  )}
                </CardContent>
              </Card>
            )}

            {(ticket.image_url || ticket.image_path) && (
              <Card className="overflow-hidden border-none shadow-md">
                <CardHeader className="bg-slate-50/50 dark:bg-slate-900/50 border-b">
                  <div className="flex items-center justify-between">
                    <div className="flex items-center gap-2">
                      <Tag className="h-5 w-5 text-primary" />
                      <CardTitle className="text-lg">Attached Photo</CardTitle>
                    </div>
                    <a
                      href={ticket.image_url || `/storage/${ticket.image_path}`}
                      target="_blank"
                      rel="noopener noreferrer"
                      className="text-xs font-semibold text-blue-600 hover:text-blue-800 flex items-center gap-1"
                    >
                      View Full Image ↗
                    </a>
                  </div>
                </CardHeader>
                <CardContent className="pt-4 flex justify-center bg-slate-900/5 p-4 rounded-b-lg">
                  <img
                    src={ticket.image_url || `/storage/${ticket.image_path}`}
                    alt="Ticket Attachment"
                    className="max-h-96 w-auto rounded-lg object-contain border border-slate-200 shadow-sm"
                  />
                </CardContent>
              </Card>
            )}

            {ticket.product_requests && ticket.product_requests.length > 0 && (
              <>
                <Card className="border-none shadow-md overflow-hidden bg-primary/5 border border-primary/10">
                  <CardHeader className="pb-3 border-b border-primary/10 bg-primary/10">
                    <div className="flex items-center justify-between">
                      <div className="flex items-center gap-2">
                        <ShoppingBag className="h-5 w-5 text-primary" />
                        <CardTitle className="text-base font-bold">
                          {ticket.product_requests.some(r => r.spare_part) ? 'Requested Spare Parts' : 'Requested Products'}
                        </CardTitle>
                      </div>
                      <span className="text-xs font-bold bg-primary text-primary-foreground px-2 py-0.5 rounded-full">
                        {ticket.product_requests.length} Items
                      </span>
                    </div>
                  </CardHeader>
                  <CardContent className="pt-4 flex flex-col sm:flex-row gap-3">
                    <Button
                      variant="default"
                      className="flex-1 h-11 font-bold shadow-sm"
                      onClick={() => setIsProductsModalOpen(true)}
                    >
                      <ShoppingBag className="mr-2 h-4 w-4" />
                      View Detailed List
                    </Button>

                    <Button asChild variant="outline" className="flex-1 h-11 border-primary/20 bg-background hover:bg-muted text-primary font-bold shadow-sm">
                      <a href={route('tickets.download-products', ticket.id)}>
                        <Download className="mr-2 h-4 w-4" />
                        Download PDF
                      </a>
                    </Button>
                  </CardContent>
                </Card>

                <Dialog open={isProductsModalOpen} onOpenChange={setIsProductsModalOpen}>
                  <DialogContent className="sm:max-w-5xl max-h-[85vh] overflow-hidden flex flex-col p-0">
                    <DialogHeader className="p-6 border-b bg-muted/30">
                      <DialogTitle className="flex items-center gap-2">
                        <ShoppingBag className="h-5 w-5 text-primary" />
                        {ticket.product_requests?.some(r => r.spare_part) ? 'Requested Spare Parts' : 'Requested Products'}
                      </DialogTitle>
                      <DialogDescription>
                        Items requested for Ticket #{ticket.id}
                      </DialogDescription>
                    </DialogHeader>
                    <div className="flex-1 overflow-y-auto">
                      <table className="w-full text-sm border-collapse">
                        <thead className="bg-muted/50 border-b sticky top-0 z-10">
                          <tr>
                            <th className="px-6 py-3 text-left font-semibold border-r w-1/4">Category</th>
                            <th className="px-6 py-3 text-left font-semibold">Product</th>
                            <th className="px-6 py-3 text-right font-semibold">Quantity</th>
                          </tr>
                        </thead>
                        <tbody className="divide-y text-[13px]">
                          {Object.entries(groupedProducts).map(([category, products]) => (
                            <React.Fragment key={category}>
                              {products.map((req, idx) => (
                                <tr key={req.id} className="hover:bg-muted/5 transition-colors group">
                                  {idx === 0 && (
                                    <td
                                      rowSpan={products.length}
                                      className="px-6 py-4 align-top border-r bg-muted/20"
                                    >
                                      <div className="flex flex-col gap-1 mt-1">
                                        <span className="text-[10px] font-extrabold uppercase tracking-widest text-foreground leading-tight">
                                          {category}
                                        </span>
                                      </div>
                                    </td>
                                  )}
                                  <td className="px-6 py-4">
                                    <div className="flex flex-col gap-0.5">
                                      <span className="font-bold text-foreground">
                                        {req.spare_part ? req.spare_part.name : (req.product?.product_name || 'Unknown Item')}
                                      </span>
                                      {(req.spare_part?.article_code || req.product?.product_code) && (
                                        <span className="text-[11px] font-mono text-muted-foreground">
                                          Code: {req.spare_part?.article_code || req.product?.product_code}
                                        </span>
                                      )}
                                    </div>
                                  </td>
                                  <td className="px-6 py-4 text-right">
                                    <div className="flex flex-col items-end">
                                      <span className="text-sm font-black text-primary">
                                        {req.quantity}
                                      </span>
                                      {req.uom && (
                                        <span className="text-[10px] font-medium text-muted-foreground uppercase">
                                          {req.uom}
                                        </span>
                                      )}
                                    </div>
                                  </td>
                                </tr>
                              ))}
                            </React.Fragment>
                          ))}
                        </tbody>
                      </table>
                    </div>
                    {abilities.hasManagerPower && (
                      <DialogFooter className="p-4 border-t bg-muted/30">
                        <Button asChild variant="default" className="w-full sm:w-auto">
                          <a href={route('tickets.download-products', ticket.id)}>
                            <Download className="mr-2 h-4 w-4" />
                            Download PDF Version
                          </a>
                        </Button>
                      </DialogFooter>
                    )}
                  </DialogContent>
                </Dialog>
              </>
            )}

            <Card className="border-none shadow-md">
              <CardHeader className="border-b">
                <div className="flex items-center gap-2">
                  <History className="h-5 w-5 text-primary" />
                  <CardTitle className="text-lg">Activity History</CardTitle>
                </div>
              </CardHeader>
              <CardContent className="pt-6">
                <div className="relative space-y-4 before:absolute before:inset-y-0 before:left-[17px] before:w-0.5 before:bg-muted">
                  {activityLogs.length > 0 ? (
                    activityLogs.map((log) => (
                      <div key={log.id} className="relative pl-10">
                        <div className="absolute left-0 top-1 flex h-9 w-9 items-center justify-center rounded-full bg-background border shadow-sm">
                          {getActionIcon(log.action)}
                        </div>
                        <div className="flex flex-col rounded-lg border bg-card p-3 shadow-sm">
                          <div className="flex items-center justify-between gap-2 mb-1">
                            <span className="font-semibold text-sm capitalize">{log.action.replace('_', ' ')}</span>
                            <span className="text-xs text-muted-foreground flex items-center gap-1">
                              <Calendar className="h-3 w-3" />
                              {new Date(log.created_at).toLocaleString()}
                            </span>
                          </div>
                          <div className="text-sm text-muted-foreground">
                            {log.user?.name ? (
                              <span className="font-medium text-foreground">{log.user.name}</span>
                            ) : (
                              <span className="italic">System</span>
                            )}
                            {log.reason && (
                              <div className="mt-2 text-xs italic bg-muted/50 p-2 rounded border-l-2 border-primary/50">
                                "{log.reason}"
                              </div>
                            )}
                            {log.old_status && log.new_status && (
                              <div className="mt-1 flex items-center gap-2 text-xs">
                                <span className="text-muted-foreground">Status:</span>
                                <span className="px-1.5 py-0.5 rounded bg-muted">{log.old_status}</span>
                                <ChevronRight className="h-3 w-3" />
                                <span className="px-1.5 py-0.5 rounded bg-primary/10 text-primary font-medium">{log.new_status}</span>
                              </div>
                            )}
                            {log.action === 'priority_updated' && log.meta && (
                              <div className="mt-1 flex items-center gap-2 text-xs text-muted-foreground">
                                <span>Priority changed from</span>
                                <span className="font-bold uppercase">{(log.meta as any).old_priority}</span>
                                <ChevronRight className="h-3 w-3" />
                                <span className="font-bold uppercase text-foreground">{(log.meta as any).new_priority}</span>
                              </div>
                            )}
                            {log.action === 'created' && (log.meta as any)?.priority && (
                              <div className="mt-1 text-xs text-muted-foreground">
                                Set with <span className="font-bold uppercase">{(log.meta as any).priority}</span> priority
                              </div>
                            )}
                          </div>
                        </div>
                      </div>
                    ))
                  ) : (
                    <div className="text-center py-6 text-muted-foreground italic text-sm">No activity recorded yet.</div>
                  )}
                </div>
              </CardContent>
            </Card>

            {/* Rating Result Card - visible to everyone when rated */}
            {ticket.ratings && ticket.ratings.length > 0 && (
              <Card className="border-none shadow-md overflow-hidden">
                <CardHeader className="border-b bg-yellow-50/50 dark:bg-yellow-900/10 pb-3">
                  <div className="flex items-center gap-2">
                    <Star className="h-5 w-5 text-yellow-500 fill-yellow-500" />
                    <CardTitle className="text-lg">Service Rating</CardTitle>
                  </div>
                </CardHeader>
                <CardContent className="pt-6">
                  {(() => {
                    const rawStars = ticket.ratings[0].stars;
                    const displayStars = rawStars > 5 ? Math.round(rawStars / 3) : rawStars;
                    return (
                      <div className="flex flex-col items-center gap-3">
                        <div className="flex items-center gap-1">
                          {[1, 2, 3, 4, 5].map((n) => (
                            <Star
                              key={n}
                              className={`h-8 w-8 ${displayStars >= n ? 'fill-yellow-400 text-yellow-400' : 'text-gray-200 fill-gray-200'}`}
                            />
                          ))}
                        </div>
                        <span className="text-2xl font-bold text-yellow-600">
                          {displayStars} <span className="text-base font-normal text-muted-foreground">/ 5</span>
                        </span>
                        {ticket.ratings[0].comment && (
                          <div className="w-full mt-2 bg-muted/40 rounded-lg p-4 border border-yellow-100">
                            <p className="text-sm text-muted-foreground italic text-center">
                              "{ticket.ratings[0].comment}"
                            </p>
                          </div>
                        )}
                      </div>
                    );
                  })()}
                </CardContent>
              </Card>
            )}
          </div>
        </div>
        )}
      </div>

      {/* Rejection Reason Modal */}
      <Dialog open={isRejectModalOpen} onOpenChange={setIsRejectModalOpen}>
        <DialogContent className="sm:max-w-md">
          <DialogHeader>
            <DialogTitle>Reason for Rejection</DialogTitle>
            <DialogDescription>
              Please provide a clear reason why this request or completion is being rejected. This will be visible in the activity history.
            </DialogDescription>
          </DialogHeader>
          <div className="py-4">
            <Label htmlFor="reject-reason" className="sr-only">Reason</Label>
            <Textarea
              id="reject-reason"
              placeholder="Enter rejection reason here..."
              value={rejectReason}
              onChange={(e) => setRejectReason(e.target.value)}
              className="min-h-[120px]"
              autoFocus
            />
          </div>
          <DialogFooter className="flex sm:justify-between gap-2">
            <Button variant="ghost" onClick={() => setIsRejectModalOpen(false)} className="flex-1 sm:flex-none">
              Cancel
            </Button>
            <Button
              variant="destructive"
              onClick={confirmRejection}
              className="flex-1 sm:flex-none bg-red-600 hover:bg-red-700 font-bold"
              disabled={!rejectReason.trim()}
            >
              Confirm Rejection
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      {/* Hold / Escalate Reason Modal */}
      <Dialog open={statusReasonModal !== null} onOpenChange={(open) => { if (!open) { setStatusReasonModal(null); setStatusReason(''); } }}>
        <DialogContent className="sm:max-w-md">
          <DialogHeader>
            <DialogTitle className="flex items-center gap-2">
              {statusReasonModal === 'hold' ? (
                <>
                  <Pause className="h-5 w-5 text-amber-600" />
                  Put Ticket On Hold
                </>
              ) : (
                <>
                  <AlertTriangle className="h-5 w-5 text-orange-600" />
                  Escalate Ticket
                </>
              )}
            </DialogTitle>
            <DialogDescription>
              {statusReasonModal === 'hold'
                ? 'Please provide the reason for putting this ticket on hold.'
                : 'Please provide the reason for escalating this ticket. After escalating, you can assign another employee to handle it.'}
            </DialogDescription>
          </DialogHeader>
          <div className="py-4">
            <Label htmlFor="workflow-status-reason" className="sr-only">Reason</Label>
            <Textarea
              id="workflow-status-reason"
              placeholder={statusReasonModal === 'hold' ? 'Enter hold reason...' : 'Enter escalation reason...'}
              value={statusReason}
              onChange={(e) => setStatusReason(e.target.value)}
              className="min-h-[120px]"
              autoFocus
            />
          </div>
          <DialogFooter className="flex sm:justify-between gap-2">
            <Button
              variant="ghost"
              onClick={() => {
                setStatusReasonModal(null);
                setStatusReason('');
              }}
              className="flex-1 sm:flex-none"
            >
              Cancel
            </Button>
            <Button
              onClick={() => {
                if (!statusReasonModal || !statusReason.trim()) return;
                submitDirectStatus(statusReasonModal, statusReason.trim());
              }}
              className={`flex-1 sm:flex-none font-bold text-white ${
                statusReasonModal === 'hold'
                  ? 'bg-amber-600 hover:bg-amber-700'
                  : 'bg-orange-600 hover:bg-orange-700'
              }`}
              disabled={!statusReason.trim() || submittingWorkflow}
            >
              {submittingWorkflow
                ? 'Saving...'
                : statusReasonModal === 'hold'
                ? 'Confirm Hold'
                : 'Confirm Escalation'}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      {/* System Success Modal ("System Toaster") */}
      <SuccessModal
        open={successModal.open}
        onClose={() => setSuccessModal({ open: false })}
        title={successModal.title}
        description={successModal.description}
        status={successModal.status}
        assigneeName={successModal.assigneeName}
      />

      {/* Rating Modal */}
      <Dialog open={isRatingModalOpen} onOpenChange={setIsRatingModalOpen}>
        <DialogContent
          className="sm:max-w-md"
          onPointerDownOutside={(e) => e.preventDefault()}
          onInteractOutside={(e) => e.preventDefault()}
          onEscapeKeyDown={(e) => e.preventDefault()}
        >
          <DialogHeader className="flex flex-col items-center gap-2 pt-4">
            <div className="flex h-12 w-12 items-center justify-center rounded-full bg-yellow-100 mb-2">
              <Star className="h-6 w-6 text-yellow-600 fill-yellow-600" />
            </div>
            <DialogTitle className="text-xl text-center">Rate Service Quality</DialogTitle>
            <DialogDescription className="text-center">
              Please take a moment to rate the quality of service provided for this ticket.
              Your feedback helps us improve our support.
            </DialogDescription>
          </DialogHeader>

          <div className="py-6 space-y-6">
            <div className="flex flex-col items-center gap-3">
              <span className="text-sm font-medium text-muted-foreground">How would you rate the resolution?</span>
              <div className="flex items-center gap-2">
                {[1, 2, 3, 4, 5].map((star) => (
                  <button
                    key={star}
                    type="button"
                    onClick={() => setRatingData('stars', star)}
                    className="transition-transform hover:scale-110 active:scale-95"
                  >
                    <Star
                      className={`h-10 w-10 ${ratingData.stars >= star
                        ? 'fill-yellow-400 text-yellow-400'
                        : 'text-gray-200 fill-gray-200'
                        }`}
                    />
                  </button>
                ))}
              </div>
              <span className="text-sm font-bold text-yellow-700">
                {ratingData.stars === 0 ? 'Select a rating' : `${ratingData.stars} / 5 Stars`}
              </span>
            </div>

            <div className="space-y-2">
              <span className="text-sm font-medium text-muted-foreground">Any additional comments? (Optional)</span>
              <Textarea
                placeholder="Share your experience..."
                className="min-h-[100px] resize-none"
                value={ratingData.comment || ''}
                onChange={(e) => setRatingData('comment', e.target.value)}
              />
            </div>
          </div>

          <DialogFooter className="sm:justify-center">
            <Button
              type="button"
              className="w-full bg-yellow-500 hover:bg-yellow-600 text-black font-bold"
              onClick={submitRating}
              disabled={ratingProcessing || ratingData.stars === 0}
            >
              Submit Feedback
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      {/* Update Case Modal */}
      <Dialog open={isUpdateModalOpen} onOpenChange={setIsUpdateModalOpen}>
        <DialogContent className="sm:max-w-md p-6 bg-background rounded-xl border shadow-xl">
          <DialogHeader className="pb-2 border-b">
            <DialogTitle className="text-xl font-bold flex items-center gap-2">
              <CheckCircle2 className="size-5 text-primary" />
              Update Case
            </DialogTitle>
          </DialogHeader>

          <form onSubmit={handleQuickUpdateSubmit} className="space-y-4 pt-3">
            {/* Progress / Status dropdown */}
            <div className="space-y-1.5">
              <label className="text-sm font-semibold text-foreground/80">Progress / Status</label>
              <select
                className="w-full h-11 rounded-lg border border-input bg-background px-3 py-2 text-sm font-medium focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                value={updateData.status}
                onChange={(e) => setUpdateData('status', e.target.value)}
              >
                {remainingStatuses.length === 0 ? (
                  <option value="">No other status transitions available</option>
                ) : (
                  remainingStatuses.map((s) => (
                    <option key={s} value={s}>
                      {s.split('_').map((w) => w.charAt(0).toUpperCase() + w.slice(1)).join(' ')}
                    </option>
                  ))
                )}
              </select>
              {updateErrors.status && <p className="text-xs text-red-500">{updateErrors.status}</p>}
            </div>

            {/* Assignee selection */}
            <div className="space-y-1.5">
              <div className="flex items-center justify-between">
                <label className="text-sm font-semibold text-foreground/80">Assignee</label>
                {!abilities.canAssign && (
                  <span className="text-[10px] font-bold text-amber-800 bg-amber-100 border border-amber-300 px-2 py-0.5 rounded flex items-center gap-1">
                    <Lock className="size-3" /> Manager Only
                  </span>
                )}
              </div>

              {!abilities.canAssign ? (
                <div className="p-3 bg-slate-100 rounded-lg text-xs text-slate-700 border border-slate-200 flex items-center gap-2.5">
                  <Lock className="size-4 text-slate-400 shrink-0" />
                  <span className="font-semibold truncate">
                    {currentAssignment?.assignee?.name
                      ? `${currentAssignment.assignee.name} ${currentAssignment.assignee.email ? `(${currentAssignment.assignee.email})` : ''}`
                      : 'Unassigned (Manager assignment required)'}
                  </span>
                </div>
              ) : (
                <select
                  className="w-full h-11 rounded-lg border border-input bg-background px-3 py-2 text-sm font-medium focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                  value={updateData.assigned_to}
                  onChange={(e) => setUpdateData('assigned_to', e.target.value)}
                >
                  <option value="">Select staff member...</option>
                  {currentAssignment?.assignee && !staffOptions.some((s) => s.id === currentAssignment.assignee?.id) && (
                    <option value={currentAssignment.assignee.id} disabled>
                      {currentAssignment.assignee.name}{currentAssignment.assignee.email ? ` (${currentAssignment.assignee.email})` : ''}
                    </option>
                  )}
                  {staffOptions.map((s) => (
                    <option key={s.id} value={s.id}>
                      {s.name} ({s.email})
                    </option>
                  ))}
                </select>
              )}
              {updateErrors.assigned_to && <p className="text-xs text-red-500">{updateErrors.assigned_to}</p>}
            </div>

            {/* Comment / Reason */}
            <div className="space-y-1.5">
              <label className="text-sm font-semibold text-foreground/80">Comment / Reason</label>
              <Textarea
                placeholder="Add update note or reason..."
                value={updateData.comment}
                onChange={(e) => setUpdateData('comment', e.target.value)}
                className="min-h-[90px] border-input rounded-lg text-sm placeholder:text-muted-foreground focus-visible:ring-2 focus-visible:ring-primary"
              />
              {(updateErrors.comment || (updateErrors as any).reason) && (
                <p className="text-xs font-semibold text-red-500">{updateErrors.comment || (updateErrors as any).reason}</p>
              )}
            </div>

            <div className="flex items-center gap-3 pt-2">
              <Button
                type="button"
                variant="outline"
                onClick={() => setIsUpdateModalOpen(false)}
                className="flex-1 h-10 font-semibold border-input hover:bg-slate-100 rounded-lg"
              >
                Cancel
              </Button>
              <Button
                type="submit"
                disabled={updatingQuick}
                className="flex-1 h-10 font-bold bg-primary text-primary-foreground hover:bg-primary/90 transition-colors rounded-lg shadow-sm"
              >
                {updatingQuick ? 'Saving...' : 'Update Case'}
              </Button>
            </div>
          </form>
        </DialogContent>
      </Dialog>
    </AppLayout>
  );
}

const HIRING_ACTION_OPTIONS = [
  'Agency contacted',
  'Posted on LinkedIn',
  'Posted on Afriwork',
  'Posted on Ethiojobs',
  'Other',
];

function HiringTicketView({
  ticket,
  currentAssignment,
  activityLogs,
  canRecord,
  actionData,
  setActionData,
  onSubmit,
  processing,
  errors,
}: {
  ticket: Ticket;
  currentAssignment?: { assignee?: { id: number; name: string; email?: string } } | null;
  activityLogs: Activity[];
  canRecord: boolean;
  actionData: { action_taken: string; other_detail: string; remark: string; expected_date: string };
  setActionData: (key: 'action_taken' | 'other_detail' | 'remark' | 'expected_date', value: string) => void;
  onSubmit: (e: React.FormEvent) => void;
  processing: boolean;
  errors: Record<string, string | undefined>;
}) {
  const overviewItems: { label: string; value: React.ReactNode }[] = [
    { label: 'Branch', value: ticket.beneficiary_branch?.name ?? ticket.beneficiaryBranch?.name ?? '—' },
    { label: 'Department', value: ticket.beneficiary_department?.name ?? ticket.beneficiaryDepartment?.name ?? '—' },
    { label: 'Position', value: ticket.title || '—' },
    { label: 'Experience', value: ticket.experience || '—' },
    {
      label: 'Preferred Start Date',
      value: ticket.preferred_deadline ? new Date(ticket.preferred_deadline).toLocaleDateString() : '—',
    },
    { label: 'Category', value: ticket.main_category?.name ?? ticket.mainCategory?.name ?? '—' },
    { label: 'Status', value: <StatusBadge status={ticket.status} /> },
  ];

  const actions = ticket.hiring_actions ?? [];

  return (
    <div className="grid grid-cols-1 items-start gap-3 lg:grid-cols-5">
      <Card className="border shadow-sm lg:col-span-3">
        <CardHeader className="border-b px-4 py-2.5">
          <CardTitle className="flex items-center gap-2 text-sm font-bold">
            <Clock className="h-4 w-4 text-primary" />
            Overview
          </CardTitle>
        </CardHeader>
        <CardContent className="px-4 py-2">
          <div className="grid grid-cols-1 sm:grid-cols-2">
            {overviewItems.map((item) => (
              <div key={item.label} className="flex items-center gap-2 border-b border-slate-100 py-2 pr-4 last:border-b-0 sm:[&:nth-last-child(-n+2)]:border-b-0">
                <Tag className="h-3.5 w-3.5 shrink-0 text-muted-foreground" />
                <span className="w-36 shrink-0 text-xs text-muted-foreground">{item.label}</span>
                <div className="min-w-0 text-sm font-medium text-foreground">{item.value}</div>
              </div>
            ))}
          </div>
        </CardContent>
      </Card>

      <Card className="border shadow-sm lg:col-span-2">
        <CardHeader className="border-b bg-primary/5 px-4 py-2.5">
          <CardTitle className="flex items-center gap-2 text-sm font-bold">
            <User className="h-4 w-4 text-primary" />
            Stakeholders
          </CardTitle>
        </CardHeader>
        <CardContent className="space-y-3 px-4 py-3">
          <div>
            <p className="text-[10px] font-semibold uppercase tracking-wider text-muted-foreground">Requestor</p>
            <p className="text-sm font-semibold leading-tight">{ticket.requestor_full_name ?? 'Unknown User'}</p>
            <p className="mt-1 text-xs text-muted-foreground">
              {ticket.requestor_department?.name ?? 'No Department'}
              {' · '}
              {ticket.requestor_branch?.name ?? 'No Branch'}
              {' · '}
              {ticket.requestor_phone ?? 'No contact info'}
            </p>
          </div>
          <Separator />
          <div>
            <p className="text-[10px] font-semibold uppercase tracking-wider text-muted-foreground">Current Assignee</p>
            {currentAssignment?.assignee ? (
              <p className="flex items-center gap-2 text-sm font-semibold">
                <span className="h-2 w-2 rounded-full bg-green-500"></span>
                {currentAssignment.assignee.name}
              </p>
            ) : (
              <p className="text-sm font-medium italic text-orange-600">Unassigned</p>
            )}
          </div>
        </CardContent>
      </Card>

      <Card className="border shadow-sm lg:col-span-3">
        <CardHeader className="border-b px-4 py-2.5">
          <CardTitle className="text-sm font-bold">Actions</CardTitle>
        </CardHeader>
        <CardContent className="space-y-3 px-4 py-3">
          {canRecord && (
            <form onSubmit={onSubmit} className="space-y-2">
              <div className="grid grid-cols-1 gap-2 sm:grid-cols-2">
                <div className="space-y-1">
                  <Label className="text-xs">Actions Taken</Label>
                  <Select value={actionData.action_taken} onValueChange={(value) => setActionData('action_taken', value)}>
                    <SelectTrigger className="h-9">
                      <SelectValue placeholder="Select an action" />
                    </SelectTrigger>
                    <SelectContent>
                      {HIRING_ACTION_OPTIONS.map((option) => (
                        <SelectItem key={option} value={option}>
                          {option}
                        </SelectItem>
                      ))}
                    </SelectContent>
                  </Select>
                  {errors.action_taken && <p className="text-xs text-red-600">{errors.action_taken}</p>}
                </div>
                <div className="space-y-1">
                  <Label className="text-xs">Expected Date</Label>
                  <Input
                    type="date"
                    className="h-9"
                    value={actionData.expected_date}
                    onChange={(e) => setActionData('expected_date', e.target.value)}
                  />
                  {errors.expected_date && <p className="text-xs text-red-600">{errors.expected_date}</p>}
                </div>
              </div>

              {actionData.action_taken === 'Other' && (
                <div className="space-y-1">
                  <Label className="text-xs">Specify</Label>
                  <Input
                    className="h-9"
                    value={actionData.other_detail}
                    onChange={(e) => setActionData('other_detail', e.target.value)}
                    placeholder="Describe the other action"
                  />
                  {errors.other_detail && <p className="text-xs text-red-600">{errors.other_detail}</p>}
                </div>
              )}

              <div className="space-y-1">
                <Label className="text-xs">Remark</Label>
                <Textarea
                  rows={2}
                  value={actionData.remark}
                  onChange={(e) => setActionData('remark', e.target.value)}
                  placeholder="Add a remark"
                />
                {errors.remark && <p className="text-xs text-red-600">{errors.remark}</p>}
              </div>

              <Button type="submit" size="sm" disabled={processing}>
                Save action
              </Button>
            </form>
          )}

          <div className="divide-y rounded-md border">
            {actions.length === 0 ? (
              <p className="px-3 py-2 text-sm italic text-muted-foreground">No actions recorded yet.</p>
            ) : (
              actions.map((entry) => (
                <div key={entry.id} className="px-3 py-2">
                  <div className="flex items-baseline justify-between gap-3">
                    <p className="text-sm font-semibold">
                      {entry.action_taken === 'Other' && entry.other_detail
                        ? `Other: ${entry.other_detail}`
                        : entry.action_taken}
                    </p>
                    <p className="shrink-0 text-[11px] text-muted-foreground">
                      {new Date(entry.created_at).toLocaleString()}
                      {entry.user?.name ? ` · ${entry.user.name}` : ''}
                    </p>
                  </div>
                  {entry.remark && (
                    <p className="mt-0.5 whitespace-pre-wrap text-sm text-foreground">{entry.remark}</p>
                  )}
                  {entry.expected_date && (
                    <p className="text-[11px] text-muted-foreground">
                      Expected {new Date(entry.expected_date).toLocaleDateString()}
                    </p>
                  )}
                </div>
              ))
            )}
          </div>
        </CardContent>
      </Card>

      <Card className="border shadow-sm lg:col-span-2">
        <CardHeader className="border-b px-4 py-2.5">
          <CardTitle className="flex items-center gap-2 text-sm font-bold">
            <History className="h-4 w-4 text-primary" />
            Activity History
          </CardTitle>
        </CardHeader>
        <CardContent className="max-h-[28rem] overflow-y-auto px-4 py-3">
          <div className="relative space-y-2 before:absolute before:inset-y-0 before:left-[11px] before:w-px before:bg-muted">
            {activityLogs.length > 0 ? (
              activityLogs.map((log) => (
                <div key={log.id} className="relative pl-8">
                  <div className="absolute left-0 top-1 flex h-6 w-6 items-center justify-center rounded-full border bg-background [&_svg]:h-3 [&_svg]:w-3">
                    {getActionIcon(log.action)}
                  </div>
                  <div className="rounded-md border bg-card px-2.5 py-1.5">
                    <div className="flex items-center justify-between gap-2">
                      <span className="text-xs font-semibold capitalize">{log.action.replace('_', ' ')}</span>
                      <span className="text-[11px] text-muted-foreground">{new Date(log.created_at).toLocaleString()}</span>
                    </div>
                    <p className="text-xs text-muted-foreground">
                      {log.user?.name ?? 'System'}
                      {log.old_status && log.new_status ? ` · ${log.old_status} → ${log.new_status}` : ''}
                    </p>
                    {log.reason && (
                      <p className="mt-1 text-xs italic text-muted-foreground">"{log.reason}"</p>
                    )}
                  </div>
                </div>
              ))
            ) : (
              <p className="py-2 text-center text-sm italic text-muted-foreground">No activity recorded yet.</p>
            )}
          </div>
        </CardContent>
      </Card>
    </div>
  );
}

function getActionIcon(action: string) {
  switch (action) {
    case 'created': return <MessageSquare className="h-4 w-4 text-primary" />;
    case 'status_changed': return <Clock className="h-4 w-4 text-blue-500" />;
    case 'assigned': return <UserPlus className="h-4 w-4 text-purple-500" />;
    case 'rated': return <Star className="h-4 w-4 text-yellow-500 fill-yellow-500" />;
    case 'done': return <CheckCircle2 className="h-4 w-4 text-green-500" />;
    case 'rejected': return <AlertCircle className="h-4 w-4 text-red-500" />;
    case 'approved': return <CheckCircle2 className="h-4 w-4 text-blue-600" />;
    case 'closed': return <CheckCircle2 className="h-4 w-4 text-indigo-500" />;
    case 'asset_updated': return <Tag className="h-4 w-4 text-teal-500" />;
    case 'deadline_updated': return <Calendar className="h-4 w-4 text-orange-500" />;
    case 'priority_updated': return <AlertCircle className="h-4 w-4 text-red-500" />;
    default: return <Clock className="h-4 w-4 text-gray-400" />;
  }
}

function getSeverityClass(severity: string) {
  switch (severity.toLowerCase()) {
    case 'critical': return 'text-red-600 bg-red-50 px-2 py-0.5 rounded border border-red-100 uppercase text-[10px]';
    case 'high': return 'text-orange-600 bg-orange-50 px-2 py-0.5 rounded border border-orange-100 uppercase text-[10px]';
    case 'medium': return 'text-blue-600 bg-blue-50 px-2 py-0.5 rounded border border-blue-100 uppercase text-[10px]';
    default: return 'text-gray-600 bg-gray-50 px-2 py-0.5 rounded border border-gray-100 uppercase text-[10px]';
  }
}

function TicketChatSection({ ticket, auth }: { ticket: any; auth: any }) {
  const currentUserId = auth?.user?.id;
  const chatScrollRef = React.useRef<HTMLDivElement>(null);
  const [inputMessage, setInputMessage] = React.useState('');
  const [messages, setMessages] = React.useState<any[]>([]);

  React.useEffect(() => {
    const logs = (ticket.activity_logs || []).filter(
      (l: any) => l.action === 'chat_comment' || l.action === 'commented' || (l.action === 'status_changed' && l.reason) || l.reason
    );
    setMessages(logs);
  }, [ticket.activity_logs]);

  React.useEffect(() => {
    if (chatScrollRef.current) {
      chatScrollRef.current.scrollTop = chatScrollRef.current.scrollHeight;
    }
  }, [messages]);

  const handleSendMessage = (e: React.FormEvent) => {
    e.preventDefault();
    const msg = inputMessage.trim();
    if (!msg) return;

    const newLog = {
      id: Date.now(),
      user_id: currentUserId,
      action: 'chat_comment',
      reason: msg,
      created_at: new Date().toISOString(),
      user: { id: currentUserId, name: auth?.user?.name || 'Me' },
    };

    setMessages((prev) => [...prev, newLog]);
    setInputMessage('');
    toast.success('Message sent! Participants notified via Telegram bot.');

    router.post(
      route('tickets.chat', ticket.id),
      { message: msg },
      {
        preserveScroll: true,
        onError: () => toast.error('Failed to send message.'),
      }
    );
  };

  return (
    <Card className="overflow-hidden border border-slate-200 dark:border-slate-800 shadow-sm rounded-xl bg-white dark:bg-slate-900">
      {/* Header */}
      <CardHeader className="bg-slate-50 dark:bg-slate-800/60 text-slate-800 dark:text-slate-100 p-2.5 px-4 flex flex-row items-center justify-between border-b border-slate-200/80 dark:border-slate-800">
        <div className="flex items-center gap-2">
          <MessageSquare className="h-4 w-4 text-blue-600 dark:text-blue-400" />
          <CardTitle className="text-xs font-bold text-slate-800 dark:text-slate-100">
            Ticket #{ticket.id} Discussion Chat
          </CardTitle>
        </div>
        <Badge variant="outline" className="text-[10px] px-2 py-0.5 border-slate-300 dark:border-slate-700 text-slate-600 dark:text-slate-300 font-medium">
          Telegram Synced
        </Badge>
      </CardHeader>

      {/* Chat Viewport */}
      <CardContent className="p-0">
        <div
          ref={chatScrollRef}
          className="h-[220px] overflow-y-auto p-3 space-y-2 bg-slate-50/50 dark:bg-slate-950/40"
        >
          {messages.length === 0 ? (
            <div className="flex flex-col items-center justify-center h-full text-center p-4 text-slate-400">
              <MessageSquare className="h-5 w-5 text-slate-300 mb-1" />
              <p className="text-xs font-medium text-slate-500">No comments yet. Type a message below to start.</p>
            </div>
          ) : (
            messages.map((log) => {
              const isOwn = (log.user_id && currentUserId && (Number(log.user_id) === Number(currentUserId))) || log.user?.name === 'Me';
              const senderName = isOwn ? 'You' : (log.user?.name || 'User');
              const formattedTime = new Date(log.created_at).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });

              return (
                <div
                  key={log.id}
                  className={`flex items-end gap-1.5 ${isOwn ? 'justify-end' : 'justify-start'}`}
                >
                  <div
                    className={`max-w-[85%] rounded-lg px-3 py-1.5 text-xs shadow-none border ${
                      isOwn
                        ? 'bg-blue-600 text-white border-blue-600 rounded-br-none'
                        : 'bg-white dark:bg-slate-800 text-slate-800 dark:text-slate-100 border-slate-200 dark:border-slate-700 rounded-bl-none'
                    }`}
                  >
                    {!isOwn && (
                      <span className="block font-semibold text-[10px] text-blue-600 dark:text-blue-400 mb-0.5">
                        {senderName}
                      </span>
                    )}
                    <p className="whitespace-pre-wrap break-words">{log.reason}</p>
                    <div className={`text-[9px] text-right mt-0.5 ${isOwn ? 'text-blue-100' : 'text-slate-400'}`}>
                      {formattedTime}
                    </div>
                  </div>
                </div>
              );
            })
          )}
        </div>

        {/* Chat Input Bar */}
        <form
          onSubmit={handleSendMessage}
          className="p-2 bg-white dark:bg-slate-900 border-t border-slate-200 dark:border-slate-800 flex items-center gap-2"
        >
          <Input
            value={inputMessage}
            onChange={(e) => setInputMessage(e.target.value)}
            placeholder="Type a message..."
            className="h-8 text-xs rounded-md border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-950 px-3 focus-visible:ring-blue-500 flex-1"
          />
          <Button
            type="submit"
            disabled={!inputMessage.trim()}
            size="sm"
            className="h-8 px-3 rounded-md bg-blue-600 hover:bg-blue-700 text-white font-semibold text-xs flex items-center gap-1 shrink-0"
          >
            <Send className="h-3 w-3" /> Send
          </Button>
        </form>
      </CardContent>
    </Card>
  );
}
