import { useState, useMemo } from "react";
import { Head, Link } from "@inertiajs/react";
import AppLayout from "@/layouts/app-layout";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle, CardDescription } from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Badge } from "@/components/ui/badge";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";
import {
  ArrowLeft,
  ArrowRightLeft,
  CheckCircle2,
  AlertTriangle,
  XCircle,
  Download,
  FileSpreadsheet,
  Loader2,
  Search,
  Sparkles,
} from "lucide-react";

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
    sheet_name: string;
    title: string;
    total_rows: number;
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

export default function BillingCompare() {
  const [doc1File, setDoc1File] = useState<File | null>(null);
  const [doc2File, setDoc2File] = useState<File | null>(null);
  const [analyzing, setAnalyzing] = useState(false);
  const [aiLoading, setAiLoading] = useState(false);
  const [exporting, setExporting] = useState(false);
  const [errorMsg, setErrorMsg] = useState<string | null>(null);
  const [result, setResult] = useState<AnalyzeResponse | null>(null);
  const [aiResult, setAiResult] = useState<AiAssistResponse | null>(null);

  const [activeTab, setActiveTab] = useState<FilterTab>("all");
  const [searchQuery, setSearchQuery] = useState("");
  const [page, setPage] = useState(1);
  const [overrides, setOverrides] = useState<Record<number, string>>({});

  const getCsrfToken = () =>
    document.querySelector('meta[name="csrf-token"]')?.getAttribute("content") || "";

  const handleAnalyze = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!doc1File || !doc2File) {
      setErrorMsg("Please select both Excel files before comparing.");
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
      formData.append("doc1", doc1File);
      formData.append("doc2", doc2File);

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
      a.download = match?.[1] || "twellium_billing_matched.xlsx";
      document.body.appendChild(a);
      a.click();
      a.remove();
      window.URL.revokeObjectURL(url);
    } catch (err: any) {
      setErrorMsg(err.message || "Export failed.");
    } finally {
      setExporting(false);
    }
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

      <div className="space-y-6 p-4 md:p-6">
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
            </div>
          )}
        </div>

        {errorMsg && (
          <div className="flex items-center gap-2 rounded-lg border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-800">
            <XCircle className="h-4 w-4 shrink-0" />
            <span>{errorMsg}</span>
          </div>
        )}

        <form onSubmit={handleAnalyze}>
          <div className="grid gap-4 md:grid-cols-2">
            <Card>
              <CardHeader className="pb-3">
                <CardTitle className="flex items-center gap-2 text-base">
                  <FileSpreadsheet className="h-4 w-4 text-blue-600" />
                  Document 1 — Client Billing Sheet (Data Source)
                </CardTitle>
                <CardDescription>
                  e.g. <code>billing_SBP_COMPANY_...xlsx</code> with client IDs (<code>TWI/SBP/...</code>,{" "}
                  <code>SBP/...</code>, <code>BEV/SBP/...</code>) and billing totals.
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
                <CardTitle className="flex items-center gap-2 text-base">
                  <FileSpreadsheet className="h-4 w-4 text-emerald-600" />
                  Document 2 — Master Payroll / C2C Sheet (SBPTWLM ID Source)
                </CardTitle>
                <CardDescription>
                  Flat <code>Worksheet</code> Excel containing the correct{" "}
                  <code>SBPTWLM...</code> Staff IDs and payroll/C2C columns.
                </CardDescription>
              </CardHeader>
              <CardContent>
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
              </CardContent>
            </Card>
          </div>

          <div className="mt-4 flex justify-end">
            <Button type="submit" disabled={analyzing || !doc1File || !doc2File} size="lg">
              {analyzing ? (
                <>
                  <Loader2 className="mr-2 h-4 w-4 animate-spin" />
                  Comparing Documents...
                </>
              ) : (
                <>
                  <ArrowRightLeft className="mr-2 h-4 w-4" />
                  Compare Both Documents
                </>
              )}
            </Button>
          </div>
        </form>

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

            {result.doc2_meta.shifted_covid_detected && (
              <div className="flex items-center gap-2 rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                <AlertTriangle className="h-4 w-4 shrink-0" />
                <span>
                  Detected a 1-column shift in Document 2 (<code>VAT</code> under <code>COVID</code> header,{" "}
                  <code>C2C</code> under <code>VAT</code> header). Values were automatically aligned for accurate comparison.
                </span>
              </div>
            )}

            <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-6">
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
              <Card className="border-amber-200 bg-amber-50/40">
                <CardContent className="p-4">
                  <p className="text-xs text-amber-800">Figure Differences</p>
                  <p className="text-2xl font-bold text-amber-800">
                    {result.summary.with_figure_diffs}
                  </p>
                </CardContent>
              </Card>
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
                        ["diffs", `Figure Diffs (${result.summary.with_figure_diffs})`],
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
                                    <div className="flex flex-col gap-1">
                                      <Input
                                        list="doc2-staff-options"
                                        placeholder="Assign SBPTWLM ID..."
                                        className="h-8 w-44 font-mono text-xs"
                                        value={overrideVal || row.doc2_id || ""}
                                        onChange={(e) =>
                                          setOverrides((prev) => ({
                                            ...prev,
                                            [row.row_number]: e.target.value,
                                          }))
                                        }
                                      />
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
