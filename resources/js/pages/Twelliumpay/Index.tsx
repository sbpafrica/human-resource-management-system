import { Head, router, Link } from "@inertiajs/react";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Download, Upload, Clock, Trash2 } from "lucide-react";
import AppLayout from "@/layouts/app-layout";
import { Dialog, DialogContent, DialogHeader, DialogTitle, DialogTrigger, DialogFooter } from "@/components/ui/dialog";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from "@/components/ui/select";
import { useState, useEffect } from "react";
import { useForm } from "@inertiajs/react";
import ErrorBoundary from "@/components/ErrorBoundary";
import { CheckCircle, XCircle } from "lucide-react";
import * as XLSX from "xlsx";

interface Record {
 employ: string;
 name: string;
 shop: string | null;
 bank: string | null;
 account: string | null;
 code: string | null;
 branch: string | null;
 netpay: number | null;
}

interface Props {
 records: {
 data: Record[];
 current_page: number;
 last_page: number;
 total: number;
 links: Array<{ url: string | null; label: string; active: boolean }>;
 };
 selectedMonth: string;
 formattedMonth: string;
 totalRecords: number;
 otCount?: number;
 searchCount: number | null;
 flash?: {
 success?: string;
 error?: string;
 };
}

const breadcrumbs = [
 { title: "Twellium", href: "/twelliumpay" },
];

export default function TwelliumPay({ records, selectedMonth, formattedMonth, totalRecords, otCount = 0, searchCount, flash }: Props) {
 const [isBulkUploadOpen, setIsBulkUploadOpen] = useState(false);
 const [isOtUploadOpen, setIsOtUploadOpen] = useState(false);
 const [showToast, setShowToast] = useState(false);
 const [toastMessage, setToastMessage] = useState("");
 const [toastType, setToastType] = useState<"success" | "error">("success");
 const [search, setSearch] = useState("");
 const [sort, setSort] = useState("employ:asc");

 const { data, setData, post, processing, errors, reset } = useForm({
 month: selectedMonth,
 file: null as File | null,
 });

 const {
 data: otData,
 setData: setOtData,
 post: postOt,
 processing: otProcessing,
 errors: otErrors,
 reset: resetOt,
 } = useForm({
 month: selectedMonth,
 file: null as File | null,
 });

 useEffect(() => {
 if (flash?.success) {
 setToastMessage(flash.success);
 setToastType("success");
 setShowToast(true);
 } else if (flash?.error) {
 setToastMessage(flash.error);
 setToastType("error");
 setShowToast(true);
 }
 }, [flash]);

 useEffect(() => {
 if (Object.keys(errors).length > 0) {
 const errorMessage = Object.values(errors).join(" | ");
 setToastMessage(errorMessage);
 setToastType("error");
 setShowToast(true);
 }
 }, [errors]);

 useEffect(() => {
 if (showToast) {
 const timeout = toastType === "error" ? 60000 : 3000;
 const timer = setTimeout(() => setShowToast(false), timeout);
 return () => clearTimeout(timer);
 }
 }, [showToast, toastType]);

 const handleSearchSort = () => {
 const [sortColumn, sortOrder] = sort.split(':');
 router.get(
 route('twelliumpay.index'),
 { month: data.month, search, sort: sortColumn, order: sortOrder },
 { preserveState: true, preserveScroll: true }
 );
 };

 const handleMonthChange = (e: React.ChangeEvent<HTMLInputElement>) => {
 setData("month", e.target.value);
 setOtData("month", e.target.value);
 const [sortColumn, sortOrder] = sort.split(':');
 router.get(
 route('twelliumpay.index'),
 { month: e.target.value, search, sort: sortColumn, order: sortOrder },
 { preserveState: true, preserveScroll: true }
 );
 };

 const handleSearchChange = (e: React.ChangeEvent<HTMLInputElement>) => {
 setSearch(e.target.value);
 };

 const handleSortChange = (value: string) => {
 setSort(value);
 const [sortColumn, sortOrder] = value.split(':');
 router.get(
 route('twelliumpay.index'),
 { month: data.month, search, sort: sortColumn, order: sortOrder },
 { preserveState: true, preserveScroll: true }
 );
 };

 const handleDownloadTemplate = () => {
 const link = document.createElement("a");
 link.href = route("twelliumpay.download-template");
 link.download = "twellium_template.xlsx";
 document.body.appendChild(link);
 link.click();
 document.body.removeChild(link);
 };

 const handleDownloadOtTemplate = () => {
 const link = document.createElement("a");
 link.href = route("twelliumpay.download-ot-template");
 link.download = "twellium_ot_template.xlsx";
 document.body.appendChild(link);
 link.click();
 document.body.removeChild(link);
 };

 const handleBulkUpload = (e: React.FormEvent<HTMLFormElement>) => {
 e.preventDefault();
 if (data.file) {
 post(route("twelliumpay.upload"), {
 forceFormData: true,
 preserveState: true,
 onSuccess: () => {
 setIsBulkUploadOpen(false);
 reset();
 },
 });
 }
 };

 const handleOtUpload = (e: React.FormEvent<HTMLFormElement>) => {
 e.preventDefault();
 if (otData.file) {
 postOt(route("twelliumpay.upload-ot"), {
 forceFormData: true,
 preserveState: true,
 onSuccess: () => {
 setIsOtUploadOpen(false);
 resetOt();
 },
 });
 }
 };

 const handleDelete = () => {
 post(route("twelliumpay.delete"), {
 onSuccess: () => {
 setSearch("");
 setSort("employ:asc");
 handleSearchSort();
 },
 });
 };

 const handleDeleteOt = () => {
 if (!confirm(`Are you sure you want to delete all uploaded OT records for ${formattedMonth}?`)) {
 return;
 }
 router.post(route("twelliumpay.delete-ot"), { month: data.month }, { preserveScroll: true });
 };

 const handleExportOt = async () => {
 try {
 const csrfToken = document
 .querySelector('meta[name="csrf-token"]')
 ?.getAttribute('content');

 if (!csrfToken) throw new Error('CSRF token missing');

 const response = await fetch(
 route('twelliumpay.export-ot', {
 month: data.month,
 search: search || undefined,
 }),
 {
 method: 'GET',
 headers: {
 Accept: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
 'X-CSRF-TOKEN': csrfToken,
 },
 }
 );

 if (!response.ok) {
 let errorMsg = 'OT export failed';
 try {
 const err = await response.json();
 errorMsg = err.error || errorMsg;
 } catch {}
 throw new Error(errorMsg);
 }

 const blob = await response.blob();
 const url = window.URL.createObjectURL(blob);
 const a = document.createElement('a');
 a.href = url;
 a.download = `twellium_ot_${data.month}.xlsx`;
 document.body.appendChild(a);
 a.click();
 a.remove();
 window.URL.revokeObjectURL(url);

 setToastMessage('Twellium OT exported successfully!');
 setToastType('success');
 setShowToast(true);
 } catch (error: any) {
 console.error('Twellium OT export error:', error);
 setToastMessage(error.message || 'Failed to export OT');
 setToastType('error');
 setShowToast(true);
 }
 };

 // ──────────────────────────────────────────────────────────────────────
//  FINAL WORKING VERSION – BOLD + FONT-SIZE 11 + AUTO-SIZED COLUMNS
// ──────────────────────────────────────────────────────────────────────
const handleExport = async () => {
  try {
    const csrfToken = document
      .querySelector('meta[name="csrf-token"]')
      ?.getAttribute('content');

    if (!csrfToken) throw new Error('CSRF token missing');

    const [sortColumn, sortOrder] = sort.split(':');

    const response = await fetch(
      route('twelliumpay.export', {
        month: data.month,
        search: search || undefined,
        sort: sortColumn,
        order: sortOrder,
      }),
      {
        method: 'GET',
        headers: {
          Accept: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
          'X-CSRF-TOKEN': csrfToken,
        },
      }
    );

    if (!response.ok) {
      let errorMsg = 'Export failed';
      try {
        const err = await response.json();
        errorMsg = err.error || errorMsg;
      } catch {}
      throw new Error(errorMsg);
    }

    const blob = await response.blob();
    const url = window.URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = `twellium_payroll_${data.month}.xlsx`;
    document.body.appendChild(a);
    a.click();
    a.remove();
    window.URL.revokeObjectURL(url);

    setToastMessage('Twellium payroll exported successfully!');
    setToastType('success');
    setShowToast(true);
  } catch (error: any) {
    console.error('Twellium export error:', error);
    setToastMessage(error.message || 'Failed to export payroll');
    setToastType('error');
    setShowToast(true);
  }
};

 return (

 <ErrorBoundary>
 <AppLayout breadcrumbs={breadcrumbs}>
 <Head title="Twellium" />
 <div className="flex h-full flex-1 flex-col gap-4 rounded-xl p-4">
 {showToast && (
 <div
 className={`fixed top-4 right-4 z-50 flex items-center gap-2 rounded-lg p-4 shadow-lg w-full sm:w-auto max-w-sm ${
 toastType === "success" ? "bg-green-500 text-white" : "bg-red-500 text-white"
 } animate-in fade-in slide-in-from-top-5`}
 >
 {toastType === "success" ? <CheckCircle className="h-5 w-5" /> : <XCircle className="h-5 w-5" />}
 <span>{toastMessage}</span>
 {toastType === "error" && (
 <Button
 variant="ghost"
 size="sm"
 className="ml-2 p-1 text-white hover:text-white hover:bg-red-600"
 onClick={() => setShowToast(false)}
 >
 <XCircle className="h-4 w-4" />
 </Button>
 )}
 </div>
 )}
 <div className="flex flex-col gap-4">
 {/* Header & Month Picker */}
 <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
 <div className="flex items-center gap-3">
 <h1 className="text-2xl font-bold">Twellium</h1>
 {otCount > 0 && (
 <span className="inline-flex items-center rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-medium text-amber-800 border border-amber-200">
 OT: {otCount} uploaded
 </span>
 )}
 </div>
 <div className="flex flex-wrap items-center gap-2">
 <Link href="/twelliumpay/billing-compare">
 <Button size="sm" variant="outline" className="border-emerald-600 text-emerald-700 hover:bg-emerald-50">
 Billing &amp; ID Compare
 </Button>
 </Link>
 <Label htmlFor="month" className="whitespace-nowrap font-medium">Select Month:</Label>
 <Input
 id="month"
 type="month"
 value={data.month}
 onChange={handleMonthChange}
 min="2020-01"
 max={new Date().toISOString().slice(0, 7)}
 className="w-full sm:w-44"
 />
 </div>
 </div>

 {/* Action Groups: Payroll & Overtime */}
 <div className="grid grid-cols-1 lg:grid-cols-2 gap-3">
 {/* Payroll Actions */}
 <div className="flex flex-wrap items-center gap-2 rounded-lg border bg-card p-3">
 <span className="text-xs font-semibold uppercase tracking-wider text-muted-foreground mr-1">
 Payroll:
 </span>
 <Button size="sm" onClick={handleDownloadTemplate} className="bg-blue-600 hover:bg-blue-700 text-white">
 <Download className="h-3.5 w-3.5 mr-1.5" />
 Template
 </Button>

 <Dialog
 open={isBulkUploadOpen}
 onOpenChange={(open) => {
 setIsBulkUploadOpen(open);
 if (!open) reset();
 }}
 >
 <DialogTrigger asChild>
 <Button size="sm" className="bg-green-600 hover:bg-green-700 text-white">
 <Upload className="h-3.5 w-3.5 mr-1.5" />
 Upload Payroll
 </Button>
 </DialogTrigger>
 <DialogContent className="p-4 sm:max-w-md w-full">
 <DialogHeader>
 <DialogTitle>Upload Twellium Data</DialogTitle>
 </DialogHeader>
 <form onSubmit={handleBulkUpload}>
 <div className="grid gap-4 py-4">
 <div className="grid gap-2">
 <Label htmlFor="file">Upload Excel File</Label>
 <Input
 id="file"
 type="file"
 accept=".xlsx,.xls,.csv,.ods"
 onChange={(e) => {
 const file = e.target.files?.[0];
 if (file) setData("file", file);
 }}
 />
 <p className="text-xs text-muted-foreground">
 Supports the Twellium Kumasi &ldquo;SBP COMPANY&rdquo; invoice payroll workbook (Row 6 headers: ID, NAME, DAYS, HRS, ..., TAKE HOME) and the standard flat template.
 </p>
 {errors.file && <p className="text-red-500 text-sm">{errors.file}</p>}
 </div>
 </div>
 <DialogFooter className="flex flex-col sm:flex-row sm:justify-end gap-2">
 <Button type="submit" disabled={processing || !data.file}>
 Upload
 </Button>
 </DialogFooter>
 </form>
 </DialogContent>
 </Dialog>

 <Button size="sm" onClick={handleExport} className="bg-purple-600 hover:bg-purple-700 text-white">
 <Download className="h-3.5 w-3.5 mr-1.5" />
 Export
 </Button>
 <Button size="sm" variant="destructive" onClick={handleDelete} disabled={processing}>
 <Trash2 className="h-3.5 w-3.5 mr-1.5" />
 Delete
 </Button>
 </div>

 {/* Overtime (OT) Actions */}
 <div className="flex flex-wrap items-center gap-2 rounded-lg border bg-card p-3">
 <span className="text-xs font-semibold uppercase tracking-wider text-amber-700 mr-1">
 Overtime (OT):
 </span>
 <Button
 size="sm"
 onClick={handleDownloadOtTemplate}
 variant="outline"
 className="border-amber-500 text-amber-700 hover:bg-amber-50"
 >
 <Download className="h-3.5 w-3.5 mr-1.5" />
 OT Template
 </Button>

 <Dialog
 open={isOtUploadOpen}
 onOpenChange={(open) => {
 setIsOtUploadOpen(open);
 if (open) setOtData("month", data.month);
 if (!open) resetOt();
 }}
 >
 <DialogTrigger asChild>
 <Button size="sm" className="bg-amber-600 hover:bg-amber-700 text-white">
 <Clock className="h-3.5 w-3.5 mr-1.5" />
 Upload OT {otCount > 0 ? `(${otCount})` : ""}
 </Button>
 </DialogTrigger>
 <DialogContent className="p-4 sm:max-w-md w-full">
 <DialogHeader>
 <DialogTitle>Upload Twellium Overtime (OT) — {formattedMonth}</DialogTitle>
 </DialogHeader>
 <form onSubmit={handleOtUpload}>
 <div className="grid gap-4 py-4">
 <div className="grid gap-2">
 <Label htmlFor="ot-month">Month</Label>
 <Input
 id="ot-month"
 type="month"
 value={otData.month}
 onChange={(e) => setOtData("month", e.target.value)}
 required
 />
 </div>
 <div className="grid gap-2">
 <div className="flex items-center justify-between">
 <Label htmlFor="ot-file">Upload OT Excel / CSV File</Label>
 <Button type="button" variant="link" size="sm" className="h-auto p-0 text-amber-700" onClick={handleDownloadOtTemplate}>
 <Download className="h-3.5 w-3.5 mr-1" />
 Download OT Template
 </Button>
 </div>
 <Input
 id="ot-file"
 type="file"
 accept=".xlsx,.xls,.csv,.ods"
 onChange={(e) => {
 const file = e.target.files?.[0];
 if (file) setOtData("file", file);
 }}
 />
 <p className="text-xs text-muted-foreground">
 Columns: STAFF ID, STAFF, TOT. WORKDAY OT (1.50), WORKDAY OT AMNT., TOT. OFFDAY &amp; HOLIDAY OT (2.00), OFFDAY &amp; HOLIDAY OT AMNT., TOTAL SPECIAL DAY OT, SPECIAL DAY OT AMNT., TOT. OT, TOT. OT AMT.
 </p>
 {otErrors.file && <p className="text-red-500 text-sm">{otErrors.file}</p>}
 </div>
 </div>
 <DialogFooter className="flex flex-col sm:flex-row sm:justify-end gap-2">
 <Button type="submit" disabled={otProcessing || !otData.file}>
 {otProcessing ? "Uploading..." : "Upload OT"}
 </Button>
 </DialogFooter>
 </form>
 </DialogContent>
 </Dialog>

 <Button
 size="sm"
 onClick={handleExportOt}
 disabled={otCount === 0}
 className="bg-teal-600 hover:bg-teal-700 text-white"
 >
 <Download className="h-3.5 w-3.5 mr-1.5" />
 Export OT {otCount > 0 ? `(${otCount})` : ""}
 </Button>
 <Button
 size="sm"
 variant="outline"
 onClick={handleDeleteOt}
 disabled={otProcessing || otCount === 0}
 className="border-red-400 text-red-600 hover:bg-red-50"
 >
 <Trash2 className="h-3.5 w-3.5 mr-1.5" />
 Delete OT
 </Button>
 </div>
 </div>

 {/* Search & Sort Filter Bar */}
 <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
 <div className="flex items-center gap-2">
 <Label htmlFor="search" className="whitespace-nowrap">Search:</Label>
 <Input
 id="search"
 type="text"
 value={search}
 onChange={handleSearchChange}
 onKeyUp={handleSearchSort}
 placeholder="Search by Staff ID, Name, or Bank..."
 className="w-full sm:w-64"
 />
 </div>
 <div className="flex items-center gap-2">
 <Label htmlFor="sort" className="whitespace-nowrap">Sort By:</Label>
 <Select value={sort} onValueChange={handleSortChange}>
 <SelectTrigger id="sort" className="w-full sm:w-52">
 <SelectValue placeholder="Sort By" />
 </SelectTrigger>
 <SelectContent>
 <SelectItem value="employ:asc">Staff ID (Asc)</SelectItem>
 <SelectItem value="employ:desc">Staff ID (Desc)</SelectItem>
 <SelectItem value="name:asc">Name (Asc)</SelectItem>
 <SelectItem value="name:desc">Name (Desc)</SelectItem>
 <SelectItem value="shop:asc">Department (Asc)</SelectItem>
 <SelectItem value="shop:desc">Department (Desc)</SelectItem>
 <SelectItem value="bank:asc">Bank Name (Asc)</SelectItem>
 <SelectItem value="bank:desc">Bank Name (Desc)</SelectItem>
 </SelectContent>
 </Select>
 </div>
 </div>
 </div>
 <Card>
 <CardHeader>
 <CardTitle>Twellium Salary Summary for {formattedMonth}</CardTitle>
 </CardHeader>
 <CardContent>
 <div className="mb-4">
 Showing {records.data.length} of {searchCount ?? totalRecords} records
 {searchCount !== null && ` (filtered from ${totalRecords})`}
 </div>
 {records.data.length > 0 ? (
 <div className="block md:hidden space-y-4">
 {records.data.map((record, index) => (
 <div key={`${record.employ}-${index}`} className="border rounded-lg p-4 bg-background">
 <div className="flex flex-col gap-2">
 <div className="font-semibold">{record.name}</div>
 <div className="text-sm text-muted-foreground">Staff ID: {record.employ}</div>
 <div className="text-sm text-muted-foreground">Department: {record.shop || ""}</div>
 <div className="text-sm text-muted-foreground">Bank: {record.bank || ""}</div>
 <div className="text-sm text-muted-foreground">Account: {record.account || ""}</div>
 <div className="text-sm text-muted-foreground">Branch Code: {record.code || ""}</div>
 <div className="text-sm text-muted-foreground">Branch: {record.branch || ""}</div>
 <div className="text-sm text-muted-foreground">Net Pay: {record.netpay != null ? Number(record.netpay).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }) : ""}</div>
 </div>
 </div>
 ))}
 </div>
 ) : (
 <p className="text-center text-gray-500">No records found for the selected month.</p>
 )}
 {records.data.length > 0 && (
 <div className="hidden md:block">
 <Table>
 <TableHeader>
 <TableRow>
 <TableHead>
 <Button variant="ghost" onClick={() => handleSortChange(`employ:${sort === "employ:asc" ? "desc" : "asc"}`)}>
 Staff ID {sort === "employ:asc" ? "↑" : sort === "employ:desc" ? "↓" : ""}
 </Button>
 </TableHead>
 <TableHead>
 <Button variant="ghost" onClick={() => handleSortChange(`name:${sort === "name:asc" ? "desc" : "asc"}`)}>
 Name {sort === "name:asc" ? "↑" : sort === "name:desc" ? "↓" : ""}
 </Button>
 </TableHead>
 <TableHead>
 <Button variant="ghost" onClick={() => handleSortChange(`shop:${sort === "shop:asc" ? "desc" : "asc"}`)}>
 Department {sort === "shop:asc" ? "↑" : sort === "shop:desc" ? "↓" : ""}
 </Button>
 </TableHead>
 <TableHead>
 <Button variant="ghost" onClick={() => handleSortChange(`bank:${sort === "bank:asc" ? "desc" : "asc"}`)}>
 Bank Name {sort === "bank:asc" ? "↑" : sort === "bank:desc" ? "↓" : ""}
 </Button>
 </TableHead>
 <TableHead>Account</TableHead>
 <TableHead>Branch Code</TableHead>
 <TableHead>Branch</TableHead>
 <TableHead>Net Pay</TableHead>
 </TableRow>
 </TableHeader>
 <TableBody>
 {records.data.map((record, index) => (
 <TableRow key={`${record.employ}-${index}`}>
 <TableCell>{record.employ}</TableCell>
 <TableCell>{record.name}</TableCell>
 <TableCell>{record.shop || ""}</TableCell>
 <TableCell>{record.bank || ""}</TableCell>
 <TableCell>{record.account || ""}</TableCell>
 <TableCell>{record.code || ""}</TableCell>
 <TableCell>{record.branch || ""}</TableCell>
 <TableCell>{record.netpay != null ? Number(record.netpay).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }) : ""}</TableCell>
 </TableRow>
 ))}
 </TableBody>
 </Table>
 </div>
 )}
 {records.data.length > 0 && (
 <div className="flex justify-between items-center mt-4">
 <div>
 Showing {records.data.length} of {searchCount ?? totalRecords} records
 {searchCount !== null && ` (filtered from ${totalRecords})`}
 </div>
 <div className="flex gap-2">
 {records.links.map((link, index) => (
 <Button
 key={index}
 variant={link.active ? "default" : "outline"}
 disabled={!link.url}
 asChild={!!link.url}
 >
 {link.url ? (
 <Link
 href={link.url}
 preserveState
 preserveScroll
 data={{ month: data.month, search, sort: sort.split(':')[0], order: sort.split(':')[1] }}
 dangerouslySetInnerHTML={{ __html: link.label }}
 />
 ) : (
 <span dangerouslySetInnerHTML={{ __html: link.label }} />
 )}
 </Button>
 ))}
 </div>
 </div>
 )}
 </CardContent>
 </Card>
 </div>
 </AppLayout>
 </ErrorBoundary>
 );
}
