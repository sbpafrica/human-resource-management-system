import { useState, useMemo, useEffect } from "react";
import { Head, Link } from "@inertiajs/react";
import AppLayout from "@/layouts/app-layout";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle, CardDescription } from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Badge } from "@/components/ui/badge";
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from "@/components/ui/select";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";
import {
  ArrowLeft,
  ArrowRightLeft,
  CheckCircle2,
  AlertTriangle,
  XCircle,
  Database,
  Download,
  FileSpreadsheet,
  Loader2,
  Search,
  Sparkles,
  Trash2,
  Copy,
  Check,
  UserSearch,
} from "lucide-react";

interface AvailableMonth {
  month: string;
  label: string;
  table: string;
}

interface GeneratedFile {
  filename: string;
  size_bytes: number;
  created_at: string;
}

interface EmployeeSearchResult {
  staffid: string;
  employeename: string;
  company: string | null;
  shop: string | null;
  position: string | null;
}

interface Props {
  availableMonths?: AvailableMonth[];
  availableCompanies?: string[];
  generatedFiles?: GeneratedFile[];
}

interface DiffItem {
  field: string;
  doc1: number;
  doc2: number;
  delta: number;
}

interface CompareRow {
  row_number: number;
  doc1_id: string;
  doc2_id: string | null;
  doc1_name: string;
  doc2_name: string | null;
  department: string;
  role: string;
  match_type: "exact" | "reordered" | "fuzzy" | "unmatched";
  confidence: number;
  has_diffs: boolean;
  diffs: DiffItem[];
  doc1_basic: number;
  doc2_basic: number | null;
  doc1_cost: number;
  doc2_cost: number | null;
  doc1_total: number;
  doc2_c2c: number | null;
}

interface UnmatchedDoc2Row {
  row_number: number;
  staff_id: string;
  name: string;
  department: string;
  basic: number;
  staff_cost: number;
  c2c: number;
}

interface Doc2Option {
  staff_id: string;
  name: string;
  department: string;
}

interface AnalyzeResponse {
  token: string;
  doc1_meta: {
    doc1_type?: "billing" | "overtime";
    sheet_name: string;
    title: string;
    total_rows: number;
    secondary_sheets?: Array<{ name: string; rows: number }>;
  };
  doc2_meta: {
    sheet_name: string;
    total_rows: number;
    shifted_covid_detected: boolean;
  };
  summary: {
    doc1_total: number;
    doc2_total: number;
    matched: number;
    fuzzy: number;
    unmatched_doc1: number;
    unmatched_doc2: number;
    with_figure_diffs: number;
  };
  rows: CompareRow[];
  unmatched_doc2: UnmatchedDoc2Row[];
  doc2_options: Doc2Option[];
}

interface AiSuggestion {
  row_number: number;
  doc2_staff_id: string;
  doc2_name: string;
  confidence: number;
  reason: string;
}

interface AiAssistResponse {
  audit_summary: string[];
  suggested_matches: AiSuggestion[];
}

type FilterTab = "all" | "matched" | "unmatched" | "fuzzy" | "diffs" | "doc2_only";

const breadcrumbs = [
  { title: "Twellium", href: "/twelliumpay" },
  { title: "Billing & ID Comparison", href: "/twelliumpay/billing-compare" },
];

const PAGE_SIZE = 50;

export default function BillingCompare({
  availableMonths = [],
  availableCompanies = [],
  generatedFiles: initialGeneratedFiles = [],
}: Props) {
  const [sourceMode, setSourceMode] = useState<"employee_db" | "database" | "excel">("employee_db");
  const [selectedCompany, setSelectedCompany] = useState<string>("twellium_kumasi");
  const [selectedMonth, setSelectedMonth] = useState<string>(
    availableMonths[0]?.month || new Date().toISOString().slice(0, 7)
  );
  const [doc1File, setDoc1File] = useState<File | null>(null);
  const [doc2File, setDoc2File] = useState<File | null>(null);
  const [analyzing, setAnalyzing] = useState(false);
  const [aiLoading, setAiLoading] = useState(false);
  const [exporting, setExporting] = useState(false);
  const [errorMsg, setErrorMsg] = useState<string | null>(null);
  const [result, setResult] = useState<AnalyzeResponse | null>(null);
  const [aiResult, setAiResult] = useState<AiAssistResponse | null>(null);
  const [generatedFiles, setGeneratedFiles] = useState<GeneratedFile[]>(initialGeneratedFiles);
  const [deletingFile, setDeletingFile] = useState<string | null>(null);

  // Live Employee Name Search (newemployeedata)
  const [empSearchQuery, setEmpSearchQuery] = useState("");
  const [empSearchCompany, setEmpSearchCompany] = useState("all");
  const [empSearchResults, setEmpSearchResults] = useState<EmployeeSearchResult[]>([]);
  const [empSearching, setEmpSearching] = useState(false);
  const [copiedId, setCopiedId] = useState<string | null>(null);

  // Inline name-search picker for flagged/fuzzy rows
  const [pickerRow, setPickerRow] = useState<number | null>(null);
  const [pickerQuery, setPickerQuery] = useState("");

  const [activeTab, setActiveTab] = useState<FilterTab>("all");
  const [searchQuery, setSearchQuery] = useState("");
  const [page, setPage] = useState(1);
  const [overrides, setOverrides] = useState<Record<number, string>>({});

  const getCsrfToken = () =>
    document.querySelector('meta[name="csrf-token"]')?.getAttribute("content") || "";

  useEffect(() => {
    const q = empSearchQuery.trim();
    if (q.length < 2) {
      setEmpSearchResults([]);
      return;
    }

    const timer = setTimeout(async () => {
      setEmpSearching(true);
      try {
        const params = new URLSearchParams({
          q,
          company: empSearchCompany,
        });
        const res = await fetch(`/twelliumpay/billing-compare/search-employees?${params.toString()}`, {
          headers: { Accept: "application/json" },
        });
        if (res.ok) {
          const data = await res.json();
          setEmpSearchResults(data.employees || []);
        }
      } catch {
        // Ignore transient search errors
      } finally {
        setEmpSearching(false);
      }
    }, 250);

    return () => clearTimeout(timer);
  }, [empSearchQuery, empSearchCompany]);

  const handleCopyStaffId = (id: string) => {
    navigator.clipboard?.writeText(id);
    setCopiedId(id);
    setTimeout(() => setCopiedId(null), 1500);
  };

  const handleAnalyze = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!doc1File) {
      setErrorMsg("Please select Document 1 (Client Billing Sheet).");
      return;
    }
    if (sourceMode === "database" && !selectedMonth) {
      setErrorMsg("Please select a Twellium payroll month from the database.");
      return;
    }
    if (sourceMode === "excel" && !doc2File) {
      setErrorMsg("Please select Document 2 (Excel) or switch to Database mode.");
      return;
    }

    setAnalyzing(true);
    setErrorMsg(null);
    setResult(null);
    setAiResult(null);
    setOverrides({});
    setPage(1);

    try {
      const formData = new FormData();
      formData.append("source_mode", sourceMode);
      formData.append("doc1", doc1File);
      if (sourceMode === "employee_db") {
        formData.append("company", selectedCompany);
      } else if (sourceMode === "database") {
        formData.append("month", selectedMonth);
      } else if (doc2File) {
        formData.append("doc2", doc2File);
      }

      const res = await fetch("/twelliumpay/billing-compare/analyze", {
        method: "POST",
        headers: {
          "X-CSRF-TOKEN": getCsrfToken(),
          Accept: "application/json",
        },
        body: formData,
      });

      const data = await res.json();
      if (!res.ok) {
        throw new Error(data.message || "Failed to analyze files.");
      }

      setResult(data as AnalyzeResponse);
      setActiveTab("all");
    } catch (err: any) {
      setErrorMsg(err.message || "An unexpected error occurred.");
    } finally {
      setAnalyzing(false);
    }
  };

  const handleAiAssist = async () => {
    if (!result) return;
    setAiLoading(true);
    setErrorMsg(null);

    try {
      const res = await fetch("/twelliumpay/billing-compare/ai-assist", {
        method: "POST",
        headers: {
          "Content-Type": "application/json",
          "X-CSRF-TOKEN": getCsrfToken(),
          Accept: "application/json",
        },
        body: JSON.stringify({ token: result.token }),
      });

      const data = await res.json();
      if (!res.ok) {
        throw new Error(data.message || "AI analysis failed.");
      }

      setAiResult(data as AiAssistResponse);
    } catch (err: any) {
      setErrorMsg(err.message || "AI analysis failed.");
    } finally {
      setAiLoading(false);
    }
  };

  const applyAllAiMatches = () => {
    if (!aiResult) return;
    setOverrides((prev) => {
      const next = { ...prev };
      for (const s of aiResult.suggested_matches) {
        next[s.row_number] = s.doc2_staff_id;
      }
      return next;
    });
  };

  const handleExport = async () => {
    if (!result) return;
    setExporting(true);
    setErrorMsg(null);

    try {
      const res = await fetch("/twelliumpay/billing-compare/export", {
        method: "POST",
        headers: {
          "Content-Type": "application/json",
          "X-CSRF-TOKEN": getCsrfToken(),
        },
        body: JSON.stringify({
          token: result.token,
          overrides,
        }),
      });

      if (!res.ok) {
        const errData = await res.json().catch(() => ({}));
        throw new Error(errData.message || "Failed to generate Excel file.");
      }

      const blob = await res.blob();
      const url = window.URL.createObjectURL(blob);
      const a = document.createElement("a");
      a.href = url;
      const disposition = res.headers.get("Content-Disposition");
      const match = disposition?.match(/filename="?([^"]+)"?/);
      a.download =
        match?.[1] ||
        (result.doc1_meta.doc1_type === "overtime"
          ? "twellium_overtime_matched.xlsx"
          : "twellium_billing_matched.xlsx");
      document.body.appendChild(a);
      a.click();
      a.remove();
      window.URL.revokeObjectURL(url);

      // Refresh saved generated files list
      const listRes = await fetch("/twelliumpay/billing-compare/downloads", {
        headers: { Accept: "application/json" },
      });
      if (listRes.ok) {
        const listData = await listRes.json();
        setGeneratedFiles(listData.files || []);
      }
    } catch (err: any) {
      setErrorMsg(err.message || "Export failed.");
    } finally {
      setExporting(false);
    }
  };

  const handleDeleteGeneratedFile = async (filename: string) => {
    setDeletingFile(filename);
    setErrorMsg(null);
    try {
      const res = await fetch(
        `/twelliumpay/billing-compare/downloads/${encodeURIComponent(filename)}`,
        {
          method: "DELETE",
          headers: {
            "X-CSRF-TOKEN": getCsrfToken(),
            Accept: "application/json",
          },
        }
      );
      const data = await res.json();
      if (!res.ok) {
        throw new Error(data.message || "Failed to delete file.");
      }
      setGeneratedFiles(data.files || []);
    } catch (err: any) {
      setErrorMsg(err.message || "Delete failed.");
    } finally {
      setDeletingFile(null);
    }
  };

  const handleDeleteSession = async () => {
    if (!result) return;
    try {
      await fetch(`/twelliumpay/billing-compare/session/${encodeURIComponent(result.token)}`, {
        method: "DELETE",
        headers: {
          "X-CSRF-TOKEN": getCsrfToken(),
          Accept: "application/json",
        },
      });
    } catch {
      // Ignore network error on cleanup
    }
    setResult(null);
    setAiResult(null);
    setOverrides({});
    setDoc1File(null);
    setDoc2File(null);
    setErrorMsg(null);
  };

  const formatBytes = (bytes: number) => {
    if (bytes < 1024) return `${bytes} B`;
    if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`;
    return `${(bytes / (1024 * 1024)).toFixed(2)} MB`;
  };

  const filteredRows = useMemo(() => {
    if (!result) return [];
    const q = searchQuery.trim().toLowerCase();

    return result.rows.filter((row) => {
      const effectiveDoc2Id = overrides[row.row_number] || row.doc2_id;
      const isUnmatched = !effectiveDoc2Id;

      if (activeTab === "matched" && isUnmatched) return false;
      if (activeTab === "unmatched" && !isUnmatched) return false;
      if (activeTab === "fuzzy" && row.match_type !== "fuzzy") return false;
      if (activeTab === "diffs" && !row.has_diffs) return false;

      if (!q) return true;
      return (
        row.doc1_id.toLowerCase().includes(q) ||
        (effectiveDoc2Id && effectiveDoc2Id.toLowerCase().includes(q)) ||
        row.doc1_name.toLowerCase().includes(q) ||
        (row.doc2_name && row.doc2_name.toLowerCase().includes(q)) ||
        row.department.toLowerCase().includes(q) ||
        row.role.toLowerCase().includes(q)
      );
    });
  }, [result, activeTab, searchQuery, overrides]);

  const filteredDoc2Only = useMemo(() => {
    if (!result) return [];
    const q = searchQuery.trim().toLowerCase();
    if (!q) return result.unmatched_doc2;
    return result.unmatched_doc2.filter(
      (r) =>
        r.staff_id.toLowerCase().includes(q) ||
        r.name.toLowerCase().includes(q) ||
        r.department.toLowerCase().includes(q)
    );
  }, [result, searchQuery]);

  const currentList = activeTab === "doc2_only" ? filteredDoc2Only : filteredRows;
  const totalPages = Math.max(1, Math.ceil(currentList.length / PAGE_SIZE));
  const safePage = Math.min(page, totalPages);
  const paginatedRows = currentList.slice((safePage - 1) * PAGE_SIZE, safePage * PAGE_SIZE);

  const overrideResolvedCount = useMemo(() => {
    if (!result) return 0;
    return result.rows.filter(
      (r) => r.match_type === "unmatched" && Boolean(overrides[r.row_number]?.trim())
    ).length;
  }, [result, overrides]);

  return (
    <AppLayout breadcrumbs={breadcrumbs}>
      <Head title="Twellium Billing & ID Comparison" />

      <div className="space-y-6 p-4 pb-20 md:p-6 md:pb-20">
        <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
          <div>
            <div className="flex items-center gap-2">
              <Link href="/twelliumpay">
                <Button variant="outline" size="sm">
                  <ArrowLeft className="mr-1.5 h-4 w-4" />
                  Back to Twellium
                </Button>
              </Link>
              <h1 className="text-2xl font-bold tracking-tight">
                Twellium Billing &amp; ID Comparison Portal
              </h1>
            </div>
            <p className="mt-1 text-sm text-muted-foreground">
              Compare the Client Billing Sheet (Doc 1) against the Master Payroll / C2C Sheet (Doc 2),
              flag unmatched staff, and generate a new Excel keeping Doc 1&apos;s billing info with Doc 2&apos;s{" "}
              <code className="rounded bg-muted px-1 py-0.5 text-xs">SBPTWLM...</code> Staff IDs.
            </p>
          </div>

          {generatedFiles.length > 0 && (
          <Card>
            <CardHeader className="pb-3">
              <CardTitle className="flex items-center gap-2 text-base">
                <FileSpreadsheet className="h-4 w-4 text-emerald-600" />
                Generated Excel Files ({generatedFiles.length})
              </CardTitle>
              <CardDescription>
                Previously generated matched billing Excel files ready to download or delete.
              </CardDescription>
            </CardHeader>
            <CardContent>
              <div className="overflow-x-auto rounded-md border">
                <Table>
                  <TableHeader>
                    <TableRow>
                      <TableHead>File Name</TableHead>
                      <TableHead>Generated At</TableHead>
                      <TableHead>Size</TableHead>
                      <TableHead className="text-right">Actions</TableHead>
                    </TableRow>
                  </TableHeader>
                  <TableBody>
                    {generatedFiles.map((f) => (
                      <TableRow key={f.filename}>
                        <TableCell className="font-mono text-xs font-medium">{f.filename}</TableCell>
                        <TableCell className="text-xs text-muted-foreground">{f.created_at}</TableCell>
                        <TableCell className="text-xs text-muted-foreground">
                          {formatBytes(f.size_bytes)}
                        </TableCell>
                        <TableCell className="text-right">
                          <div className="flex justify-end gap-2">
                            <a
                              href={`/twelliumpay/billing-compare/downloads/${encodeURIComponent(f.filename)}`}
                            >
                              <Button type="button" size="sm" variant="outline">
                                <Download className="mr-1.5 h-3.5 w-3.5" />
                                Download
                              </Button>
                            </a>
                            <Button
                              type="button"
                              size="sm"
                              variant="destructive"
                              disabled={deletingFile === f.filename}
                              onClick={() => handleDeleteGeneratedFile(f.filename)}
                            >
                              {deletingFile === f.filename ? (
                                <Loader2 className="h-3.5 w-3.5 animate-spin" />
                              ) : (
                                <Trash2 className="mr-1.5 h-3.5 w-3.5" />
                              )}
                              Delete
                            </Button>
                          </div>
                        </TableCell>
                      </TableRow>
                    ))}
                  </TableBody>
                </Table>
              </div>
            </CardContent>
          </Card>
        )}

        {result && (
            <div className="flex flex-wrap items-center gap-2">
              <Button
                type="button"
                onClick={handleAiAssist}
                disabled={aiLoading}
                variant="outline"
                className="border-purple-600 text-purple-700 hover:bg-purple-50"
                size="lg"
              >
                {aiLoading ? (
                  <Loader2 className="mr-2 h-4 w-4 animate-spin" />
                ) : (
                  <Sparkles className="mr-2 h-4 w-4" />
                )}
                AI Match &amp; Audit
              </Button>
              <Button
                onClick={handleExport}
                disabled={exporting}
                className="bg-emerald-600 text-white hover:bg-emerald-700"
                size="lg"
              >
                {exporting ? (
                  <Loader2 className="mr-2 h-4 w-4 animate-spin" />
                ) : (
                  <Download className="mr-2 h-4 w-4" />
                )}
                Create &amp; Download New Excel
              </Button>
              <Button
                type="button"
                variant="destructive"
                size="lg"
                onClick={handleDeleteSession}
              >
                <Trash2 className="mr-2 h-4 w-4" />
                Delete / Clear
              </Button>
            </div>
          )}
        </div>

        {errorMsg && (
          <div className="flex items-center gap-2 rounded-lg border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-800">
            <XCircle className="h-4 w-4 shrink-0" />
            <span>{errorMsg}</span>
          </div>
        )}

        <Card>
          <CardHeader className="pb-3">
            <CardTitle className="flex items-center gap-2 text-base">
              <UserSearch className="h-4 w-4 text-blue-600" />
              Search Employee by Name (System Database)
            </CardTitle>
            <CardDescription>
              Look up any employee in <code>newemployeedata</code> by name (or Staff ID) to verify their system ID.
            </CardDescription>
          </CardHeader>
          <CardContent className="space-y-3">
            <div className="flex flex-col gap-2 sm:flex-row">
              <div className="relative flex-1">
                <Search className="absolute left-2.5 top-2.5 h-4 w-4 text-muted-foreground" />
                <Input
                  placeholder="Type employee name (min 2 characters)..."
                  className="pl-8"
                  value={empSearchQuery}
                  onChange={(e) => setEmpSearchQuery(e.target.value)}
                />
              </div>
              <Select value={empSearchCompany} onValueChange={setEmpSearchCompany}>
                <SelectTrigger className="w-full shrink-0 sm:w-64">
                  <SelectValue placeholder="Filter by client" />
                </SelectTrigger>
                <SelectContent className="max-h-72">
                  <SelectItem value="all">All Clients</SelectItem>
                  <SelectItem value="twellium_kumasi">Twellium Kumasi Only</SelectItem>
                  <SelectItem value="twellium_auto">Twellium (All Branches)</SelectItem>
                  {availableCompanies.map((c) => (
                    <SelectItem key={c} value={c}>
                      {c}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            </div>

            {empSearching && (
              <div className="flex items-center gap-2 text-xs text-muted-foreground">
                <Loader2 className="h-3.5 w-3.5 animate-spin" />
                Searching employee database...
              </div>
            )}

            {!empSearching && empSearchQuery.trim().length >= 2 && empSearchResults.length === 0 && (
              <p className="text-xs text-muted-foreground">
                No employees found matching &ldquo;{empSearchQuery.trim()}&rdquo;.
              </p>
            )}

            {empSearchResults.length > 0 && (
              <div className="max-h-64 overflow-y-auto rounded-md border">
                <Table>
                  <TableHeader>
                    <TableRow>
                      <TableHead>System Staff ID</TableHead>
                      <TableHead>Employee Name</TableHead>
                      <TableHead>Company</TableHead>
                      <TableHead>Position / Shop</TableHead>
                      <TableHead className="text-right">Copy</TableHead>
                    </TableRow>
                  </TableHeader>
                  <TableBody>
                    {empSearchResults.map((emp) => (
                      <TableRow key={emp.staffid}>
                        <TableCell className="font-mono text-xs font-semibold text-emerald-700">
                          {emp.staffid}
                        </TableCell>
                        <TableCell className="text-sm font-medium">{emp.employeename}</TableCell>
                        <TableCell className="text-xs">{emp.company || "—"}</TableCell>
                        <TableCell className="text-xs text-muted-foreground">
                          {[emp.position, emp.shop].filter(Boolean).join(" — ") || "—"}
                        </TableCell>
                        <TableCell className="text-right">
                          <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            onClick={() => handleCopyStaffId(emp.staffid)}
                          >
                            {copiedId === emp.staffid ? (
                              <>
                                <Check className="mr-1 h-3.5 w-3.5 text-emerald-600" />
                                Copied
                              </>
                            ) : (
                              <>
                                <Copy className="mr-1 h-3.5 w-3.5" />
                                Copy ID
                              </>
                            )}
                          </Button>
                        </TableCell>
                      </TableRow>
                    ))}
                  </TableBody>
                </Table>
              </div>
            )}
          </CardContent>
        </Card>

        <form onSubmit={handleAnalyze}>
          <div className="grid gap-4 md:grid-cols-2">
            <Card>
              <CardHeader className="pb-3">
                <CardTitle className="flex items-center gap-2 text-base">
                  <FileSpreadsheet className="h-4 w-4 text-blue-600" />
                  Document 1 — Billing or Overtime Sheet (Data Source)
                </CardTitle>
                <CardDescription>
                  Auto-detects both <strong>Billing Summary</strong> (<code>billing_SBP_COMPANY_...xlsx</code>) and{" "}
                  <strong>Overtime Summary</strong> (<code>SBP TWELLIUM DEC26 OT.xlsx</code>) — including{" "}
                  <code>Policy Component Audit</code>. No separate button needed.
                </CardDescription>
              </CardHeader>
              <CardContent>
                <Label htmlFor="doc1" className="sr-only">
                  Document 1
                </Label>
                <Input
                  id="doc1"
                  type="file"
                  accept=".xlsx,.xls"
                  onChange={(e) => setDoc1File(e.target.files?.[0] || null)}
                />
                {doc1File && (
                  <p className="mt-2 text-xs text-muted-foreground">
                    Selected: <span className="font-medium text-foreground">{doc1File.name}</span>
                  </p>
                )}
              </CardContent>
            </Card>

            <Card>
              <CardHeader className="pb-3">
                <div className="flex flex-wrap items-center justify-between gap-2">
                  <CardTitle className="flex items-center gap-2 text-base">
                    {sourceMode === "excel" ? (
                      <FileSpreadsheet className="h-4 w-4 text-emerald-600" />
                    ) : (
                      <Database className="h-4 w-4 text-emerald-600" />
                    )}
                    System ID Source —{" "}
                    {sourceMode === "employee_db"
                      ? "Employee Data"
                      : sourceMode === "database"
                        ? "Payroll Table"
                        : "Excel File"}
                  </CardTitle>
                  <div className="flex rounded-md border p-0.5 text-xs">
                    <button
                      type="button"
                      onClick={() => setSourceMode("employee_db")}
                      className={`rounded px-2 py-1 font-medium transition ${
                        sourceMode === "employee_db"
                          ? "bg-emerald-600 text-white"
                          : "text-muted-foreground hover:text-foreground"
                      }`}
                    >
                      Employee Data
                    </button>
                    <button
                      type="button"
                      onClick={() => setSourceMode("database")}
                      className={`rounded px-2 py-1 font-medium transition ${
                        sourceMode === "database"
                          ? "bg-emerald-600 text-white"
                          : "text-muted-foreground hover:text-foreground"
                      }`}
                    >
                      Payroll Table
                    </button>
                    <button
                      type="button"
                      onClick={() => setSourceMode("excel")}
                      className={`rounded px-2 py-1 font-medium transition ${
                        sourceMode === "excel"
                          ? "bg-emerald-600 text-white"
                          : "text-muted-foreground hover:text-foreground"
                      }`}
                    >
                      Excel
                    </button>
                  </div>
                </div>
                <CardDescription>
                  {sourceMode === "employee_db"
                    ? "Compare Document 1 against Employee Portal records (newemployeedata) and replace IDs with the system Staff ID."
                    : sourceMode === "database"
                      ? "Compare Document 1 against a Twellium monthly payroll table (twellium<month><yy>)."
                      : "Upload a second Excel file containing SBPTWLM... Staff IDs."}
                </CardDescription>
              </CardHeader>
              <CardContent>
                {sourceMode === "employee_db" ? (
                  <div className="space-y-2">
                    <Label htmlFor="emp-company">Employee Company Filter</Label>
                    <Select value={selectedCompany} onValueChange={setSelectedCompany}>
                      <SelectTrigger id="emp-company" className="w-full">
                        <SelectValue placeholder="Select client" />
                      </SelectTrigger>
                      <SelectContent className="max-h-72">
                        <SelectItem value="twellium_kumasi">Twellium Kumasi Only (Excludes Accra)</SelectItem>
                        <SelectItem value="twellium_auto">Twellium (All Branches: Auto)</SelectItem>
                        <SelectItem value="all">All Clients in Employee Data</SelectItem>
                        {availableCompanies.map((c) => (
                          <SelectItem key={c} value={c}>
                            {c}
                          </SelectItem>
                        ))}
                      </SelectContent>
                    </Select>
                    <p className="text-xs text-muted-foreground">
                      Defaults to <strong>Twellium Kumasi</strong> (excludes Accra) in <code>newemployeedata</code> and replaces Doc 1 IDs with system <code>staffid</code>.
                    </p>
                  </div>
                ) : sourceMode === "database" ? (
                  <div className="space-y-2">
                    <Label htmlFor="db-month">Twellium Payroll Month</Label>
                    {availableMonths.length > 0 ? (
                      <Select value={selectedMonth} onValueChange={setSelectedMonth}>
                        <SelectTrigger id="db-month" className="w-full">
                          <SelectValue placeholder="Select month" />
                        </SelectTrigger>
                        <SelectContent className="max-h-72">
                          {availableMonths.map((m) => (
                            <SelectItem key={m.month} value={m.month}>
                              {m.label} ({m.table})
                            </SelectItem>
                          ))}
                        </SelectContent>
                      </Select>
                    ) : (
                      <Input
                        id="db-month"
                        type="month"
                        value={selectedMonth}
                        onChange={(e) => setSelectedMonth(e.target.value)}
                      />
                    )}
                    <p className="text-xs text-muted-foreground">
                      Pulls <code>SBPTWLM...</code> Staff IDs &amp; payroll figures from the selected month&apos;s Twellium database table.
                    </p>
                  </div>
                ) : (
                  <>
                    <Label htmlFor="doc2" className="sr-only">
                      Document 2
                    </Label>
                    <Input
                      id="doc2"
                      type="file"
                      accept=".xlsx,.xls"
                      onChange={(e) => setDoc2File(e.target.files?.[0] || null)}
                    />
                    {doc2File && (
                      <p className="mt-2 text-xs text-muted-foreground">
                        Selected: <span className="font-medium text-foreground">{doc2File.name}</span>
                      </p>
                    )}
                  </>
                )}
              </CardContent>
            </Card>
          </div>

          <div className="mt-4 flex justify-end">
            <Button
              type="submit"
              disabled={
                analyzing ||
                !doc1File ||
                (sourceMode === "database" && !selectedMonth) ||
                (sourceMode === "excel" && !doc2File)
              }
              size="lg"
            >
              {analyzing ? (
                <>
                  <Loader2 className="mr-2 h-4 w-4 animate-spin" />
                  Comparing...
                </>
              ) : (
                <>
                  <ArrowRightLeft className="mr-2 h-4 w-4" />
                  {sourceMode === "excel"
                    ? "Compare Both Documents"
                    : "Compare with System Data"}
                </>
              )}
            </Button>
          </div>
        </form>

        {generatedFiles.length > 0 && (
          <Card>
            <CardHeader className="pb-3">
              <CardTitle className="flex items-center gap-2 text-base">
                <FileSpreadsheet className="h-4 w-4 text-emerald-600" />
                Generated Excel Files ({generatedFiles.length})
              </CardTitle>
              <CardDescription>
                Previously generated matched billing Excel files ready to download or delete.
              </CardDescription>
            </CardHeader>
            <CardContent>
              <div className="overflow-x-auto rounded-md border">
                <Table>
                  <TableHeader>
                    <TableRow>
                      <TableHead>File Name</TableHead>
                      <TableHead>Generated At</TableHead>
                      <TableHead>Size</TableHead>
                      <TableHead className="text-right">Actions</TableHead>
                    </TableRow>
                  </TableHeader>
                  <TableBody>
                    {generatedFiles.map((f) => (
                      <TableRow key={f.filename}>
                        <TableCell className="font-mono text-xs font-medium">{f.filename}</TableCell>
                        <TableCell className="text-xs text-muted-foreground">{f.created_at}</TableCell>
                        <TableCell className="text-xs text-muted-foreground">
                          {formatBytes(f.size_bytes)}
                        </TableCell>
                        <TableCell className="text-right">
                          <div className="flex justify-end gap-2">
                            <a
                              href={`/twelliumpay/billing-compare/downloads/${encodeURIComponent(f.filename)}`}
                            >
                              <Button type="button" size="sm" variant="outline">
                                <Download className="mr-1.5 h-3.5 w-3.5" />
                                Download
                              </Button>
                            </a>
                            <Button
                              type="button"
                              size="sm"
                              variant="destructive"
                              disabled={deletingFile === f.filename}
                              onClick={() => handleDeleteGeneratedFile(f.filename)}
                            >
                              {deletingFile === f.filename ? (
                                <Loader2 className="h-3.5 w-3.5 animate-spin" />
                              ) : (
                                <Trash2 className="mr-1.5 h-3.5 w-3.5" />
                              )}
                              Delete
                            </Button>
                          </div>
                        </TableCell>
                      </TableRow>
                    ))}
                  </TableBody>
                </Table>
              </div>
            </CardContent>
          </Card>
        )}

        {result && (
          <>
            {aiResult && (
              <Card className="border-purple-200 bg-purple-50/40">
                <CardHeader className="pb-3">
                  <div className="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                    <CardTitle className="flex items-center gap-2 text-base text-purple-900">
                      <Sparkles className="h-4 w-4 text-purple-600" />
                      AI Reconciliation Audit &amp; Smart Match Suggestions
                    </CardTitle>
                    {aiResult.suggested_matches.length > 0 && (
                      <Button
                        type="button"
                        size="sm"
                        onClick={applyAllAiMatches}
                        className="bg-purple-600 text-white hover:bg-purple-700"
                      >
                        Apply All {aiResult.suggested_matches.length} AI Matches
                      </Button>
                    )}
                  </div>
                </CardHeader>
                <CardContent className="space-y-4">
                  {aiResult.audit_summary.length > 0 && (
                    <ul className="list-disc space-y-1 pl-5 text-sm text-purple-950">
                      {aiResult.audit_summary.map((point, idx) => (
                        <li key={idx}>{point}</li>
                      ))}
                    </ul>
                  )}

                  {aiResult.suggested_matches.length > 0 ? (
                    <div className="overflow-x-auto rounded-md border bg-white">
                      <Table>
                        <TableHeader>
                          <TableRow>
                            <TableHead>Doc 1 Row</TableHead>
                            <TableHead>Suggested SBPTWLM ID</TableHead>
                            <TableHead>Doc 2 Name</TableHead>
                            <TableHead>Confidence</TableHead>
                            <TableHead>AI Reason</TableHead>
                            <TableHead className="text-right">Action</TableHead>
                          </TableRow>
                        </TableHeader>
                        <TableBody>
                          {aiResult.suggested_matches.map((s) => {
                            const applied = overrides[s.row_number] === s.doc2_staff_id;
                            return (
                              <TableRow key={`${s.row_number}-${s.doc2_staff_id}`}>
                                <TableCell className="text-xs">{s.row_number}</TableCell>
                                <TableCell className="font-mono text-xs font-semibold text-purple-700">
                                  {s.doc2_staff_id}
                                </TableCell>
                                <TableCell className="text-sm">{s.doc2_name}</TableCell>
                                <TableCell>
                                  <Badge variant="outline">{s.confidence}%</Badge>
                                </TableCell>
                                <TableCell className="text-xs text-muted-foreground">{s.reason}</TableCell>
                                <TableCell className="text-right">
                                  <Button
                                    type="button"
                                    size="sm"
                                    variant={applied ? "secondary" : "default"}
                                    disabled={applied}
                                    onClick={() =>
                                      setOverrides((prev) => ({
                                        ...prev,
                                        [s.row_number]: s.doc2_staff_id,
                                      }))
                                    }
                                  >
                                    {applied ? "Applied" : "Apply"}
                                  </Button>
                                </TableCell>
                              </TableRow>
                            );
                          })}
                        </TableBody>
                      </Table>
                    </div>
                  ) : (
                    <p className="text-xs text-muted-foreground">
                      No additional AI match suggestions needed for unmatched rows.
                    </p>
                  )}
                </CardContent>
              </Card>
            )}

            <div className="flex flex-wrap items-center gap-2">
              <Badge
                variant="outline"
                className={
                  result.doc1_meta.doc1_type === "overtime"
                    ? "border-blue-300 bg-blue-50 text-blue-800"
                    : "border-emerald-300 bg-emerald-50 text-emerald-800"
                }
              >
                Detected:{" "}
                {result.doc1_meta.doc1_type === "overtime" ? "Overtime Summary" : "Billing Summary"}{" "}
                ({result.doc1_meta.sheet_name})
              </Badge>
              {result.doc1_meta.secondary_sheets && result.doc1_meta.secondary_sheets.length > 0 && (
                <Badge variant="outline" className="border-indigo-300 bg-indigo-50 text-indigo-800">
                  Also updating:{" "}
                  {result.doc1_meta.secondary_sheets
                    .map((s) => `${s.name} (${s.rows.toLocaleString()} rows)`)
                    .join(", ")}
                </Badge>
              )}
            </div>

            {result.doc2_meta.shifted_covid_detected && (
              <div className="flex items-center gap-2 rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                <AlertTriangle className="h-4 w-4 shrink-0" />
                <span>
                  Detected a 1-column shift in Document 2 (<code>VAT</code> under <code>COVID</code> header,{" "}
                  <code>C2C</code> under <code>VAT</code> header). Values were automatically aligned for accurate comparison.
                </span>
              </div>
            )}

            <div
              className={`grid gap-3 sm:grid-cols-2 ${
                result.doc1_meta.doc1_type === "overtime" ? "lg:grid-cols-5" : "lg:grid-cols-6"
              }`}
            >
              <Card>
                <CardContent className="p-4">
                  <p className="text-xs text-muted-foreground">Doc 1 Staff</p>
                  <p className="text-2xl font-bold">{result.summary.doc1_total}</p>
                </CardContent>
              </Card>
              <Card>
                <CardContent className="p-4">
                  <p className="text-xs text-muted-foreground">Doc 2 Staff</p>
                  <p className="text-2xl font-bold">{result.summary.doc2_total}</p>
                </CardContent>
              </Card>
              <Card className="border-emerald-200 bg-emerald-50/40">
                <CardContent className="p-4">
                  <p className="text-xs text-emerald-700">Matched (Got SBPTWLM ID)</p>
                  <p className="text-2xl font-bold text-emerald-700">
                    {result.summary.matched + overrideResolvedCount}
                  </p>
                </CardContent>
              </Card>
              <Card className="border-red-200 bg-red-50/40">
                <CardContent className="p-4">
                  <p className="text-xs text-red-700">Unmatched in Doc 1 (Flagged)</p>
                  <p className="text-2xl font-bold text-red-700">
                    {result.summary.unmatched_doc1 - overrideResolvedCount}
                  </p>
                </CardContent>
              </Card>
              {result.doc1_meta.doc1_type !== "overtime" && (
                <Card className="border-amber-200 bg-amber-50/40">
                  <CardContent className="p-4">
                    <p className="text-xs text-amber-800">Figure Differences</p>
                    <p className="text-2xl font-bold text-amber-800">
                      {result.summary.with_figure_diffs}
                    </p>
                  </CardContent>
                </Card>
              )}
              <Card>
                <CardContent className="p-4">
                  <p className="text-xs text-muted-foreground">Only in Doc 2</p>
                  <p className="text-2xl font-bold">{result.summary.unmatched_doc2}</p>
                </CardContent>
              </Card>
            </div>

            <Card>
              <CardHeader className="space-y-3 pb-4">
                <div className="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                  <div className="flex flex-wrap gap-2">
                    {(
                      [
                        ["all", `All (${result.rows.length})`],
                        ["matched", `Matched (${result.summary.matched})`],
                        ["unmatched", `Flagged / Unmatched (${result.summary.unmatched_doc1})`],
                        ["fuzzy", `Fuzzy (${result.summary.fuzzy})`],
                        ...(result.doc1_meta.doc1_type === "overtime"
                          ? []
                          : ([["diffs", `Figure Diffs (${result.summary.with_figure_diffs})`]] as [FilterTab, string][])),
                        ["doc2_only", `Only in Doc 2 (${result.summary.unmatched_doc2})`],
                      ] as [FilterTab, string][]
                    ).map(([tabKey, label]) => (
                      <Button
                        key={tabKey}
                        type="button"
                        variant={activeTab === tabKey ? "default" : "outline"}
                        size="sm"
                        onClick={() => {
                          setActiveTab(tabKey);
                          setPage(1);
                        }}
                      >
                        {label}
                      </Button>
                    ))}
                  </div>

                  <div className="relative w-full lg:w-72">
                    <Search className="absolute left-2.5 top-2.5 h-4 w-4 text-muted-foreground" />
                    <Input
                      placeholder="Search ID, name, department..."
                      className="pl-8"
                      value={searchQuery}
                      onChange={(e) => {
                        setSearchQuery(e.target.value);
                        setPage(1);
                      }}
                    />
                  </div>
                </div>
              </CardHeader>

              <CardContent>
                {activeTab === "doc2_only" ? (
                  <div className="overflow-x-auto rounded-md border">
                    <Table>
                      <TableHeader>
                        <TableRow>
                          <TableHead>Doc 2 Staff ID</TableHead>
                          <TableHead>Name</TableHead>
                          <TableHead>Department / Role</TableHead>
                          <TableHead className="text-right">Basic</TableHead>
                          <TableHead className="text-right">Staff Cost</TableHead>
                          <TableHead className="text-right">C2C</TableHead>
                        </TableRow>
                      </TableHeader>
                      <TableBody>
                        {(paginatedRows as UnmatchedDoc2Row[]).length === 0 ? (
                          <TableRow>
                            <TableCell colSpan={6} className="py-8 text-center text-muted-foreground">
                              No unmatched Document 2 records found.
                            </TableCell>
                          </TableRow>
                        ) : (
                          (paginatedRows as UnmatchedDoc2Row[]).map((r) => (
                            <TableRow key={`${r.row_number}-${r.staff_id}`}>
                              <TableCell className="font-mono font-medium">{r.staff_id}</TableCell>
                              <TableCell>{r.name}</TableCell>
                              <TableCell>{r.department}</TableCell>
                              <TableCell className="text-right">{r.basic.toFixed(2)}</TableCell>
                              <TableCell className="text-right">{r.staff_cost.toFixed(2)}</TableCell>
                              <TableCell className="text-right">{r.c2c.toFixed(2)}</TableCell>
                            </TableRow>
                          ))
                        )}
                      </TableBody>
                    </Table>
                  </div>
                ) : (
                  <div className="overflow-x-auto rounded-md border">
                    <Table>
                      <TableHeader>
                        <TableRow>
                          <TableHead>Row</TableHead>
                          <TableHead>Status</TableHead>
                          <TableHead>Doc 1 ID (Old)</TableHead>
                          <TableHead>Doc 2 ID (New Output ID)</TableHead>
                          <TableHead>Name (Doc 1 / Doc 2)</TableHead>
                          <TableHead>Dept / Role</TableHead>
                          <TableHead className="text-right">Doc 1 Basic</TableHead>
                          <TableHead className="text-right">Doc 2 Basic</TableHead>
                          <TableHead>Discrepancies</TableHead>
                        </TableRow>
                      </TableHeader>
                      <TableBody>
                        {(paginatedRows as CompareRow[]).length === 0 ? (
                          <TableRow>
                            <TableCell colSpan={9} className="py-8 text-center text-muted-foreground">
                              No matching records for the current filter.
                            </TableCell>
                          </TableRow>
                        ) : (
                          (paginatedRows as CompareRow[]).map((row) => {
                            const overrideVal = overrides[row.row_number] || "";
                            const effectiveId = overrideVal || row.doc2_id || "";
                            const isFlagged = !effectiveId;

                            return (
                              <TableRow
                                key={row.row_number}
                                className={isFlagged ? "bg-red-50/70" : row.has_diffs ? "bg-amber-50/40" : ""}
                              >
                                <TableCell className="text-xs text-muted-foreground">{row.row_number}</TableCell>
                                <TableCell>
                                  {isFlagged ? (
                                    <Badge variant="destructive" className="gap-1">
                                      <XCircle className="h-3 w-3" />
                                      FLAGGED
                                    </Badge>
                                  ) : row.match_type === "fuzzy" && !overrideVal ? (
                                    <Badge className="gap-1 bg-amber-500 text-white">
                                      <AlertTriangle className="h-3 w-3" />
                                      Fuzzy {row.confidence}%
                                    </Badge>
                                  ) : (
                                    <Badge className="gap-1 bg-emerald-600 text-white">
                                      <CheckCircle2 className="h-3 w-3" />
                                      {overrideVal ? "Manual" : row.match_type}
                                    </Badge>
                                  )}
                                </TableCell>
                                <TableCell className="font-mono text-xs">{row.doc1_id}</TableCell>
                                <TableCell>
                                  {isFlagged || row.match_type === "fuzzy" ? (
                                    <div className="relative flex flex-col gap-1">
                                      <div className="flex items-center gap-1">
                                        <Input
                                          placeholder="Assign ID or search name..."
                                          className="h-8 w-44 font-mono text-xs"
                                          value={overrideVal || row.doc2_id || ""}
                                          onChange={(e) =>
                                            setOverrides((prev) => ({
                                              ...prev,
                                              [row.row_number]: e.target.value,
                                            }))
                                          }
                                        />
                                        <Button
                                          type="button"
                                          size="sm"
                                          variant="outline"
                                          className="h-8 px-2 text-xs"
                                          onClick={() => {
                                            if (pickerRow === row.row_number) {
                                              setPickerRow(null);
                                            } else {
                                              setPickerRow(row.row_number);
                                              setPickerQuery(row.doc1_name.split(" ")[0] || "");
                                            }
                                          }}
                                        >
                                          <Search className="h-3.5 w-3.5" />
                                        </Button>
                                      </div>

                                      {pickerRow === row.row_number && (
                                        <div className="z-20 mt-1 w-72 rounded-md border bg-white p-2 shadow-lg">
                                          <Input
                                            placeholder="Filter by employee name..."
                                            className="mb-2 h-7 text-xs"
                                            value={pickerQuery}
                                            onChange={(e) => setPickerQuery(e.target.value)}
                                            autoFocus
                                          />
                                          <div className="max-h-40 overflow-y-auto space-y-1">
                                            {result.doc2_options
                                              .filter((opt) => {
                                                const pq = pickerQuery.trim().toLowerCase();
                                                if (!pq) return true;
                                                return (
                                                  opt.name.toLowerCase().includes(pq) ||
                                                  opt.staff_id.toLowerCase().includes(pq)
                                                );
                                              })
                                              .slice(0, 20)
                                              .map((opt) => (
                                                <button
                                                  key={opt.staff_id}
                                                  type="button"
                                                  className="flex w-full items-center justify-between rounded px-2 py-1 text-left text-xs hover:bg-muted"
                                                  onClick={() => {
                                                    setOverrides((prev) => ({
                                                      ...prev,
                                                      [row.row_number]: opt.staff_id,
                                                    }));
                                                    setPickerRow(null);
                                                  }}
                                                >
                                                  <span className="truncate font-medium">{opt.name}</span>
                                                  <span className="ml-2 shrink-0 font-mono text-emerald-700">
                                                    {opt.staff_id}
                                                  </span>
                                                </button>
                                              ))}
                                          </div>
                                        </div>
                                      )}
                                    </div>
                                  ) : (
                                    <span className="font-mono text-xs font-semibold text-emerald-700">
                                      {effectiveId}
                                    </span>
                                  )}
                                </TableCell>
                                <TableCell>
                                  <div className="text-sm font-medium">{row.doc1_name}</div>
                                  {row.doc2_name && row.doc2_name.toUpperCase() !== row.doc1_name.toUpperCase() && (
                                    <div className="text-xs text-muted-foreground">Doc 2: {row.doc2_name}</div>
                                  )}
                                </TableCell>
                                <TableCell className="text-xs">
                                  <div>{row.department}</div>
                                  {row.role && <div className="text-muted-foreground">{row.role}</div>}
                                </TableCell>
                                <TableCell className="text-right font-mono text-xs">
                                  {row.doc1_basic.toFixed(2)}
                                </TableCell>
                                <TableCell className="text-right font-mono text-xs">
                                  {row.doc2_basic !== null ? row.doc2_basic.toFixed(2) : "—"}
                                </TableCell>
                                <TableCell className="text-xs">
                                  {row.diffs.length === 0 ? (
                                    <span className="text-muted-foreground">None</span>
                                  ) : (
                                    <div className="space-y-0.5">
                                      {row.diffs.slice(0, 3).map((d) => (
                                        <div key={d.field} className="text-amber-800">
                                          <span className="font-medium">{d.field}:</span> {d.doc1.toFixed(2)} vs{" "}
                                          {d.doc2.toFixed(2)}
                                        </div>
                                      ))}
                                      {row.diffs.length > 3 && (
                                        <div className="text-muted-foreground">
                                          +{row.diffs.length - 3} more
                                        </div>
                                      )}
                                    </div>
                                  )}
                                </TableCell>
                              </TableRow>
                            );
                          })
                        )}
                      </TableBody>
                    </Table>

                    <datalist id="doc2-staff-options">
                      {result.doc2_options.map((opt) => (
                        <option key={opt.staff_id} value={opt.staff_id}>
                          {opt.name} ({opt.department})
                        </option>
                      ))}
                    </datalist>
                  </div>
                )}

                <div className="mt-4 flex items-center justify-between text-sm text-muted-foreground">
                  <span>
                    Showing {currentList.length === 0 ? 0 : (safePage - 1) * PAGE_SIZE + 1}–
                    {Math.min(safePage * PAGE_SIZE, currentList.length)} of {currentList.length} records
                  </span>
                  <div className="flex items-center gap-2">
                    <Button
                      variant="outline"
                      size="sm"
                      disabled={safePage <= 1}
                      onClick={() => setPage((p) => Math.max(1, p - 1))}
                    >
                      Previous
                    </Button>
                    <span>
                      Page {safePage} of {totalPages}
                    </span>
                    <Button
                      variant="outline"
                      size="sm"
                      disabled={safePage >= totalPages}
                      onClick={() => setPage((p) => Math.min(totalPages, p + 1))}
                    >
                      Next
                    </Button>
                  </div>
                </div>
              </CardContent>
            </Card>
          </>
        )}
      </div>
    </AppLayout>
  );
}
