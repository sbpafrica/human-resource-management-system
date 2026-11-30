import React, { useEffect, useMemo, useState } from 'react';
import { Head, router } from '@inertiajs/react';
import AppLayout from '@/layouts/app-layout';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Badge } from '@/components/ui/badge';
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
  AlertTriangle,
  Building2,
  CheckCircle2,
  Download,
  FileSpreadsheet,
  Search,
  Settings,
  SlidersHorizontal,
  Users,
} from 'lucide-react';

interface ClientItem {
  id: number;
  client_name: string;
  short_name: string;
  client_dbname: string;
}

interface MonthOption {
  month: string;
  label: string;
  table: string;
}

interface PayeRow {
  ser_no: number;
  staff_id: string;
  tin_gh_card: string;
  name: string;
  category: string;
  non_resident: 'Yes' | 'No';
  secondary_employment: 'Yes' | 'No';
  paid_ssnit: 'Yes' | 'No';
  basic_salary: number;
  third_tier: number;
  cash_allowances: number;
  bonus_income: number;
  excess_bonus: number;
  accommodation: number;
  vehicle: number;
  non_cash_benefit: number;
  mortgage_relief: number;
  deductible_reliefs: number;
  overtime_income: number;
  redundancy_pay: number;
  remarks: string;
  system_paye: number;
  ssf: number;
  bonus_tax: number;
  total_cash_emolument: number;
  total_assessable: number;
  total_reliefs: number;
  chargeable_income: number;
  tax_deductible: number;
  overtime_tax: number;
  total_tax_payable: number;
}

interface GraMeta {
  employer_name: string;
  employer_tin: string;
  tax_office: string;
}

interface Props {
  clients: ClientItem[];
  selectedClient: string;
  availableMonths: MonthOption[];
  selectedMonth: string;
  sourceTable: string | null;
  rows: PayeRow[];
  graMeta: GraMeta;
  staffCategories: string[];
  flash?: {
    success?: string;
    error?: string;
  };
}

function recalculateRow(row: PayeRow): PayeRow {
  const basic = Number(row.basic_salary) || 0;
  const ssf = row.paid_ssnit === 'Yes' ? Math.round(0.055 * basic * 100) / 100 : 0;
  const thirdTier = Number(row.third_tier) || 0;
  const cashAllowances = Number(row.cash_allowances) || 0;
  const bonus = Number(row.bonus_income) || 0;
  const bonusTax = Math.round(0.05 * bonus * 100) / 100;
  const excessBonus = Number(row.excess_bonus) || 0;
  const totalCashEmolument = Math.round((basic + cashAllowances + excessBonus) * 100) / 100;

  const accom = Number(row.accommodation) || 0;
  const vehicle = Number(row.vehicle) || 0;
  const nonCash = Number(row.non_cash_benefit) || 0;
  const totalAssessable = Math.round((totalCashEmolument + accom + vehicle + nonCash) * 100) / 100;

  const mortgage = Number(row.mortgage_relief) || 0;
  const deductible = Number(row.deductible_reliefs) || 0;
  const totalReliefs = Math.round((ssf + thirdTier + mortgage + deductible) * 100) / 100;

  const chargeable = Math.max(0, Math.round((totalAssessable - totalReliefs) * 100) / 100);

  let taxDeductible = 0;
  if (row.non_resident === 'Yes') {
    taxDeductible = Math.round(0.25 * chargeable * 100) / 100;
  } else if (row.category === 'Part-time Employee') {
    taxDeductible = Math.round(0.10 * chargeable * 100) / 100;
  } else if (row.category === 'Casual Staff') {
    taxDeductible = Math.round(0.05 * chargeable * 100) / 100;
  } else {
    const thresholds = [588, 668, 768, 3668, 19668, 50000];
    const rates = [0.05, 0.05, 0.075, 0.075, 0.05, 0.05];
    for (let i = 0; i < thresholds.length; i++) {
      if (chargeable > thresholds[i]) {
        taxDeductible += (chargeable - thresholds[i]) * rates[i];
      }
    }
    taxDeductible = Math.round(taxDeductible * 100) / 100;
  }

  const overtime = Number(row.overtime_income) || 0;
  const halfBasic = 0.5 * basic;
  const overtimeTax =
    overtime <= halfBasic
      ? Math.round(0.05 * overtime * 100) / 100
      : Math.round((halfBasic * 0.05 + (overtime - halfBasic) * 0.10) * 100) / 100;

  const totalTaxPayable = Math.round((bonusTax + taxDeductible + overtimeTax) * 100) / 100;

  return {
    ...row,
    ssf,
    bonus_tax: bonusTax,
    total_cash_emolument: totalCashEmolument,
    total_assessable: totalAssessable,
    total_reliefs: totalReliefs,
    chargeable_income: chargeable,
    tax_deductible: taxDeductible,
    overtime_tax: overtimeTax,
    total_tax_payable: totalTaxPayable,
  };
}

function getCsrfToken(): string {
  const match = document.cookie.match(/XSRF-TOKEN=([^;]+)/);
  if (match) return decodeURIComponent(match[1]);
  const meta = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
  return meta || '';
}

export default function PayePortalIndex({
  clients,
  selectedClient,
  availableMonths,
  selectedMonth,
  sourceTable,
  rows: initialRows,
  graMeta,
  staffCategories,
  flash,
}: Props) {
  const [rows, setRows] = useState<PayeRow[]>(initialRows);
  const [searchQuery, setSearchQuery] = useState('');
  const [missingTinOnly, setMissingTinOnly] = useState(false);
  const [currentPage, setCurrentPage] = useState(1);
  const [pageSize, setPageSize] = useState<number>(50);

  // Employer metadata state
  const [employerName, setEmployerName] = useState(graMeta.employer_name);
  const [employerTin, setEmployerTin] = useState(graMeta.employer_tin);
  const [taxOffice, setTaxOffice] = useState(graMeta.tax_office);
  const [isSettingsOpen, setIsSettingsOpen] = useState(false);
  const [isSavingSettings, setIsSavingSettings] = useState(false);

  // Extra fields modal for a single employee
  const [editingIdx, setEditingIdx] = useState<number | null>(null);
  const [bulkCategory, setBulkCategory] = useState<string>('');
  const [isExporting, setIsExporting] = useState<'xlsm' | 'csv' | null>(null);
  const [exportError, setExportError] = useState<string | null>(null);

  useEffect(() => {
    setRows(initialRows);
    setCurrentPage(1);
  }, [initialRows]);

  useEffect(() => {
    setCurrentPage(1);
  }, [searchQuery, missingTinOnly, pageSize]);

  useEffect(() => {
    setEmployerName(graMeta.employer_name);
    setEmployerTin(graMeta.employer_tin);
    setTaxOffice(graMeta.tax_office);
  }, [graMeta]);

  const currentClient = clients.find((c) => c.client_dbname === selectedClient);

  const handleClientChange = (clientDb: string) => {
    router.get('/paye-portal', { client: clientDb }, { preserveScroll: true });
  };

  const handleMonthChange = (monthYm: string) => {
    router.get('/paye-portal', { client: selectedClient, month: monthYm }, { preserveScroll: true });
  };

  const updateRowField = (index: number, field: keyof PayeRow, value: any) => {
    setRows((prev) => {
      const next = [...prev];
      const updated = { ...next[index], [field]: value };
      next[index] = recalculateRow(updated);
      return next;
    });
  };

  const applyBulkCategory = (cat: string) => {
    if (!cat) return;
    setRows((prev) => prev.map((r) => recalculateRow({ ...r, category: cat })));
    setBulkCategory('');
  };

  const filteredRowsWithIndex = useMemo(() => {
    return rows
      .map((row, idx) => ({ row, idx }))
      .filter(({ row }) => {
        if (missingTinOnly && row.tin_gh_card.trim() !== '') return false;
        if (!searchQuery.trim()) return true;
        const q = searchQuery.toLowerCase();
        return (
          row.staff_id.toLowerCase().includes(q) ||
          row.name.toLowerCase().includes(q) ||
          row.tin_gh_card.toLowerCase().includes(q)
        );
      });
  }, [rows, searchQuery, missingTinOnly]);

  const totalPages = useMemo(() => {
    if (pageSize <= 0) return 1;
    return Math.max(1, Math.ceil(filteredRowsWithIndex.length / pageSize));
  }, [filteredRowsWithIndex.length, pageSize]);

  const safePage = Math.min(currentPage, totalPages);

  const paginatedRowsWithIndex = useMemo(() => {
    if (pageSize <= 0) return filteredRowsWithIndex;
    const start = (safePage - 1) * pageSize;
    return filteredRowsWithIndex.slice(start, start + pageSize);
  }, [filteredRowsWithIndex, safePage, pageSize]);

  const totals = useMemo(() => {
    return rows.reduce(
      (acc, r) => {
        acc.basic += Number(r.basic_salary) || 0;
        acc.allowances += Number(r.cash_allowances) || 0;
        acc.tax += Number(r.total_tax_payable) || 0;
        if (!r.tin_gh_card || r.tin_gh_card.trim() === '') acc.missingTin += 1;
        return acc;
      },
      { basic: 0, allowances: 0, tax: 0, missingTin: 0 }
    );
  }, [rows]);

  const handleSaveSettings = (e: React.FormEvent) => {
    e.preventDefault();
    setIsSavingSettings(true);
    router.post(
      '/paye-portal/settings',
      {
        client_dbname: selectedClient,
        employer_name: employerName,
        employer_tin: employerTin,
        tax_office: taxOffice,
      },
      {
        preserveScroll: true,
        onSuccess: () => setIsSettingsOpen(false),
        onFinish: () => setIsSavingSettings(false),
      }
    );
  };

  const handleDownload = async (format: 'xlsm' | 'csv') => {
    if (rows.length === 0 || !selectedMonth) return;
    setIsExporting(format);
    setExportError(null);

    const url = format === 'xlsm' ? '/paye-portal/export-xlsm' : '/paye-portal/export-csv';
    try {
      const res = await fetch(url, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-XSRF-TOKEN': getCsrfToken(),
          Accept: 'application/octet-stream, text/csv, application/json',
        },
        body: JSON.stringify({
          client_dbname: selectedClient,
          month: selectedMonth,
          employer_name: employerName,
          employer_tin: employerTin,
          tax_office: taxOffice,
          rows,
        }),
      });

      if (!res.ok) {
        const text = await res.text();
        throw new Error(text || `Export failed with status ${res.status}`);
      }

      const blob = await res.blob();
      const downloadUrl = window.URL.createObjectURL(blob);
      const a = document.createElement('a');
      a.href = downloadUrl;
      a.download = `GRA_PAYE_${selectedClient}_${selectedMonth}.${format}`;
      document.body.appendChild(a);
      a.click();
      a.remove();
      window.URL.revokeObjectURL(downloadUrl);
    } catch (err: any) {
      setExportError(err?.message || 'Failed to generate PAYE file.');
    } finally {
      setIsExporting(null);
    }
  };

  const editingRow = editingIdx !== null ? rows[editingIdx] : null;

  return (
    <AppLayout
      breadcrumbs={[
        { title: 'Dashboard', href: '/dashboard' },
        { title: 'GRA PAYE Portal', href: '/paye-portal' },
      ]}
    >
      <Head title="GRA PAYE Portal" />

      <div className="p-6 max-w-[1600px] w-full min-w-0 mx-auto space-y-6">
        {/* Header */}
        <div className="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
          <div>
            <h1 className="text-2xl font-bold tracking-tight flex items-center gap-2">
              <FileSpreadsheet className="h-6 w-6 text-emerald-600" />
              GRA Monthly PAYE Schedule Portal
            </h1>
            <p className="text-sm text-muted-foreground mt-1">
              Populate the official GRA <code>paye_template.xlsm</code> (with macros &amp; formulas intact) or export a direct CSV from any uploaded client payroll.
            </p>
          </div>

          <div className="flex flex-wrap items-center gap-2">
            <Button
              type="button"
              variant="outline"
              onClick={() => setIsSettingsOpen(true)}
              disabled={!selectedClient}
            >
              <Settings className="h-4 w-4 mr-2" />
              Employer TIN &amp; Office
            </Button>

            <Button
              type="button"
              variant="outline"
              onClick={() => handleDownload('csv')}
              disabled={rows.length === 0 || isExporting !== null}
            >
              <Download className="h-4 w-4 mr-2" />
              {isExporting === 'csv' ? 'Generating CSV...' : 'Export GRA CSV'}
            </Button>

            <Button
              type="button"
              className="bg-emerald-600 hover:bg-emerald-700 text-white"
              onClick={() => handleDownload('xlsm')}
              disabled={rows.length === 0 || isExporting !== null}
            >
              <FileSpreadsheet className="h-4 w-4 mr-2" />
              {isExporting === 'xlsm' ? 'Populating .xlsm...' : 'Download GRA Template (.xlsm)'}
            </Button>
          </div>
        </div>

        {/* Alerts */}
        {flash?.success && (
          <div className="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 flex items-center gap-2">
            <CheckCircle2 className="h-4 w-4 shrink-0" />
            {flash.success}
          </div>
        )}
        {(flash?.error || exportError) && (
          <div className="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800 flex items-center gap-2">
            <AlertTriangle className="h-4 w-4 shrink-0" />
            {exportError || flash?.error}
          </div>
        )}

        {/* Client & Month Selector Card */}
        <Card>
          <CardContent className="pt-6">
            <div className="grid grid-cols-1 md:grid-cols-4 gap-4 items-end">
              <div>
                <Label className="text-xs font-medium mb-1.5 block">Select Client</Label>
                <Select value={selectedClient} onValueChange={handleClientChange}>
                  <SelectTrigger>
                    <SelectValue placeholder="Choose client..." />
                  </SelectTrigger>
                  <SelectContent>
                    {clients.map((c) => (
                      <SelectItem key={c.client_dbname} value={c.client_dbname}>
                        {c.short_name || c.client_name} ({c.client_dbname})
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              </div>

              <div>
                <Label className="text-xs font-medium mb-1.5 block">Uploaded Payroll Month</Label>
                <Select
                  value={selectedMonth}
                  onValueChange={handleMonthChange}
                  disabled={availableMonths.length === 0}
                >
                  <SelectTrigger>
                    <SelectValue
                      placeholder={
                        availableMonths.length === 0 ? 'No payroll uploaded yet' : 'Select month...'
                      }
                    />
                  </SelectTrigger>
                  <SelectContent>
                    {availableMonths.map((m) => (
                      <SelectItem key={m.month} value={m.month}>
                        {m.label} ({m.table})
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              </div>

              <div className="md:col-span-2 flex flex-wrap items-center justify-between gap-2 rounded-md border bg-muted/40 px-3 py-2 text-xs">
                <div className="space-y-0.5">
                  <div className="font-medium flex items-center gap-1.5">
                    <Building2 className="h-3.5 w-3.5 text-muted-foreground" />
                    Employer: <span className="font-semibold">{employerName}</span>
                  </div>
                  <div className="text-muted-foreground">
                    TIN: <span className="font-mono">{employerTin}</span> &middot; Office:{' '}
                    <span className="font-mono">{taxOffice}</span>
                    {sourceTable && (
                      <>
                        {' '}
                        &middot; Source: <span className="font-mono text-emerald-700">{sourceTable}</span>
                      </>
                    )}
                  </div>
                </div>
                <Button type="button" variant="ghost" size="sm" onClick={() => setIsSettingsOpen(true)}>
                  Edit
                </Button>
              </div>
            </div>
          </CardContent>
        </Card>

        {/* Summary KPI Cards */}
        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
          <Card>
            <CardHeader className="pb-2 flex flex-row items-center justify-between space-y-0">
              <CardTitle className="text-sm font-medium">Employees Loaded</CardTitle>
              <Users className="h-4 w-4 text-muted-foreground" />
            </CardHeader>
            <CardContent>
              <div className="text-2xl font-bold">{rows.length}</div>
              <p className="text-xs text-muted-foreground mt-1">
                {totals.missingTin > 0 ? (
                  <span className="text-amber-600 font-medium">
                    {totals.missingTin} missing TIN / Ghana Card
                  </span>
                ) : (
                  <span className="text-emerald-600">All employees have TIN / GH Card</span>
                )}
              </p>
            </CardContent>
          </Card>

          <Card>
            <CardHeader className="pb-2">
              <CardTitle className="text-sm font-medium">Total Basic Salary</CardTitle>
            </CardHeader>
            <CardContent>
              <div className="text-2xl font-bold">
                GHS {totals.basic.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}
              </div>
              <p className="text-xs text-muted-foreground mt-1">Sum of monthly basic salaries</p>
            </CardContent>
          </Card>

          <Card>
            <CardHeader className="pb-2">
              <CardTitle className="text-sm font-medium">Total Cash Allowances</CardTitle>
            </CardHeader>
            <CardContent>
              <div className="text-2xl font-bold">
                GHS {totals.allowances.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}
              </div>
              <p className="text-xs text-muted-foreground mt-1">Mapped cash allowances</p>
            </CardContent>
          </Card>

          <Card>
            <CardHeader className="pb-2">
              <CardTitle className="text-sm font-medium">Total PAYE Payable to GRA</CardTitle>
            </CardHeader>
            <CardContent>
              <div className="text-2xl font-bold text-emerald-700">
                GHS {totals.tax.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}
              </div>
              <p className="text-xs text-muted-foreground mt-1">
                Computed using GRA 2026 graduated scale
              </p>
            </CardContent>
          </Card>
        </div>

        {/* Review & Edit Table */}
        <Card>
          <CardHeader className="pb-3">
            <div className="flex flex-col md:flex-row md:items-center justify-between gap-3">
              <div>
                <CardTitle className="text-lg">
                  Employee Schedule Preview — {currentClient?.short_name || selectedClient}
                </CardTitle>
                <CardDescription>
                  Review or adjust fields before exporting. Comma characters in names are automatically stripped for GRA portal compatibility.
                </CardDescription>
              </div>

              <div className="flex flex-wrap items-center gap-2">
                <div className="relative w-60">
                  <Search className="h-4 w-4 absolute left-2.5 top-2.5 text-muted-foreground" />
                  <Input
                    value={searchQuery}
                    onChange={(e) => setSearchQuery(e.target.value)}
                    placeholder="Search ID, name, GH Card..."
                    className="pl-8 h-9"
                  />
                </div>

                <Button
                  type="button"
                  size="sm"
                  variant={missingTinOnly ? 'default' : 'outline'}
                  onClick={() => setMissingTinOnly((v) => !v)}
                >
                  Missing TIN ({totals.missingTin})
                </Button>

                <Select value={bulkCategory} onValueChange={applyBulkCategory} disabled={rows.length === 0}>
                  <SelectTrigger className="w-48 h-9">
                    <SelectValue placeholder="Bulk set Category..." />
                  </SelectTrigger>
                  <SelectContent>
                    {staffCategories.map((cat) => (
                      <SelectItem key={cat} value={cat}>
                        Set all: {cat}
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              </div>
            </div>
          </CardHeader>

          <CardContent>
            {rows.length === 0 ? (
              <div className="py-12 text-center text-sm text-muted-foreground">
                {availableMonths.length === 0
                  ? 'No uploaded payroll tables were found for this client yet. Upload a payroll first to generate PAYE.'
                  : 'No employee rows found in the selected payroll table.'}
              </div>
            ) : (
              <div className="space-y-4 min-w-0">
                <div className="w-full overflow-x-auto border rounded-md">
                  <Table className="min-w-[1550px]">
                    <TableHeader>
                      <TableRow>
                        <TableHead className="w-12 whitespace-nowrap">#</TableHead>
                        <TableHead className="whitespace-nowrap">Staff ID</TableHead>
                        <TableHead className="min-w-[165px] whitespace-nowrap">TIN / Ghana Card *</TableHead>
                        <TableHead className="min-w-[200px] whitespace-nowrap">Name of Employee *</TableHead>
                        <TableHead className="min-w-[150px] whitespace-nowrap">Category *</TableHead>
                        <TableHead className="whitespace-nowrap">Non-Res</TableHead>
                        <TableHead className="whitespace-nowrap">Paid SSNIT</TableHead>
                        <TableHead className="text-right min-w-[115px] whitespace-nowrap">Basic Salary</TableHead>
                        <TableHead className="text-right min-w-[115px] whitespace-nowrap">Allowances</TableHead>
                        <TableHead className="text-right min-w-[105px] whitespace-nowrap">Overtime</TableHead>
                        <TableHead className="text-right whitespace-nowrap">SSF (5.5%)</TableHead>
                        <TableHead className="text-right whitespace-nowrap">Chargeable</TableHead>
                        <TableHead className="text-right whitespace-nowrap">GRA Tax</TableHead>
                        <TableHead className="text-right whitespace-nowrap">More</TableHead>
                      </TableRow>
                    </TableHeader>
                    <TableBody>
                      {paginatedRowsWithIndex.map(({ row, idx }) => {
                      const missingTin = !row.tin_gh_card || row.tin_gh_card.trim() === '';
                      return (
                        <TableRow key={`${row.staff_id}-${idx}`} className={missingTin ? 'bg-amber-50/40' : ''}>
                          <TableCell className="text-xs text-muted-foreground">{row.ser_no}</TableCell>
                          <TableCell className="font-mono text-xs">{row.staff_id}</TableCell>
                          <TableCell>
                            <Input
                              value={row.tin_gh_card}
                              onChange={(e) => updateRowField(idx, 'tin_gh_card', e.target.value)}
                              placeholder="GHA-..."
                              className={`h-8 text-xs font-mono ${missingTin ? 'border-amber-400 bg-amber-50' : ''}`}
                            />
                          </TableCell>
                          <TableCell>
                            <Input
                              value={row.name}
                              onChange={(e) => updateRowField(idx, 'name', e.target.value)}
                              className="h-8 text-xs"
                            />
                          </TableCell>
                          <TableCell>
                            <Select
                              value={row.category}
                              onValueChange={(val) => updateRowField(idx, 'category', val)}
                            >
                              <SelectTrigger className="h-8 text-xs">
                                <SelectValue />
                              </SelectTrigger>
                              <SelectContent>
                                {staffCategories.map((cat) => (
                                  <SelectItem key={cat} value={cat}>
                                    {cat}
                                  </SelectItem>
                                ))}
                              </SelectContent>
                            </Select>
                          </TableCell>
                          <TableCell>
                            <Select
                              value={row.non_resident}
                              onValueChange={(val) => updateRowField(idx, 'non_resident', val)}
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
                          <TableCell>
                            <Select
                              value={row.paid_ssnit}
                              onValueChange={(val) => updateRowField(idx, 'paid_ssnit', val)}
                            >
                              <SelectTrigger className="h-8 text-xs w-[70px]">
                                <SelectValue />
                              </SelectTrigger>
                              <SelectContent>
                                <SelectItem value="Yes">Yes</SelectItem>
                                <SelectItem value="No">No</SelectItem>
                              </SelectContent>
                            </Select>
                          </TableCell>
                          <TableCell className="text-right">
                            <Input
                              type="number"
                              step="0.01"
                              value={row.basic_salary}
                              onChange={(e) => updateRowField(idx, 'basic_salary', parseFloat(e.target.value) || 0)}
                              className="h-8 text-xs text-right font-mono"
                            />
                          </TableCell>
                          <TableCell className="text-right">
                            <Input
                              type="number"
                              step="0.01"
                              value={row.cash_allowances}
                              onChange={(e) => updateRowField(idx, 'cash_allowances', parseFloat(e.target.value) || 0)}
                              className="h-8 text-xs text-right font-mono"
                            />
                          </TableCell>
                          <TableCell className="text-right">
                            <Input
                              type="number"
                              step="0.01"
                              value={row.overtime_income}
                              onChange={(e) => updateRowField(idx, 'overtime_income', parseFloat(e.target.value) || 0)}
                              className="h-8 text-xs text-right font-mono"
                            />
                          </TableCell>
                          <TableCell className="text-right font-mono text-xs text-muted-foreground">
                            {row.ssf.toFixed(2)}
                          </TableCell>
                          <TableCell className="text-right font-mono text-xs">
                            {row.chargeable_income.toFixed(2)}
                          </TableCell>
                          <TableCell className="text-right font-mono text-xs font-semibold text-emerald-700">
                            {row.total_tax_payable.toFixed(2)}
                            {row.system_paye > 0 && Math.abs(row.system_paye - row.total_tax_payable) > 1 && (
                              <Badge variant="outline" className="ml-1 text-[10px] py-0 px-1 text-amber-700 border-amber-300">
                                Sys: {row.system_paye.toFixed(0)}
                              </Badge>
                            )}
                          </TableCell>
                          <TableCell className="text-right">
                            <Button
                              type="button"
                              variant="ghost"
                              size="sm"
                              onClick={() => setEditingIdx(idx)}
                              title="Edit Bonus, Benefits, Reliefs & Remarks"
                            >
                              <SlidersHorizontal className="h-3.5 w-3.5" />
                            </Button>
                          </TableCell>
                        </TableRow>
                      );
                    })}
                    </TableBody>
                  </Table>
                </div>

                {/* Pagination Bar */}
                <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pt-1 text-xs text-muted-foreground">
                  <div className="flex items-center gap-3">
                    <span>
                      Showing{' '}
                      <strong className="text-foreground">
                        {filteredRowsWithIndex.length === 0
                          ? 0
                          : pageSize <= 0
                            ? 1
                            : (safePage - 1) * pageSize + 1}
                      </strong>
                      –
                      <strong className="text-foreground">
                        {pageSize <= 0
                          ? filteredRowsWithIndex.length
                          : Math.min(safePage * pageSize, filteredRowsWithIndex.length)}
                      </strong>{' '}
                      of <strong className="text-foreground">{filteredRowsWithIndex.length}</strong> employees
                    </span>

                    <div className="flex items-center gap-1.5">
                      <span>Rows:</span>
                      <Select
                        value={String(pageSize)}
                        onValueChange={(val) => setPageSize(Number(val))}
                      >
                        <SelectTrigger className="h-8 w-[78px] text-xs">
                          <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                          <SelectItem value="25">25</SelectItem>
                          <SelectItem value="50">50</SelectItem>
                          <SelectItem value="100">100</SelectItem>
                          <SelectItem value="250">250</SelectItem>
                          <SelectItem value="0">All</SelectItem>
                        </SelectContent>
                      </Select>
                    </div>
                  </div>

                  {pageSize > 0 && totalPages > 1 && (
                    <div className="flex items-center gap-1.5">
                      <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        className="h-8 px-2.5 text-xs"
                        disabled={safePage <= 1}
                        onClick={() => setCurrentPage(1)}
                      >
                        First
                      </Button>
                      <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        className="h-8 px-2.5 text-xs"
                        disabled={safePage <= 1}
                        onClick={() => setCurrentPage((p) => Math.max(1, p - 1))}
                      >
                        Prev
                      </Button>
                      <span className="px-2 font-medium text-foreground">
                        Page {safePage} of {totalPages}
                      </span>
                      <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        className="h-8 px-2.5 text-xs"
                        disabled={safePage >= totalPages}
                        onClick={() => setCurrentPage((p) => Math.min(totalPages, p + 1))}
                      >
                        Next
                      </Button>
                      <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        className="h-8 px-2.5 text-xs"
                        disabled={safePage >= totalPages}
                        onClick={() => setCurrentPage(totalPages)}
                      >
                        Last
                      </Button>
                    </div>
                  )}
                </div>
              </div>
            )}
          </CardContent>
        </Card>
      </div>

      {/* Employer Metadata Modal */}
      <Dialog open={isSettingsOpen} onOpenChange={setIsSettingsOpen}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>GRA Employer Header Settings</DialogTitle>
            <DialogDescription>
              Configure the employer details written into rows 6–10 of <code>paye_template.xlsm</code> for{' '}
              <strong>{currentClient?.short_name || selectedClient}</strong>.
            </DialogDescription>
          </DialogHeader>
          <form onSubmit={handleSaveSettings} className="space-y-4">
            <div>
              <Label>Name of Employer (Cell D8)</Label>
              <Input
                value={employerName}
                onChange={(e) => setEmployerName(e.target.value)}
                required
                className="mt-1"
              />
            </div>
            <div>
              <Label>Employer TIN / GH Card No. (Cell D10)</Label>
              <Input
                value={employerTin}
                onChange={(e) => setEmployerTin(e.target.value)}
                required
                className="mt-1 font-mono"
              />
            </div>
            <div>
              <Label>Current Tax Office (LTO / TSC / Office Name)</Label>
              <Input
                value={taxOffice}
                onChange={(e) => setTaxOffice(e.target.value)}
                required
                className="mt-1"
              />
            </div>
            <DialogFooter>
              <Button type="button" variant="outline" onClick={() => setIsSettingsOpen(false)}>
                Cancel
              </Button>
              <Button type="submit" disabled={isSavingSettings}>
                {isSavingSettings ? 'Saving...' : 'Save for Client'}
              </Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>

      {/* Extra Row Fields Modal */}
      <Dialog open={editingIdx !== null} onOpenChange={(open) => !open && setEditingIdx(null)}>
        <DialogContent className="max-w-lg">
          <DialogHeader>
            <DialogTitle>Additional GRA Fields — {editingRow?.name}</DialogTitle>
            <DialogDescription>
              Optional bonuses, non-cash benefits, reliefs, redundancy pay, and remarks.
            </DialogDescription>
          </DialogHeader>
          {editingRow && editingIdx !== null && (
            <div className="grid grid-cols-2 gap-3 text-sm">
              <div>
                <Label className="text-xs">Secondary Employment</Label>
                <Select
                  value={editingRow.secondary_employment}
                  onValueChange={(v) => updateRowField(editingIdx, 'secondary_employment', v)}
                >
                  <SelectTrigger className="mt-1 h-8">
                    <SelectValue />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectItem value="No">No</SelectItem>
                    <SelectItem value="Yes">Yes</SelectItem>
                  </SelectContent>
                </Select>
              </div>
              <div>
                <Label className="text-xs">Third Tier Pension</Label>
                <Input
                  type="number"
                  step="0.01"
                  value={editingRow.third_tier}
                  onChange={(e) => updateRowField(editingIdx, 'third_tier', parseFloat(e.target.value) || 0)}
                  className="mt-1 h-8"
                />
              </div>
              <div>
                <Label className="text-xs">Bonus (≤15% Annual Basic)</Label>
                <Input
                  type="number"
                  step="0.01"
                  value={editingRow.bonus_income}
                  onChange={(e) => updateRowField(editingIdx, 'bonus_income', parseFloat(e.target.value) || 0)}
                  className="mt-1 h-8"
                />
              </div>
              <div>
                <Label className="text-xs">Excess Bonus</Label>
                <Input
                  type="number"
                  step="0.01"
                  value={editingRow.excess_bonus}
                  onChange={(e) => updateRowField(editingIdx, 'excess_bonus', parseFloat(e.target.value) || 0)}
                  className="mt-1 h-8"
                />
              </div>
              <div>
                <Label className="text-xs">Accommodation Element</Label>
                <Input
                  type="number"
                  step="0.01"
                  value={editingRow.accommodation}
                  onChange={(e) => updateRowField(editingIdx, 'accommodation', parseFloat(e.target.value) || 0)}
                  className="mt-1 h-8"
                />
              </div>
              <div>
                <Label className="text-xs">Vehicle Element</Label>
                <Input
                  type="number"
                  step="0.01"
                  value={editingRow.vehicle}
                  onChange={(e) => updateRowField(editingIdx, 'vehicle', parseFloat(e.target.value) || 0)}
                  className="mt-1 h-8"
                />
              </div>
              <div>
                <Label className="text-xs">Non-Cash Benefit</Label>
                <Input
                  type="number"
                  step="0.01"
                  value={editingRow.non_cash_benefit}
                  onChange={(e) => updateRowField(editingIdx, 'non_cash_benefit', parseFloat(e.target.value) || 0)}
                  className="mt-1 h-8"
                />
              </div>
              <div>
                <Label className="text-xs">Mortgage Interest Relief</Label>
                <Input
                  type="number"
                  step="0.01"
                  value={editingRow.mortgage_relief}
                  onChange={(e) => updateRowField(editingIdx, 'mortgage_relief', parseFloat(e.target.value) || 0)}
                  className="mt-1 h-8"
                />
              </div>
              <div>
                <Label className="text-xs">Deductible Reliefs</Label>
                <Input
                  type="number"
                  step="0.01"
                  value={editingRow.deductible_reliefs}
                  onChange={(e) => updateRowField(editingIdx, 'deductible_reliefs', parseFloat(e.target.value) || 0)}
                  className="mt-1 h-8"
                />
              </div>
              <div>
                <Label className="text-xs">Redundancy Pay</Label>
                <Input
                  type="number"
                  step="0.01"
                  value={editingRow.redundancy_pay}
                  onChange={(e) => updateRowField(editingIdx, 'redundancy_pay', parseFloat(e.target.value) || 0)}
                  className="mt-1 h-8"
                />
              </div>
              <div className="col-span-2">
                <Label className="text-xs">Remarks</Label>
                <Input
                  value={editingRow.remarks}
                  onChange={(e) => updateRowField(editingIdx, 'remarks', e.target.value)}
                  placeholder="e.g. New employee, resignation, leave without pay"
                  className="mt-1 h-8"
                />
              </div>
            </div>
          )}
          <DialogFooter>
            <Button type="button" onClick={() => setEditingIdx(null)}>
              Done
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </AppLayout>
  );
}
