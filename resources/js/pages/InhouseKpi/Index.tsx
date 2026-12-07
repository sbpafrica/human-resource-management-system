import React, { useMemo, useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import AppLayout from '@/layouts/app-layout';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Badge } from '@/components/ui/badge';
import { Checkbox } from '@/components/ui/checkbox';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import {
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
} from '@/components/ui/card';
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select';
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from '@/components/ui/table';
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog';
import {
  Award,
  CheckCircle2,
  ClipboardCheck,
  Download,
  FileSpreadsheet,
  FileText,
  Layers,
  Pencil,
  Plus,
  Search,
  Shield,
  Trash2,
  AlertTriangle,
} from 'lucide-react';

interface StaffMember {
  staff_id: string;
  name: string;
  position: string | null;
  department: string | null;
  email: string | null;
}

interface KpiItem {
  kpi: string;
  weight: number; // decimal 0..1 (e.g. 0.15 = 15%)
  target: number;
  target_type: 'percent' | 'number';
  actual?: number | null;
  achievement?: number;
  weighted_score?: number;
  comments?: string;
}

interface CommissionTarget {
  service_type: string;
  monthly_target: number;
  commission_rate: number; // decimal 0..1 (e.g. 0.25 = 25%)
}

interface AgreementRow {
  service_type: string;
  new_client: string;
  signed: 'Yes' | 'No';
  invoiced: 'Yes' | 'No';
  paid: 'Yes' | 'No';
  management_fee: number;
  commission_rate: number;
  commission_due: number;
}

interface KpiTemplate {
  id: number;
  name: string;
  job_title: string | null;
  department: string | null;
  description: string | null;
  items: KpiItem[];
  has_commission_tracker: boolean;
  commission_targets: CommissionTarget[] | null;
  instructions: string[] | null;
  is_active: boolean;
}

interface KpiScorecard {
  id: number;
  kpi_template_id: number | null;
  staff_id: string;
  employee_name: string;
  job_title: string | null;
  department: string | null;
  supervisor: string | null;
  review_month: string;
  review_date_range: string | null;
  status: 'draft' | 'published' | 'approved';
  items: KpiItem[];
  total_weight: number;
  total_score: number;
  rating: string;
  has_commission_tracker: boolean;
  commission_targets: CommissionTarget[] | null;
  agreement_register: AgreementRow[] | null;
  total_commission_due: number;
  notes: string | null;
}

interface RolePermissionRow {
  id: number;
  name: string;
  permissions: string[];
}

interface Props {
  inhouseStaff: StaffMember[];
  templates: KpiTemplate[];
  scorecards: KpiScorecard[];
  rolesMatrix: RolePermissionRow[];
  kpiPermissions: string[];
  capabilities: {
    canDraft: boolean;
    canApprove: boolean;
    canManagePermissions: boolean;
  };
  flash?: {
    success?: string;
    error?: string;
  };
}

function getRatingForScore(score: number): string {
  const pct = score * 100;
  if (pct >= 90) return 'Excellent';
  if (pct >= 80) return 'Very Good';
  if (pct >= 70) return 'Good';
  if (pct >= 60) return 'Needs Improvement';
  return 'Unsatisfactory';
}

function computeReviewPeriod(ym: string): string {
  const match = /^(\d{4})-(\d{2})$/.exec(ym);
  if (!match) return '';
  const year = Number(match[1]);
  const monthIdx = Number(match[2]) - 1;
  const currDate = new Date(year, monthIdx, 24);
  const prevDate = new Date(year, monthIdx - 1, 23);
  const months = [
    'January', 'February', 'March', 'April', 'May', 'June',
    'July', 'August', 'September', 'October', 'November', 'December',
  ];
  return `23 ${months[prevDate.getMonth()]} ${prevDate.getFullYear()} - 24 ${months[currDate.getMonth()]} ${currDate.getFullYear()}`;
}

function ratingBadgeClass(rating: string): string {
  switch (rating) {
    case 'Excellent':
      return 'bg-emerald-100 text-emerald-800 border-emerald-200';
    case 'Very Good':
      return 'bg-blue-100 text-blue-800 border-blue-200';
    case 'Good':
      return 'bg-indigo-100 text-indigo-800 border-indigo-200';
    case 'Needs Improvement':
      return 'bg-amber-100 text-amber-800 border-amber-200';
    default:
      return 'bg-red-100 text-red-800 border-red-200';
  }
}

export default function InhouseKpiIndex({
  inhouseStaff,
  templates,
  scorecards,
  rolesMatrix: initialRolesMatrix,
  kpiPermissions,
  capabilities,
  flash,
}: Props) {
  const { auth } = usePage<{ auth?: { user?: { id: number; name: string } | null } }>().props;
  const isAuthenticated = Boolean(auth?.user);
  const [activeTab, setActiveTab] = useState<'scorecards' | 'templates' | 'permissions'>('scorecards');

  // Filters
  const [searchQuery, setSearchQuery] = useState('');
  const [monthFilter, setMonthFilter] = useState('all');
  const [statusFilter, setStatusFilter] = useState('all');

  // Scorecard Modal State
  const [isScorecardOpen, setIsScorecardOpen] = useState(false);
  const [editingScorecardId, setEditingScorecardId] = useState<number | null>(null);
  const [scTemplateId, setScTemplateId] = useState<string>('none');
  const [scStaffId, setScStaffId] = useState('');
  const [scEmployeeName, setScEmployeeName] = useState('');
  const [scJobTitle, setScJobTitle] = useState('');
  const [scDepartment, setScDepartment] = useState('');
  const [scSupervisor, setScSupervisor] = useState('');
  const [scMonth, setScMonth] = useState(new Date().toISOString().slice(0, 7));
  const [scDateRange, setScDateRange] = useState('');
  const [scStatus, setScStatus] = useState<'draft' | 'published' | 'approved'>('draft');
  const [scItems, setScItems] = useState<KpiItem[]>([]);
  const [scHasComm, setScHasComm] = useState(false);
  const [scCommTargets, setScCommTargets] = useState<CommissionTarget[]>([]);
  const [scAgreements, setScAgreements] = useState<AgreementRow[]>([]);
  const [scNotes, setScNotes] = useState('');
  const [isSavingSc, setIsSavingSc] = useState(false);

  // Template Modal State
  const [isTemplateOpen, setIsTemplateOpen] = useState(false);
  const [editingTemplateId, setEditingTemplateId] = useState<number | null>(null);
  const [tplName, setTplName] = useState('');
  const [tplJobTitle, setTplJobTitle] = useState('');
  const [tplDepartment, setTplDepartment] = useState('');
  const [tplDescription, setTplDescription] = useState('');
  const [tplItems, setTplItems] = useState<KpiItem[]>([]);
  const [tplHasComm, setTplHasComm] = useState(false);
  const [tplCommTargets, setTplCommTargets] = useState<CommissionTarget[]>([]);
  const [isSavingTpl, setIsSavingTpl] = useState(false);

  // Permissions State
  const [rolesMatrix, setRolesMatrix] = useState<RolePermissionRow[]>(initialRolesMatrix);
  const [isSavingPerms, setIsSavingPerms] = useState(false);

  const uniqueMonths = useMemo(() => {
    return Array.from(new Set(scorecards.map((s) => s.review_month))).sort().reverse();
  }, [scorecards]);

  const filteredScorecards = useMemo(() => {
    return scorecards.filter((sc) => {
      if (monthFilter !== 'all' && sc.review_month !== monthFilter) return false;
      if (statusFilter !== 'all' && sc.status !== statusFilter) return false;
      if (!searchQuery.trim()) return true;
      const q = searchQuery.toLowerCase();
      return (
        sc.employee_name.toLowerCase().includes(q) ||
        sc.staff_id.toLowerCase().includes(q) ||
        (sc.job_title || '').toLowerCase().includes(q) ||
        (sc.department || '').toLowerCase().includes(q)
      );
    });
  }, [scorecards, monthFilter, statusFilter, searchQuery]);

  // Live Scorecard Totals
  const scComputed = useMemo(() => {
    let totalWeight = 0;
    let totalScore = 0;
    const rows = scItems.map((it) => {
      const w = Number(it.weight) || 0;
      const t = Number(it.target) || 0;
      const hasActual = it.actual !== null && it.actual !== undefined && String(it.actual) !== '';
      const a = hasActual ? Number(it.actual) || 0 : 0;
      const ach = hasActual && t > 0 ? Math.min(1, a / t) : 0;
      const ws = ach * w;
      totalWeight += w;
      totalScore += ws;
      return { ...it, achievement: ach, weighted_score: ws };
    });

    const totalComm = scHasComm
      ? scAgreements.reduce((sum, ag) => {
          if (ag.signed === 'Yes' && ag.invoiced === 'Yes' && ag.paid === 'Yes') {
            return sum + (Number(ag.management_fee) || 0) * (Number(ag.commission_rate) || 0);
          }
          return sum;
        }, 0)
      : 0;

    return {
      rows,
      totalWeight,
      totalScore,
      rating: getRatingForScore(totalScore),
      totalComm,
    };
  }, [scItems, scHasComm, scAgreements]);

  const tplTotalWeight = useMemo(
    () => tplItems.reduce((sum, it) => sum + (Number(it.weight) || 0), 0),
    [tplItems]
  );

  // Handlers: Open New / Edit Scorecard
  const openNewScorecard = () => {
    setEditingScorecardId(null);
    setScTemplateId('none');
    setScStaffId('');
    setScEmployeeName('');
    setScJobTitle('');
    setScDepartment('');
    setScSupervisor('');
    const currentYm = new Date().toISOString().slice(0, 7);
    setScMonth(currentYm);
    setScDateRange(computeReviewPeriod(currentYm));
    setScStatus('draft');
    setScItems([{ kpi: '', weight: 0.2, target: 1, target_type: 'percent', actual: null, comments: '' }]);
    setScHasComm(false);
    setScCommTargets([]);
    setScAgreements([]);
    setScNotes('');
    setIsScorecardOpen(true);
  };

  const openEditScorecard = (sc: KpiScorecard) => {
    setEditingScorecardId(sc.id);
    setScTemplateId(sc.kpi_template_id ? String(sc.kpi_template_id) : 'none');
    setScStaffId(sc.staff_id);
    setScEmployeeName(sc.employee_name);
    setScJobTitle(sc.job_title || '');
    setScDepartment(sc.department || '');
    setScSupervisor(sc.supervisor || '');
    setScMonth(sc.review_month);
    setScDateRange(sc.review_date_range || '');
    setScStatus(sc.status);
    setScItems(sc.items.map((i) => ({ ...i })));
    setScHasComm(sc.has_commission_tracker);
    setScCommTargets((sc.commission_targets || []).map((c) => ({ ...c })));
    setScAgreements((sc.agreement_register || []).map((a) => ({ ...a })));
    setScNotes(sc.notes || '');
    setIsScorecardOpen(true);
  };

  const applyTemplateToScorecard = (tplIdStr: string) => {
    setScTemplateId(tplIdStr);
    if (tplIdStr === 'none') return;
    const tpl = templates.find((t) => String(t.id) === tplIdStr);
    if (!tpl) return;
    if (!scJobTitle && tpl.job_title) setScJobTitle(tpl.job_title);
    if (!scDepartment && tpl.department) setScDepartment(tpl.department);
    setScItems(tpl.items.map((i) => ({ ...i, actual: null })));
    setScHasComm(tpl.has_commission_tracker);
    setScCommTargets((tpl.commission_targets || []).map((c) => ({ ...c })));
  };

  const handleSelectStaff = (staffId: string) => {
    const staff = inhouseStaff.find((s) => s.staff_id === staffId);
    if (!staff) return;
    setScStaffId(staff.staff_id);
    setScEmployeeName(staff.name);
    setScJobTitle(staff.position || '');
    setScDepartment(staff.department || 'Human Resources');

    // Auto-match template by job_title/position if creating a new scorecard
    if (!editingScorecardId && staff.position) {
      const posLower = staff.position.toLowerCase();
      const matched = templates.find(
        (t) => t.job_title && (t.job_title.toLowerCase().includes(posLower) || posLower.includes(t.job_title.toLowerCase()))
      );
      if (matched) {
        applyTemplateToScorecard(String(matched.id));
      }
    }
  };

  const submitScorecard = (e: React.FormEvent) => {
    e.preventDefault();
    setIsSavingSc(true);
    const payload = {
      kpi_template_id: scTemplateId !== 'none' ? Number(scTemplateId) : null,
      staff_id: scStaffId || 'CUSTOM',
      employee_name: scEmployeeName,
      job_title: scJobTitle,
      department: scDepartment,
      supervisor: scSupervisor,
      review_month: scMonth,
      review_date_range: scDateRange,
      status: scStatus,
      items: scItems,
      has_commission_tracker: scHasComm,
      commission_targets: scHasComm ? scCommTargets : [],
      agreement_register: scHasComm ? scAgreements : [],
      notes: scNotes,
    };

    const opts = {
      preserveScroll: true,
      onSuccess: () => setIsScorecardOpen(false),
      onFinish: () => setIsSavingSc(false),
    };

    if (editingScorecardId) {
      router.put(`/inhouse-kpi/scorecards/${editingScorecardId}`, payload, opts);
    } else {
      router.post('/inhouse-kpi/scorecards', payload, opts);
    }
  };

  // Handlers: Templates
  const openNewTemplate = () => {
    setEditingTemplateId(null);
    setTplName('');
    setTplJobTitle('');
    setTplDepartment('');
    setTplDescription('');
    setTplItems([{ kpi: '', weight: 0.25, target: 1, target_type: 'percent', comments: '' }]);
    setTplHasComm(false);
    setTplCommTargets([]);
    setIsTemplateOpen(true);
  };

  const openEditTemplate = (tpl: KpiTemplate) => {
    setEditingTemplateId(tpl.id);
    setTplName(tpl.name);
    setTplJobTitle(tpl.job_title || '');
    setTplDepartment(tpl.department || '');
    setTplDescription(tpl.description || '');
    setTplItems(tpl.items.map((i) => ({ ...i })));
    setTplHasComm(tpl.has_commission_tracker);
    setTplCommTargets((tpl.commission_targets || []).map((c) => ({ ...c })));
    setIsTemplateOpen(true);
  };

  const submitTemplate = (e: React.FormEvent) => {
    e.preventDefault();
    setIsSavingTpl(true);
    const payload = {
      name: tplName,
      job_title: tplJobTitle,
      department: tplDepartment,
      description: tplDescription,
      items: tplItems,
      has_commission_tracker: tplHasComm,
      commission_targets: tplHasComm ? tplCommTargets : [],
      is_active: true,
    };
    const opts = {
      preserveScroll: true,
      onSuccess: () => setIsTemplateOpen(false),
      onFinish: () => setIsSavingTpl(false),
    };
    if (editingTemplateId) {
      router.put(`/inhouse-kpi/templates/${editingTemplateId}`, payload, opts);
    } else {
      router.post('/inhouse-kpi/templates', payload, opts);
    }
  };

  const toggleRolePermission = (roleId: number, perm: string) => {
    setRolesMatrix((prev) =>
      prev.map((r) => {
        if (r.id !== roleId) return r;
        const exists = r.permissions.includes(perm);
        return {
          ...r,
          permissions: exists ? r.permissions.filter((p) => p !== perm) : [...r.permissions, perm],
        };
      })
    );
  };

  const savePermissions = () => {
    setIsSavingPerms(true);
    router.post(
      '/inhouse-kpi/permissions',
      { roles: rolesMatrix.map((r) => ({ id: r.id, permissions: r.permissions })) },
      { preserveScroll: true, onFinish: () => setIsSavingPerms(false) }
    );
  };

  const pageContent = (
    <>
      <Head title="In-House KPI Panel" />

      <div className="p-6 max-w-[1600px] w-full min-w-0 mx-auto space-y-6">
        {/* Header */}
        <div className="flex flex-col md:flex-row md:items-center justify-between gap-4">
          <div>
            <h1 className="text-2xl font-bold tracking-tight flex items-center gap-2">
              <ClipboardCheck className="h-6 w-6 text-indigo-600" />
              In-House Staff KPI Panel
            </h1>
            <p className="text-sm text-muted-foreground mt-1">
              Draft role-based KPI templates, populate monthly in-house scorecards with optional commission tracking, and manage KPI permissions.
            </p>
          </div>

          <div className="flex flex-wrap items-center gap-2">
            {capabilities.canDraft && (
              <>
                <Button type="button" variant="outline" onClick={openNewTemplate}>
                  <Layers className="h-4 w-4 mr-2" />
                  New Role Template
                </Button>
                <Button type="button" onClick={openNewScorecard} className="bg-indigo-600 hover:bg-indigo-700 text-white">
                  <Plus className="h-4 w-4 mr-2" />
                  New KPI Scorecard
                </Button>
              </>
            )}
          </div>
        </div>

        {/* Flash Messages */}
        {flash?.success && (
          <div className="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 flex items-center gap-2">
            <CheckCircle2 className="h-4 w-4 shrink-0" />
            {flash.success}
          </div>
        )}
        {flash?.error && (
          <div className="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800 flex items-center gap-2">
            <AlertTriangle className="h-4 w-4 shrink-0" />
            {flash.error}
          </div>
        )}

        {/* Navigation Tabs */}
        <div className="flex items-center gap-2 border-b pb-2">
          <Button
            type="button"
            variant={activeTab === 'scorecards' ? 'default' : 'ghost'}
            size="sm"
            onClick={() => setActiveTab('scorecards')}
          >
            <Award className="h-4 w-4 mr-2" />
            Monthly Scorecards ({scorecards.length})
          </Button>
          {capabilities.canDraft && (
            <Button
              type="button"
              variant={activeTab === 'templates' ? 'default' : 'ghost'}
              size="sm"
              onClick={() => setActiveTab('templates')}
            >
              <Layers className="h-4 w-4 mr-2" />
              Role / Position Templates ({templates.length})
            </Button>
          )}
          {capabilities.canManagePermissions && (
            <Button
              type="button"
              variant={activeTab === 'permissions' ? 'default' : 'ghost'}
              size="sm"
              onClick={() => setActiveTab('permissions')}
            >
              <Shield className="h-4 w-4 mr-2" />
              KPI Permissions
            </Button>
          )}
        </div>

        {/* TAB 1: MONTHLY SCORECARDS */}
        {activeTab === 'scorecards' && (
          <Card>
            <CardHeader className="pb-3">
              <div className="flex flex-col md:flex-row md:items-center justify-between gap-3">
                <div>
                  <CardTitle className="text-lg">In-House Employee Scorecards</CardTitle>
                  <CardDescription>
                    Each scorecard supports dynamic KPIs per role/position and an optional commission &amp; agreement register.
                  </CardDescription>
                </div>

                <div className="flex flex-wrap items-center gap-2">
                  <div className="relative w-56">
                    <Search className="h-4 w-4 absolute left-2.5 top-2.5 text-muted-foreground" />
                    <Input
                      value={searchQuery}
                      onChange={(e) => setSearchQuery(e.target.value)}
                      placeholder="Search staff, role, dept..."
                      className="pl-8 h-9"
                    />
                  </div>
                  <Select value={monthFilter} onValueChange={setMonthFilter}>
                    <SelectTrigger className="w-36 h-9">
                      <SelectValue placeholder="All Months" />
                    </SelectTrigger>
                    <SelectContent>
                      <SelectItem value="all">All Months</SelectItem>
                      {uniqueMonths.map((m) => (
                        <SelectItem key={m} value={m}>
                          {m}
                        </SelectItem>
                      ))}
                    </SelectContent>
                  </Select>
                  <Select value={statusFilter} onValueChange={setStatusFilter}>
                    <SelectTrigger className="w-36 h-9">
                      <SelectValue placeholder="All Status" />
                    </SelectTrigger>
                    <SelectContent>
                      <SelectItem value="all">All Status</SelectItem>
                      <SelectItem value="draft">Draft</SelectItem>
                      <SelectItem value="published">Published</SelectItem>
                      <SelectItem value="approved">Approved</SelectItem>
                    </SelectContent>
                  </Select>
                </div>
              </div>
            </CardHeader>

            <CardContent>
              {filteredScorecards.length === 0 ? (
                <div className="py-12 text-center text-sm text-muted-foreground">
                  No KPI scorecards found. Click <strong>New KPI Scorecard</strong> to draft one for an in-house employee.
                </div>
              ) : (
                <div className="overflow-x-auto border rounded-md">
                  <Table>
                    <TableHeader>
                      <TableRow>
                        <TableHead>Employee</TableHead>
                        <TableHead>Job Title / Dept</TableHead>
                        <TableHead>Review Month</TableHead>
                        <TableHead className="text-center">KPIs</TableHead>
                        <TableHead className="text-right">Score</TableHead>
                        <TableHead>Rating</TableHead>
                        <TableHead className="text-right">Commission Due</TableHead>
                        <TableHead>Status</TableHead>
                        <TableHead className="text-right">Actions</TableHead>
                      </TableRow>
                    </TableHeader>
                    <TableBody>
                      {filteredScorecards.map((sc) => (
                        <TableRow key={sc.id}>
                          <TableCell>
                            <div className="font-medium">{sc.employee_name}</div>
                            <div className="text-xs text-muted-foreground font-mono">{sc.staff_id}</div>
                          </TableCell>
                          <TableCell>
                            <div className="text-sm">{sc.job_title || '—'}</div>
                            <div className="text-xs text-muted-foreground">{sc.department || '—'}</div>
                          </TableCell>
                          <TableCell>
                            <div className="font-mono text-xs">{sc.review_month}</div>
                            {sc.review_date_range && (
                              <div className="text-xs text-muted-foreground">{sc.review_date_range}</div>
                            )}
                          </TableCell>
                          <TableCell className="text-center text-xs">{sc.items.length}</TableCell>
                          <TableCell className="text-right font-mono font-semibold">
                            {(sc.total_score * 100).toFixed(1)}%
                          </TableCell>
                          <TableCell>
                            <Badge variant="outline" className={ratingBadgeClass(sc.rating)}>
                              {sc.rating}
                            </Badge>
                          </TableCell>
                          <TableCell className="text-right font-mono text-xs">
                            {sc.has_commission_tracker ? (
                              <span className="font-semibold text-emerald-700">
                                GHS {sc.total_commission_due.toLocaleString(undefined, { minimumFractionDigits: 2 })}
                              </span>
                            ) : (
                              <span className="text-muted-foreground">N/A</span>
                            )}
                          </TableCell>
                          <TableCell>
                            <Badge variant={sc.status === 'approved' ? 'default' : 'secondary'} className="capitalize">
                              {sc.status}
                            </Badge>
                          </TableCell>
                          <TableCell className="text-right space-x-1 whitespace-nowrap">
                            <Button
                              type="button"
                              variant="outline"
                              size="sm"
                              onClick={() => window.open(`/inhouse-kpi/scorecards/${sc.id}/pdf`, '_blank')}
                              title="View / Download PDF Score Sheet"
                            >
                              <FileText className="h-3.5 w-3.5 mr-1 text-red-600" />
                              PDF
                            </Button>
                            <Button
                              type="button"
                              variant="outline"
                              size="sm"
                              onClick={() => (window.location.href = `/inhouse-kpi/scorecards/${sc.id}/export`)}
                              title="Download Excel Scorecard"
                            >
                              <Download className="h-3.5 w-3.5" />
                            </Button>
                            {capabilities.canDraft && (
                              <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                onClick={() => openEditScorecard(sc)}
                                title="Edit / Populate Actuals"
                              >
                                <Pencil className="h-3.5 w-3.5" />
                              </Button>
                            )}
                            {capabilities.canApprove && sc.status !== 'approved' && (
                              <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                className="text-emerald-700 border-emerald-300"
                                onClick={() => router.post(`/inhouse-kpi/scorecards/${sc.id}/status`, { status: 'approved' }, { preserveScroll: true })}
                              >
                                Approve
                              </Button>
                            )}
                            {capabilities.canDraft && (
                              <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                className="text-red-600"
                                onClick={() => {
                                  if (confirm(`Delete KPI scorecard for ${sc.employee_name}?`)) {
                                    router.delete(`/inhouse-kpi/scorecards/${sc.id}`, { preserveScroll: true });
                                  }
                                }}
                              >
                                <Trash2 className="h-3.5 w-3.5" />
                              </Button>
                            )}
                          </TableCell>
                        </TableRow>
                      ))}
                    </TableBody>
                  </Table>
                </div>
              )}
            </CardContent>
          </Card>
        )}

        {/* TAB 2: ROLE / POSITION TEMPLATES */}
        {activeTab === 'templates' && capabilities.canDraft && (
          <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
            {templates.map((tpl) => (
              <Card key={tpl.id} className="flex flex-col justify-between">
                <CardHeader>
                  <div className="flex items-start justify-between gap-2">
                    <div>
                      <CardTitle className="text-base">{tpl.name}</CardTitle>
                      <CardDescription className="mt-1">
                        {tpl.job_title || 'Any Position'} &middot; {tpl.department || 'General'}
                      </CardDescription>
                    </div>
                    {tpl.has_commission_tracker && (
                      <Badge className="bg-emerald-100 text-emerald-800 text-[10px]">+ Commission Tracker</Badge>
                    )}
                  </div>
                </CardHeader>
                <CardContent className="space-y-3">
                  <p className="text-xs text-muted-foreground line-clamp-2">
                    {tpl.description || 'Reusable role KPI blueprint.'}
                  </p>
                  <div className="text-xs font-medium">
                    {tpl.items.length} KPIs &middot; Total Weight:{' '}
                    {(tpl.items.reduce((s, i) => s + Number(i.weight || 0), 0) * 100).toFixed(0)}%
                  </div>
                  <div className="flex items-center justify-end gap-2 pt-2 border-t">
                    <Button type="button" variant="outline" size="sm" onClick={() => openEditTemplate(tpl)}>
                      <Pencil className="h-3.5 w-3.5 mr-1" />
                      Edit
                    </Button>
                    <Button
                      type="button"
                      variant="ghost"
                      size="sm"
                      className="text-red-600"
                      onClick={() => {
                        if (confirm(`Delete template '${tpl.name}'?`)) {
                          router.delete(`/inhouse-kpi/templates/${tpl.id}`, { preserveScroll: true });
                        }
                      }}
                    >
                      <Trash2 className="h-3.5 w-3.5" />
                    </Button>
                  </div>
                </CardContent>
              </Card>
            ))}
          </div>
        )}

        {/* TAB 3: KPI PERMISSIONS */}
        {activeTab === 'permissions' && capabilities.canManagePermissions && (
          <Card>
            <CardHeader>
              <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                  <CardTitle className="text-lg">KPI Role Permissions</CardTitle>
                  <CardDescription>
                    Control which roles can view, draft/populate, approve, or manage permissions for in-house KPIs.
                  </CardDescription>
                </div>
                <Button type="button" onClick={savePermissions} disabled={isSavingPerms}>
                  {isSavingPerms ? 'Saving...' : 'Save KPI Permissions'}
                </Button>
              </div>
            </CardHeader>
            <CardContent>
              <div className="overflow-x-auto border rounded-md">
                <Table>
                  <TableHeader>
                    <TableRow>
                      <TableHead>Role</TableHead>
                      {kpiPermissions.map((perm) => (
                        <TableHead key={perm} className="text-center capitalize">
                          {perm}
                        </TableHead>
                      ))}
                    </TableRow>
                  </TableHeader>
                  <TableBody>
                    {rolesMatrix.map((role) => (
                      <TableRow key={role.id}>
                        <TableCell className="font-medium">{role.name}</TableCell>
                        {kpiPermissions.map((perm) => (
                          <TableCell key={perm} className="text-center">
                            <Checkbox
                              checked={role.permissions.includes(perm)}
                              onCheckedChange={() => toggleRolePermission(role.id, perm)}
                            />
                          </TableCell>
                        ))}
                      </TableRow>
                    ))}
                  </TableBody>
                </Table>
              </div>
            </CardContent>
          </Card>
        )}
      </div>

      {/* MODAL: CREATE / EDIT SCORECARD */}
      <Dialog open={isScorecardOpen} onOpenChange={setIsScorecardOpen}>
        <DialogContent className="max-w-6xl max-h-[92vh] overflow-y-auto">
          <DialogHeader>
            <DialogTitle>{editingScorecardId ? 'Edit In-House KPI Scorecard' : 'New In-House KPI Scorecard'}</DialogTitle>
            <DialogDescription>
              Select an in-house employee and customize their dynamic KPIs, targets, actuals, and optional commission tracker.
            </DialogDescription>
          </DialogHeader>

          <form onSubmit={submitScorecard} className="space-y-6">
            {/* Employee & Metadata */}
            <div className="grid grid-cols-1 md:grid-cols-3 gap-3">
              <div>
                <Label className="text-xs">In-House Employee (SBP Africa)</Label>
                <Select value={scStaffId} onValueChange={handleSelectStaff}>
                  <SelectTrigger className="mt-1 h-9">
                    <SelectValue placeholder="Pick staff from directory..." />
                  </SelectTrigger>
                  <SelectContent>
                    {inhouseStaff.map((s) => (
                      <SelectItem key={s.staff_id} value={s.staff_id}>
                        {s.name} ({s.staff_id})
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              </div>

              <div>
                <Label className="text-xs">Employee Name *</Label>
                <Input value={scEmployeeName} onChange={(e) => setScEmployeeName(e.target.value)} required className="mt-1 h-9" />
              </div>

              <div>
                <Label className="text-xs">Load Role / Position Template</Label>
                <Select value={scTemplateId} onValueChange={applyTemplateToScorecard}>
                  <SelectTrigger className="mt-1 h-9">
                    <SelectValue placeholder="Optional template..." />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectItem value="none">— Custom / Blank —</SelectItem>
                    {templates.map((t) => (
                      <SelectItem key={t.id} value={String(t.id)}>
                        {t.name} ({t.job_title || 'General'})
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              </div>

              <div>
                <Label className="text-xs">Job Title / Position</Label>
                <Input value={scJobTitle} onChange={(e) => setScJobTitle(e.target.value)} className="mt-1 h-9" />
              </div>
              <div>
                <Label className="text-xs">Department</Label>
                <Input value={scDepartment} onChange={(e) => setScDepartment(e.target.value)} className="mt-1 h-9" />
              </div>
              <div>
                <Label className="text-xs">Supervisor</Label>
                <Input value={scSupervisor} onChange={(e) => setScSupervisor(e.target.value)} className="mt-1 h-9" />
              </div>
              <div>
                <Label className="text-xs">Review Month *</Label>
                <Input
                  type="month"
                  value={scMonth}
                  onChange={(e) => {
                    const nextYm = e.target.value;
                    setScMonth(nextYm);
                    if (!editingScorecardId) {
                      setScDateRange(computeReviewPeriod(nextYm));
                    }
                  }}
                  required
                  className="mt-1 h-9"
                />
              </div>
              <div>
                <Label className="text-xs">Review Date Range</Label>
                <Input value={scDateRange} onChange={(e) => setScDateRange(e.target.value)} placeholder="e.g. 23 October 2026 - 24 November 2026" className="mt-1 h-9" />
              </div>
              <div>
                <Label className="text-xs">Status</Label>
                <Select value={scStatus} onValueChange={(v: any) => setScStatus(v)}>
                  <SelectTrigger className="mt-1 h-9">
                    <SelectValue />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectItem value="draft">Draft</SelectItem>
                    <SelectItem value="published">Published</SelectItem>
                    {capabilities.canApprove && <SelectItem value="approved">Approved</SelectItem>}
                  </SelectContent>
                </Select>
              </div>
            </div>

            {/* Dynamic KPI Rows */}
            <div className="space-y-2">
              <div className="flex flex-wrap items-center justify-between gap-2">
                <div className="flex items-center gap-3">
                  <h3 className="font-semibold text-sm">Key Performance Indicators (Dynamic)</h3>
                  <Badge variant="outline" className={Math.abs(scComputed.totalWeight - 1) > 0.001 ? 'text-amber-700 border-amber-300' : 'text-emerald-700 border-emerald-300'}>
                    Total Weight: {(scComputed.totalWeight * 100).toFixed(0)}%
                  </Badge>
                  <Badge variant="outline" className={ratingBadgeClass(scComputed.rating)}>
                    Score: {(scComputed.totalScore * 100).toFixed(1)}% ({scComputed.rating})
                  </Badge>
                </div>
                <Button
                  type="button"
                  size="sm"
                  variant="outline"
                  onClick={() =>
                    setScItems((prev) => [
                      ...prev,
                      { kpi: '', weight: 0.1, target: 1, target_type: 'percent', actual: null, comments: '' },
                    ])
                  }
                >
                  <Plus className="h-3.5 w-3.5 mr-1" />
                  Add KPI Row
                </Button>
              </div>

              <div className="overflow-x-auto border rounded-md">
                <Table>
                  <TableHeader>
                    <TableRow>
                      <TableHead className="w-10">#</TableHead>
                      <TableHead className="min-w-[260px]">Key Performance Indicator *</TableHead>
                      <TableHead className="w-24">Weight (0–1)</TableHead>
                      <TableHead className="w-24">Target</TableHead>
                      <TableHead className="w-24">Actual</TableHead>
                      <TableHead className="w-20 text-right">Ach.</TableHead>
                      <TableHead className="w-20 text-right">Score</TableHead>
                      <TableHead className="min-w-[200px]">Evidence / Comments</TableHead>
                      <TableHead className="w-10"></TableHead>
                    </TableRow>
                  </TableHeader>
                  <TableBody>
                    {scComputed.rows.map((it, idx) => (
                      <TableRow key={idx}>
                        <TableCell className="text-xs text-muted-foreground">{idx + 1}</TableCell>
                        <TableCell>
                          <Input
                            value={it.kpi}
                            required
                            onChange={(e) => {
                              const next = [...scItems];
                              next[idx] = { ...next[idx], kpi: e.target.value };
                              setScItems(next);
                            }}
                            placeholder="Describe KPI..."
                            className="h-8 text-xs"
                          />
                        </TableCell>
                        <TableCell>
                          <Input
                            type="number"
                            step="0.01"
                            min="0"
                            max="1"
                            value={it.weight}
                            onChange={(e) => {
                              const next = [...scItems];
                              next[idx] = { ...next[idx], weight: parseFloat(e.target.value) || 0 };
                              setScItems(next);
                            }}
                            className="h-8 text-xs font-mono"
                          />
                        </TableCell>
                        <TableCell>
                          <Input
                            type="number"
                            step="0.01"
                            min="0"
                            value={it.target}
                            onChange={(e) => {
                              const next = [...scItems];
                              next[idx] = { ...next[idx], target: parseFloat(e.target.value) || 0 };
                              setScItems(next);
                            }}
                            className="h-8 text-xs font-mono"
                          />
                        </TableCell>
                        <TableCell>
                          <Input
                            type="number"
                            step="0.01"
                            min="0"
                            value={it.actual ?? ''}
                            placeholder="—"
                            onChange={(e) => {
                              const next = [...scItems];
                              next[idx] = {
                                ...next[idx],
                                actual: e.target.value === '' ? null : parseFloat(e.target.value),
                              };
                              setScItems(next);
                            }}
                            className="h-8 text-xs font-mono"
                          />
                        </TableCell>
                        <TableCell className="text-right text-xs font-mono">
                          {((it.achievement || 0) * 100).toFixed(0)}%
                        </TableCell>
                        <TableCell className="text-right text-xs font-mono font-semibold">
                          {((it.weighted_score || 0) * 100).toFixed(1)}%
                        </TableCell>
                        <TableCell>
                          <Input
                            value={it.comments || ''}
                            onChange={(e) => {
                              const next = [...scItems];
                              next[idx] = { ...next[idx], comments: e.target.value };
                              setScItems(next);
                            }}
                            className="h-8 text-xs"
                          />
                        </TableCell>
                        <TableCell>
                          {scItems.length > 1 && (
                            <Button
                              type="button"
                              variant="ghost"
                              size="sm"
                              className="text-red-600 h-8 w-8 p-0"
                              onClick={() => setScItems((prev) => prev.filter((_, i) => i !== idx))}
                            >
                              <Trash2 className="h-3.5 w-3.5" />
                            </Button>
                          )}
                        </TableCell>
                      </TableRow>
                    ))}
                  </TableBody>
                </Table>
              </div>
            </div>

            {/* Optional Dynamic Commission Tracker & Agreement Register */}
            <div className="rounded-lg border p-4 space-y-4 bg-muted/20">
              <div className="flex items-center justify-between">
                <div>
                  <div className="font-semibold text-sm">
                    Paid Services Acquisition &amp; New-Client Commission Tracker (Optional)
                  </div>
                  <p className="text-xs text-muted-foreground">
                    Enable only for roles that earn commissions on signed, invoiced, and paid client agreements.
                  </p>
                </div>
                <Switch checked={scHasComm} onCheckedChange={setScHasComm} />
              </div>

              {scHasComm && (
                <div className="space-y-4 pt-2 border-t">
                  {/* Dynamic Service Targets */}
                  <div className="space-y-2">
                    <div className="flex items-center justify-between">
                      <Label className="text-xs font-semibold">Service-Level Monthly Targets</Label>
                      <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        onClick={() =>
                          setScCommTargets((prev) => [
                            ...prev,
                            { service_type: '', monthly_target: 1, commission_rate: 0.25 },
                          ])
                        }
                      >
                        <Plus className="h-3.5 w-3.5 mr-1" />
                        Add Service Target
                      </Button>
                    </div>
                    {scCommTargets.map((ct, idx) => (
                      <div key={idx} className="grid grid-cols-12 gap-2 items-center">
                        <Input
                          className="col-span-6 h-8 text-xs"
                          placeholder="Service Type (e.g. Recruitment services)"
                          value={ct.service_type}
                          onChange={(e) => {
                            const next = [...scCommTargets];
                            next[idx] = { ...next[idx], service_type: e.target.value };
                            setScCommTargets(next);
                          }}
                        />
                        <Input
                          type="number"
                          className="col-span-2 h-8 text-xs"
                          placeholder="Target"
                          value={ct.monthly_target}
                          onChange={(e) => {
                            const next = [...scCommTargets];
                            next[idx] = { ...next[idx], monthly_target: parseFloat(e.target.value) || 0 };
                            setScCommTargets(next);
                          }}
                        />
                        <Input
                          type="number"
                          step="0.01"
                          className="col-span-3 h-8 text-xs"
                          placeholder="Rate (0.25 = 25%)"
                          value={ct.commission_rate}
                          onChange={(e) => {
                            const next = [...scCommTargets];
                            next[idx] = { ...next[idx], commission_rate: parseFloat(e.target.value) || 0 };
                            setScCommTargets(next);
                          }}
                        />
                        <Button
                          type="button"
                          variant="ghost"
                          size="sm"
                          className="col-span-1 text-red-600 h-8"
                          onClick={() => setScCommTargets((prev) => prev.filter((_, i) => i !== idx))}
                        >
                          <Trash2 className="h-3.5 w-3.5" />
                        </Button>
                      </div>
                    ))}
                  </div>

                  {/* Dynamic Agreement-Level Register */}
                  <div className="space-y-2">
                    <div className="flex items-center justify-between">
                      <Label className="text-xs font-semibold">
                        Agreement-Level Register (Total Due: GHS {scComputed.totalComm.toFixed(2)})
                      </Label>
                      <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        onClick={() =>
                          setScAgreements((prev) => [
                            ...prev,
                            {
                              service_type: scCommTargets[0]?.service_type || 'Recruitment services',
                              new_client: '',
                              signed: 'No',
                              invoiced: 'No',
                              paid: 'No',
                              management_fee: 0,
                              commission_rate: scCommTargets[0]?.commission_rate ?? 0.25,
                              commission_due: 0,
                            },
                          ])
                        }
                      >
                        <Plus className="h-3.5 w-3.5 mr-1" />
                        Add Agreement Row
                      </Button>
                    </div>

                    {scAgreements.length > 0 && (
                      <div className="overflow-x-auto border rounded-md bg-background">
                        <Table>
                          <TableHeader>
                            <TableRow>
                              <TableHead>Service Type</TableHead>
                              <TableHead>New Client</TableHead>
                              <TableHead>Signed?</TableHead>
                              <TableHead>Invoiced?</TableHead>
                              <TableHead>Paid?</TableHead>
                              <TableHead className="text-right">Mgmt Fee (GHS)</TableHead>
                              <TableHead className="text-right">Rate</TableHead>
                              <TableHead className="text-right">Due (GHS)</TableHead>
                              <TableHead></TableHead>
                            </TableRow>
                          </TableHeader>
                          <TableBody>
                            {scAgreements.map((ag, idx) => {
                              const due =
                                ag.signed === 'Yes' && ag.invoiced === 'Yes' && ag.paid === 'Yes'
                                  ? (Number(ag.management_fee) || 0) * (Number(ag.commission_rate) || 0)
                                  : 0;
                              return (
                                <TableRow key={idx}>
                                  <TableCell>
                                    <Input
                                      value={ag.service_type}
                                      onChange={(e) => {
                                        const next = [...scAgreements];
                                        next[idx] = { ...next[idx], service_type: e.target.value };
                                        setScAgreements(next);
                                      }}
                                      className="h-8 text-xs min-w-[140px]"
                                    />
                                  </TableCell>
                                  <TableCell>
                                    <Input
                                      value={ag.new_client}
                                      onChange={(e) => {
                                        const next = [...scAgreements];
                                        next[idx] = { ...next[idx], new_client: e.target.value };
                                        setScAgreements(next);
                                      }}
                                      placeholder="Client name..."
                                      className="h-8 text-xs min-w-[140px]"
                                    />
                                  </TableCell>
                                  {(['signed', 'invoiced', 'paid'] as const).map((field) => (
                                    <TableCell key={field}>
                                      <Select
                                        value={ag[field]}
                                        onValueChange={(v: 'Yes' | 'No') => {
                                          const next = [...scAgreements];
                                          next[idx] = { ...next[idx], [field]: v };
                                          setScAgreements(next);
                                        }}
                                      >
                                        <SelectTrigger className="h-8 text-xs w-[70px]">
                                          <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                          <SelectItem value="No">No</SelectItem>
                                          <SelectItem value="Yes">Yes</SelectItem>
                                        </SelectContent>
                                      </Select>
                                    </TableCell>
                                  ))}
                                  <TableCell>
                                    <Input
                                      type="number"
                                      step="0.01"
                                      value={ag.management_fee}
                                      onChange={(e) => {
                                        const next = [...scAgreements];
                                        next[idx] = { ...next[idx], management_fee: parseFloat(e.target.value) || 0 };
                                        setScAgreements(next);
                                      }}
                                      className="h-8 text-xs text-right font-mono w-24"
                                    />
                                  </TableCell>
                                  <TableCell>
                                    <Input
                                      type="number"
                                      step="0.01"
                                      value={ag.commission_rate}
                                      onChange={(e) => {
                                        const next = [...scAgreements];
                                        next[idx] = { ...next[idx], commission_rate: parseFloat(e.target.value) || 0 };
                                        setScAgreements(next);
                                      }}
                                      className="h-8 text-xs text-right font-mono w-20"
                                    />
                                  </TableCell>
                                  <TableCell className="text-right font-mono text-xs font-semibold text-emerald-700">
                                    {due.toFixed(2)}
                                  </TableCell>
                                  <TableCell>
                                    <Button
                                      type="button"
                                      variant="ghost"
                                      size="sm"
                                      className="text-red-600 h-8 w-8 p-0"
                                      onClick={() => setScAgreements((prev) => prev.filter((_, i) => i !== idx))}
                                    >
                                      <Trash2 className="h-3.5 w-3.5" />
                                    </Button>
                                  </TableCell>
                                </TableRow>
                              );
                            })}
                          </TableBody>
                        </Table>
                      </div>
                    )}
                  </div>
                </div>
              )}
            </div>

            <div>
              <Label className="text-xs">General Review Notes</Label>
              <Textarea value={scNotes} onChange={(e) => setScNotes(e.target.value)} rows={2} className="mt-1" />
            </div>

            <DialogFooter>
              <Button type="button" variant="outline" onClick={() => setIsScorecardOpen(false)}>
                Cancel
              </Button>
              <Button type="submit" disabled={isSavingSc} className="bg-indigo-600 hover:bg-indigo-700 text-white">
                {isSavingSc ? 'Saving...' : editingScorecardId ? 'Update Scorecard' : 'Save Scorecard'}
              </Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>

      {/* MODAL: CREATE / EDIT ROLE TEMPLATE */}
      <Dialog open={isTemplateOpen} onOpenChange={setIsTemplateOpen}>
        <DialogContent className="max-w-4xl max-h-[90vh] overflow-y-auto">
          <DialogHeader>
            <DialogTitle>{editingTemplateId ? 'Edit Role KPI Template' : 'New Role / Position KPI Template'}</DialogTitle>
            <DialogDescription>
              Draft a reusable KPI set for a specific role or position.
            </DialogDescription>
          </DialogHeader>
          <form onSubmit={submitTemplate} className="space-y-4">
            <div className="grid grid-cols-1 md:grid-cols-3 gap-3">
              <div>
                <Label className="text-xs">Template Name *</Label>
                <Input value={tplName} onChange={(e) => setTplName(e.target.value)} required className="mt-1 h-9" />
              </div>
              <div>
                <Label className="text-xs">Role / Job Title</Label>
                <Input value={tplJobTitle} onChange={(e) => setTplJobTitle(e.target.value)} placeholder="e.g. Payroll Officer" className="mt-1 h-9" />
              </div>
              <div>
                <Label className="text-xs">Department</Label>
                <Input value={tplDepartment} onChange={(e) => setTplDepartment(e.target.value)} placeholder="e.g. Finance / HR" className="mt-1 h-9" />
              </div>
            </div>
            <div>
              <Label className="text-xs">Description</Label>
              <Input value={tplDescription} onChange={(e) => setTplDescription(e.target.value)} className="mt-1 h-9" />
            </div>

            <div className="space-y-2">
              <div className="flex items-center justify-between">
                <div className="flex items-center gap-2">
                  <Label className="text-xs font-semibold">Template KPIs</Label>
                  <Badge variant="outline">Total Weight: {(tplTotalWeight * 100).toFixed(0)}%</Badge>
                </div>
                <Button
                  type="button"
                  size="sm"
                  variant="outline"
                  onClick={() =>
                    setTplItems((prev) => [...prev, { kpi: '', weight: 0.1, target: 1, target_type: 'percent', comments: '' }])
                  }
                >
                  <Plus className="h-3.5 w-3.5 mr-1" />
                  Add KPI
                </Button>
              </div>
              {tplItems.map((it, idx) => (
                <div key={idx} className="grid grid-cols-12 gap-2 items-center">
                  <Input
                    className="col-span-5 h-8 text-xs"
                    required
                    placeholder="KPI description..."
                    value={it.kpi}
                    onChange={(e) => {
                      const next = [...tplItems];
                      next[idx] = { ...next[idx], kpi: e.target.value };
                      setTplItems(next);
                    }}
                  />
                  <Input
                    type="number"
                    step="0.01"
                    className="col-span-2 h-8 text-xs"
                    placeholder="Weight"
                    value={it.weight}
                    onChange={(e) => {
                      const next = [...tplItems];
                      next[idx] = { ...next[idx], weight: parseFloat(e.target.value) || 0 };
                      setTplItems(next);
                    }}
                  />
                  <Input
                    type="number"
                    step="0.01"
                    className="col-span-2 h-8 text-xs"
                    placeholder="Target"
                    value={it.target}
                    onChange={(e) => {
                      const next = [...tplItems];
                      next[idx] = { ...next[idx], target: parseFloat(e.target.value) || 0 };
                      setTplItems(next);
                    }}
                  />
                  <Input
                    className="col-span-2 h-8 text-xs"
                    placeholder="Evidence / Notes"
                    value={it.comments || ''}
                    onChange={(e) => {
                      const next = [...tplItems];
                      next[idx] = { ...next[idx], comments: e.target.value };
                      setTplItems(next);
                    }}
                  />
                  <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    className="col-span-1 text-red-600 h-8"
                    disabled={tplItems.length <= 1}
                    onClick={() => setTplItems((prev) => prev.filter((_, i) => i !== idx))}
                  >
                    <Trash2 className="h-3.5 w-3.5" />
                  </Button>
                </div>
              ))}
            </div>

            <div className="flex items-center justify-between border rounded-md p-3">
              <div>
                <div className="text-sm font-medium">Include Paid Services &amp; Commission Tracker</div>
                <div className="text-xs text-muted-foreground">Turn ON for roles with new-client agreement commissions.</div>
              </div>
              <Switch checked={tplHasComm} onCheckedChange={setTplHasComm} />
            </div>

            {tplHasComm && (
              <div className="space-y-2 border rounded-md p-3">
                <div className="flex items-center justify-between">
                  <Label className="text-xs font-semibold">Default Commission Service Targets</Label>
                  <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    onClick={() => setTplCommTargets((prev) => [...prev, { service_type: '', monthly_target: 1, commission_rate: 0.25 }])}
                  >
                    <Plus className="h-3.5 w-3.5 mr-1" />
                    Add Target
                  </Button>
                </div>
                {tplCommTargets.map((ct, idx) => (
                  <div key={idx} className="grid grid-cols-12 gap-2 items-center">
                    <Input
                      className="col-span-6 h-8 text-xs"
                      placeholder="Service Type"
                      value={ct.service_type}
                      onChange={(e) => {
                        const next = [...tplCommTargets];
                        next[idx] = { ...next[idx], service_type: e.target.value };
                        setTplCommTargets(next);
                      }}
                    />
                    <Input
                      type="number"
                      className="col-span-2 h-8 text-xs"
                      value={ct.monthly_target}
                      onChange={(e) => {
                        const next = [...tplCommTargets];
                        next[idx] = { ...next[idx], monthly_target: parseFloat(e.target.value) || 0 };
                        setTplCommTargets(next);
                      }}
                    />
                    <Input
                      type="number"
                      step="0.01"
                      className="col-span-3 h-8 text-xs"
                      value={ct.commission_rate}
                      onChange={(e) => {
                        const next = [...tplCommTargets];
                        next[idx] = { ...next[idx], commission_rate: parseFloat(e.target.value) || 0 };
                        setTplCommTargets(next);
                      }}
                    />
                    <Button
                      type="button"
                      variant="ghost"
                      size="sm"
                      className="col-span-1 text-red-600 h-8"
                      onClick={() => setTplCommTargets((prev) => prev.filter((_, i) => i !== idx))}
                    >
                      <Trash2 className="h-3.5 w-3.5" />
                    </Button>
                  </div>
                ))}
              </div>
            )}

            <DialogFooter>
              <Button type="button" variant="outline" onClick={() => setIsTemplateOpen(false)}>
                Cancel
              </Button>
              <Button type="submit" disabled={isSavingTpl}>
                {isSavingTpl ? 'Saving...' : 'Save Template'}
              </Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>
    </>
  );

  if (isAuthenticated) {
    return (
      <AppLayout
        breadcrumbs={[
          { title: 'Dashboard', href: '/dashboard' },
          { title: 'In-House KPI Panel', href: '/inhouse-kpi' },
        ]}
      >
        {pageContent}
      </AppLayout>
    );
  }

  return (
    <div className="min-h-screen bg-background">
      <header className="border-b bg-card px-6 py-3 flex items-center justify-between">
        <div className="flex items-center gap-2 font-semibold text-base">
          <ClipboardCheck className="h-5 w-5 text-indigo-600" />
          <span>SBP Africa &mdash; In-House KPI Scorecards</span>
        </div>
        <a
          href="/login"
          className="text-sm font-medium text-indigo-600 hover:underline"
        >
          HRS Login
        </a>
      </header>
      {pageContent}
    </div>
  );
}
