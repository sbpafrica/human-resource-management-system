import { Head, router, useForm } from "@inertiajs/react";
import AppLayout from "@/layouts/app-layout";
import { BreadcrumbItem } from "@/types";
import { useEffect, useState } from "react";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import {
  Dialog,
  DialogContent,
  DialogHeader,
  DialogTitle,
  DialogFooter,
} from "@/components/ui/dialog";
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from "@/components/ui/table";
import { Download, FileText, Pencil, Plus, Search, Trash2, Upload } from "lucide-react";

interface BfaContract {
  id: number;
  contract_type: string;
  language?: string | null;
  staff_id: string | null;
  employee_name: string;
  gender_prefix: string | null;
  nationality: string | null;
  residence: string | null;
  client_bu: string | null;
  position: string | null;
  work_place: string | null;
  start_date: string | null;
  end_date: string | null;
  probation_period: string | null;
  working_hours?: string | null;
  basic_salary: string | number | null;
  kpi_bonus: string | number | null;
  work_allowance?: string | number | null;
  transport_allowance: string | number | null;
  housing_allowance?: string | number | null;
  communication_allowance: string | number | null;
  done_at: string | null;
  issue_date: string | null;
}

interface Props {
  contracts: {
    data: BfaContract[];
    links: any[];
    total?: number;
  };
  contractTypes: Record<string, string>;
  filters: {
    search?: string;
    contract_type?: string;
    sort?: string;
    order?: string;
  };
  totalRecords: number;
  searchCount: number | null;
  flash?: {
    success?: string;
    error?: string;
  };
}

const breadcrumbs: BreadcrumbItem[] = [
  { title: "Transsion BFA", href: "/transsion-bfa" },
  { title: "Contracts", href: "/transsion-bfa/contracts" },
];

export default function TranssionBfaContractsIndex({
  contracts,
  contractTypes,
  filters,
  totalRecords,
  searchCount,
  flash,
}: Props) {
  const [search, setSearch] = useState(filters.search || "");
  const [contractTypeFilter, setContractTypeFilter] = useState(filters.contract_type || "all");
  const [isModalOpen, setIsModalOpen] = useState(false);
  const [isBulkUploadOpen, setIsBulkUploadOpen] = useState(false);
  const [editing, setEditing] = useState<BfaContract | null>(null);
  const [toast, setToast] = useState<{ message: string; type: "success" | "error" } | null>(null);

  useEffect(() => {
    if (flash?.success) {
      setToast({ message: flash.success, type: "success" });
    } else if (flash?.error) {
      setToast({ message: flash.error, type: "error" });
    }
  }, [flash?.success, flash?.error]);

  const form = useForm({
    contract_type: "fixed_term",
    language: "en",
    staff_id: "",
    gender_prefix: "Mr.",
    employee_name: "",
    nationality: "Burkinabé",
    residence: "Ouagadougou",
    client_bu: "ITEL ACCESSOIRES BU",
    position: "",
    work_place: "Ouagadougou",
    start_date: "",
    end_date: "",
    probation_period: "three (03) months",
    working_hours: "09:00 - 17:40",
    basic_salary: "",
    kpi_bonus: "",
    work_allowance: "",
    transport_allowance: "",
    housing_allowance: "",
    communication_allowance: "",
    done_at: "Ouagadougou",
    issue_date: "",
  });

  const bulkForm = useForm({
    file: null as File | null,
  });

  const applyFilters = (nextSearch = search, nextType = contractTypeFilter) => {
    router.get(
      route("transsion-bfa.contracts.index"),
      {
        search: nextSearch || undefined,
        contract_type: nextType !== "all" ? nextType : undefined,
      },
      { preserveState: true, preserveScroll: true }
    );
  };

  const openCreateModal = () => {
    setEditing(null);
    const initialType = contractTypeFilter !== "all" ? contractTypeFilter : "fixed_term";
    form.setData({
      contract_type: initialType,
      language: "en",
      staff_id: "",
      gender_prefix: "Mr.",
      employee_name: "",
      nationality: "Burkinabé",
      residence: "Ouagadougou",
      client_bu: initialType === "permanent" ? "TECNO BU" : "ITEL ACCESSOIRES BU",
      position: "",
      work_place: "Ouagadougou",
      start_date: "",
      end_date: "",
      probation_period: "three (03) months",
      working_hours: "09:00 - 17:40",
      basic_salary: "",
      kpi_bonus: "",
      work_allowance: "",
      transport_allowance: "",
      housing_allowance: "",
      communication_allowance: "",
      done_at: "Ouagadougou",
      issue_date: "",
    });
    setIsModalOpen(true);
  };

  const openEditModal = (c: BfaContract) => {
    setEditing(c);
    form.setData({
      contract_type: c.contract_type || "fixed_term",
      language: c.language || "en",
      staff_id: c.staff_id || "",
      gender_prefix: c.gender_prefix || "Mr.",
      employee_name: c.employee_name || "",
      nationality: c.nationality || "",
      residence: c.residence || "",
      client_bu: c.client_bu || "",
      position: c.position || "",
      work_place: c.work_place || "",
      start_date: c.start_date || "",
      end_date: c.end_date || "",
      probation_period: c.probation_period || "",
      working_hours: c.working_hours || "09:00 - 17:40",
      basic_salary: c.basic_salary !== null && c.basic_salary !== undefined ? String(c.basic_salary) : "",
      kpi_bonus: c.kpi_bonus !== null && c.kpi_bonus !== undefined ? String(c.kpi_bonus) : "",
      work_allowance: c.work_allowance !== null && c.work_allowance !== undefined ? String(c.work_allowance) : "",
      transport_allowance: c.transport_allowance !== null && c.transport_allowance !== undefined ? String(c.transport_allowance) : "",
      housing_allowance: c.housing_allowance !== null && c.housing_allowance !== undefined ? String(c.housing_allowance) : "",
      communication_allowance: c.communication_allowance !== null && c.communication_allowance !== undefined ? String(c.communication_allowance) : "",
      done_at: c.done_at || "",
      issue_date: c.issue_date || "",
    });
    setIsModalOpen(true);
  };

  const handleSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    if (editing) {
      form.put(route("transsion-bfa.contracts.update", editing.id), {
        onSuccess: () => setIsModalOpen(false),
      });
    } else {
      form.post(route("transsion-bfa.contracts.store"), {
        onSuccess: () => setIsModalOpen(false),
      });
    }
  };

  const handleBulkUpload = (e: React.FormEvent) => {
    e.preventDefault();
    if (!bulkForm.data.file) return;
    bulkForm.post(route("transsion-bfa.contracts.bulk-upload"), {
      forceFormData: true,
      onSuccess: () => {
        setIsBulkUploadOpen(false);
        bulkForm.reset();
      },
    });
  };

  const handleDelete = (id: number) => {
    if (!confirm("Delete this contract?")) return;
    router.delete(route("transsion-bfa.contracts.destroy", id));
  };

  return (
    <AppLayout breadcrumbs={breadcrumbs}>
      <Head title="Transsion BFA Contracts" />
      <div className="flex flex-col gap-4 p-4">
        {toast && (
          <div
            className={`rounded-md px-4 py-3 text-sm font-medium ${
              toast.type === "success"
                ? "bg-green-50 text-green-800 border border-green-200"
                : "bg-red-50 text-red-800 border border-red-200"
            }`}
          >
            {toast.message}
          </div>
        )}

        <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
          <div>
            <h1 className="text-2xl font-bold">Transsion BFA Contracts</h1>
            <p className="text-sm text-muted-foreground">
              Total Contracts: {totalRecords}
              {searchCount !== null && ` • Matching: ${searchCount}`}
            </p>
          </div>
          <div className="flex flex-wrap gap-2">
            <Button
              variant="outline"
              onClick={() => {
                const tplType = contractTypeFilter !== "all" ? contractTypeFilter : "fixed_term";
                window.location.href = route("transsion-bfa.contracts.download-template", { contract_type: tplType });
              }}
            >
              <Download className="mr-2 h-4 w-4" />
              {contractTypeFilter === "permanent" ? "Permanent Template" : "Download Template"}
            </Button>
            <Button variant="outline" onClick={() => setIsBulkUploadOpen(true)}>
              <Upload className="mr-2 h-4 w-4" />
              Bulk Upload
            </Button>
            <Button onClick={openCreateModal}>
              <Plus className="mr-2 h-4 w-4" />
              Add Contract
            </Button>
          </div>
        </div>

        <div className="flex flex-col gap-2 sm:flex-row sm:items-center">
          <div className="relative flex-1 max-w-sm">
            <Search className="absolute left-2.5 top-2.5 h-4 w-4 text-muted-foreground" />
            <Input
              placeholder="Search Staff ID, Name, BU, Position..."
              value={search}
              onChange={(e) => setSearch(e.target.value)}
              onKeyDown={(e) => e.key === "Enter" && applyFilters()}
              className="pl-8"
            />
          </div>
          <Select
            value={contractTypeFilter}
            onValueChange={(val) => {
              setContractTypeFilter(val);
              applyFilters(search, val);
            }}
          >
            <SelectTrigger className="w-[240px]">
              <SelectValue placeholder="All Contract Types" />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="all">All Contract Types</SelectItem>
              {Object.entries(contractTypes).map(([key, label]) => (
                <SelectItem key={key} value={key}>
                  {label}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
          <Button variant="secondary" onClick={() => applyFilters()}>
            Search
          </Button>
        </div>

        <div className="rounded-md border overflow-x-auto">
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>Staff ID</TableHead>
                <TableHead>Employee Name</TableHead>
                <TableHead>Contract Type</TableHead>
                <TableHead>Client / BU</TableHead>
                <TableHead>Position</TableHead>
                <TableHead>Place of Work</TableHead>
                <TableHead>Start Date</TableHead>
                <TableHead>End Date</TableHead>
                <TableHead>Basic (FCFA)</TableHead>
                <TableHead className="text-right">Actions</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {contracts.data.length === 0 ? (
                <TableRow>
                  <TableCell colSpan={10} className="text-center py-8 text-muted-foreground">
                    No contracts found.
                  </TableCell>
                </TableRow>
              ) : (
                contracts.data.map((c) => (
                  <TableRow key={c.id}>
                    <TableCell className="font-medium">{c.staff_id || "-"}</TableCell>
                    <TableCell>
                      {c.gender_prefix ? `${c.gender_prefix} ` : ""}
                      {c.employee_name}
                    </TableCell>
                    <TableCell>{contractTypes[c.contract_type] || c.contract_type}</TableCell>
                    <TableCell>{c.client_bu || "-"}</TableCell>
                    <TableCell>{c.position || "-"}</TableCell>
                    <TableCell>{c.work_place || "-"}</TableCell>
                    <TableCell>{c.start_date || "-"}</TableCell>
                    <TableCell>{c.end_date || "-"}</TableCell>
                    <TableCell>
                      {c.basic_salary !== null && c.basic_salary !== undefined
                        ? Number(c.basic_salary).toLocaleString()
                        : "-"}
                    </TableCell>
                    <TableCell className="text-right">
                      <div className="flex justify-end gap-1">
                        {c.contract_type === "permanent" ? (
                          <>
                            <Button
                              size="sm"
                              variant="outline"
                              title="Download English PDF"
                              onClick={() => {
                                window.location.href = route("transsion-bfa.contracts.download", { id: c.id, lang: "en" });
                              }}
                            >
                              <FileText className="mr-1 h-3.5 w-3.5" />
                              EN
                            </Button>
                            <Button
                              size="sm"
                              variant="outline"
                              title="Download French PDF"
                              onClick={() => {
                                window.location.href = route("transsion-bfa.contracts.download", { id: c.id, lang: "fr" });
                              }}
                            >
                              <FileText className="mr-1 h-3.5 w-3.5" />
                              FR
                            </Button>
                          </>
                        ) : (
                          <Button
                            size="sm"
                            variant="outline"
                            title="Download PDF"
                            onClick={() => {
                              window.location.href = route("transsion-bfa.contracts.download", c.id);
                            }}
                          >
                            <FileText className="h-4 w-4" />
                          </Button>
                        )}
                        <Button size="sm" variant="outline" onClick={() => openEditModal(c)}>
                          <Pencil className="h-4 w-4" />
                        </Button>
                        <Button size="sm" variant="destructive" onClick={() => handleDelete(c.id)}>
                          <Trash2 className="h-4 w-4" />
                        </Button>
                      </div>
                    </TableCell>
                  </TableRow>
                ))
              )}
            </TableBody>
          </Table>
        </div>

        {contracts.links && contracts.links.length > 3 && (
          <div className="flex flex-wrap gap-1 justify-end">
            {contracts.links.map((link: any, i: number) => (
              <Button
                key={i}
                size="sm"
                variant={link.active ? "default" : "outline"}
                disabled={!link.url}
                onClick={() => link.url && router.visit(link.url, { preserveScroll: true })}
                dangerouslySetInnerHTML={{ __html: link.label }}
              />
            ))}
          </div>
        )}

        <Dialog open={isModalOpen} onOpenChange={setIsModalOpen}>
          <DialogContent className="max-w-3xl max-h-[90vh] overflow-y-auto">
            <DialogHeader>
              <DialogTitle>{editing ? "Edit Contract" : "Create Contract"}</DialogTitle>
            </DialogHeader>
            <form onSubmit={handleSubmit} className="space-y-4">
              <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div className="grid gap-1.5">
                  <Label htmlFor="contract_type">Contract Type</Label>
                  <Select
                    value={form.data.contract_type}
                    onValueChange={(val) => form.setData("contract_type", val)}
                  >
                    <SelectTrigger id="contract_type">
                      <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                      {Object.entries(contractTypes).map(([key, label]) => (
                        <SelectItem key={key} value={key}>
                          {label}
                        </SelectItem>
                      ))}
                    </SelectContent>
                  </Select>
                </div>
                <div className="grid gap-1.5">
                  <Label htmlFor="staff_id">Staff ID</Label>
                  <Input
                    id="staff_id"
                    value={form.data.staff_id}
                    onChange={(e) => form.setData("staff_id", e.target.value)}
                  />
                </div>
                <div className="grid gap-1.5">
                  <Label htmlFor="gender_prefix">Title (Mr./Ms.)</Label>
                  <Select
                    value={form.data.gender_prefix}
                    onValueChange={(val) => form.setData("gender_prefix", val)}
                  >
                    <SelectTrigger id="gender_prefix">
                      <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                      <SelectItem value="Mr.">Mr.</SelectItem>
                      <SelectItem value="Ms.">Ms.</SelectItem>
                      <SelectItem value="Mrs.">Mrs.</SelectItem>
                    </SelectContent>
                  </Select>
                </div>
                <div className="grid gap-1.5">
                  <Label htmlFor="employee_name">Employee Name *</Label>
                  <Input
                    id="employee_name"
                    required
                    value={form.data.employee_name}
                    onChange={(e) => form.setData("employee_name", e.target.value)}
                  />
                </div>
                <div className="grid gap-1.5">
                  <Label htmlFor="nationality">Nationality</Label>
                  <Input
                    id="nationality"
                    value={form.data.nationality}
                    onChange={(e) => form.setData("nationality", e.target.value)}
                  />
                </div>
                <div className="grid gap-1.5">
                  <Label htmlFor="residence">Residence</Label>
                  <Input
                    id="residence"
                    value={form.data.residence}
                    onChange={(e) => form.setData("residence", e.target.value)}
                  />
                </div>
                <div className="grid gap-1.5">
                  <Label htmlFor="client_bu">Client / BU</Label>
                  <Input
                    id="client_bu"
                    value={form.data.client_bu}
                    onChange={(e) => form.setData("client_bu", e.target.value)}
                  />
                </div>
                <div className="grid gap-1.5">
                  <Label htmlFor="position">Position</Label>
                  <Input
                    id="position"
                    value={form.data.position}
                    onChange={(e) => form.setData("position", e.target.value)}
                  />
                </div>
                <div className="grid gap-1.5">
                  <Label htmlFor="work_place">Place of Work</Label>
                  <Input
                    id="work_place"
                    value={form.data.work_place}
                    onChange={(e) => form.setData("work_place", e.target.value)}
                  />
                </div>
                <div className="grid gap-1.5">
                  <Label htmlFor="probation_period">
                    {form.data.contract_type === "permanent" ? "Working Hours" : "Probationary Period"}
                  </Label>
                  {form.data.contract_type === "permanent" ? (
                    <Input
                      id="working_hours"
                      value={form.data.working_hours}
                      onChange={(e) => form.setData("working_hours", e.target.value)}
                    />
                  ) : (
                    <Input
                      id="probation_period"
                      value={form.data.probation_period}
                      onChange={(e) => form.setData("probation_period", e.target.value)}
                    />
                  )}
                </div>
                <div className="grid gap-1.5">
                  <Label htmlFor="start_date">Start Date</Label>
                  <Input
                    id="start_date"
                    type="date"
                    value={form.data.start_date}
                    onChange={(e) => form.setData("start_date", e.target.value)}
                  />
                </div>
                {form.data.contract_type === "permanent" ? (
                  <div className="grid gap-1.5">
                    <Label htmlFor="language">Default PDF Language</Label>
                    <Select
                      value={form.data.language}
                      onValueChange={(val) => form.setData("language", val)}
                    >
                      <SelectTrigger id="language">
                        <SelectValue />
                      </SelectTrigger>
                      <SelectContent>
                        <SelectItem value="en">English</SelectItem>
                        <SelectItem value="fr">Français (French)</SelectItem>
                      </SelectContent>
                    </Select>
                  </div>
                ) : (
                  <div className="grid gap-1.5">
                    <Label htmlFor="end_date">End Date</Label>
                    <Input
                      id="end_date"
                      type="date"
                      value={form.data.end_date}
                      onChange={(e) => form.setData("end_date", e.target.value)}
                    />
                  </div>
                )}
                <div className="grid gap-1.5">
                  <Label htmlFor="basic_salary">Basic Monthly Salary (FCFA)</Label>
                  <Input
                    id="basic_salary"
                    type="number"
                    min={0}
                    step="0.01"
                    value={form.data.basic_salary}
                    onChange={(e) => form.setData("basic_salary", e.target.value)}
                  />
                </div>
                <div className="grid gap-1.5">
                  <Label htmlFor="kpi_bonus">KPI (FCFA)</Label>
                  <Input
                    id="kpi_bonus"
                    type="number"
                    min={0}
                    step="0.01"
                    value={form.data.kpi_bonus}
                    onChange={(e) => form.setData("kpi_bonus", e.target.value)}
                  />
                </div>
                {form.data.contract_type === "permanent" && (
                  <div className="grid gap-1.5">
                    <Label htmlFor="work_allowance">Work Allowance (FCFA)</Label>
                    <Input
                      id="work_allowance"
                      type="number"
                      min={0}
                      step="0.01"
                      value={form.data.work_allowance}
                      onChange={(e) => form.setData("work_allowance", e.target.value)}
                    />
                  </div>
                )}
                <div className="grid gap-1.5">
                  <Label htmlFor="transport_allowance">Transport (FCFA)</Label>
                  <Input
                    id="transport_allowance"
                    type="number"
                    min={0}
                    step="0.01"
                    value={form.data.transport_allowance}
                    onChange={(e) => form.setData("transport_allowance", e.target.value)}
                  />
                </div>
                {form.data.contract_type === "permanent" ? (
                  <div className="grid gap-1.5">
                    <Label htmlFor="housing_allowance">Housing Allowance (FCFA)</Label>
                    <Input
                      id="housing_allowance"
                      type="number"
                      min={0}
                      step="0.01"
                      value={form.data.housing_allowance}
                      onChange={(e) => form.setData("housing_allowance", e.target.value)}
                    />
                  </div>
                ) : (
                  <div className="grid gap-1.5">
                    <Label htmlFor="communication_allowance">Communication (FCFA)</Label>
                    <Input
                      id="communication_allowance"
                      type="number"
                      min={0}
                      step="0.01"
                      value={form.data.communication_allowance}
                      onChange={(e) => form.setData("communication_allowance", e.target.value)}
                    />
                  </div>
                )}
                <div className="grid gap-1.5">
                  <Label htmlFor="done_at">Done At</Label>
                  <Input
                    id="done_at"
                    value={form.data.done_at}
                    onChange={(e) => form.setData("done_at", e.target.value)}
                  />
                </div>
                <div className="grid gap-1.5">
                  <Label htmlFor="issue_date">Issue Date</Label>
                  <Input
                    id="issue_date"
                    type="date"
                    value={form.data.issue_date}
                    onChange={(e) => form.setData("issue_date", e.target.value)}
                  />
                </div>
              </div>
              <DialogFooter>
                <Button type="button" variant="outline" onClick={() => setIsModalOpen(false)}>
                  Cancel
                </Button>
                <Button type="submit" disabled={form.processing}>
                  {editing ? "Update Contract" : "Create Contract"}
                </Button>
              </DialogFooter>
            </form>
          </DialogContent>
        </Dialog>

        <Dialog open={isBulkUploadOpen} onOpenChange={setIsBulkUploadOpen}>
          <DialogContent>
            <DialogHeader>
              <DialogTitle>Bulk Upload Contracts</DialogTitle>
            </DialogHeader>
            <form onSubmit={handleBulkUpload} className="space-y-4">
              <div className="flex flex-wrap gap-2 text-xs">
                <a
                  href={route("transsion-bfa.contracts.download-template", { contract_type: "fixed_term" })}
                  className="text-blue-600 underline"
                >
                  Download Fixed-Term Template
                </a>
                <span>•</span>
                <a
                  href={route("transsion-bfa.contracts.download-template", { contract_type: "permanent" })}
                  className="text-blue-600 underline"
                >
                  Download Permanent (CDI) Template
                </a>
              </div>
              <div className="grid gap-2">
                <Label htmlFor="bulk_file">Excel File (.xlsx, .xls, .csv)</Label>
                <Input
                  id="bulk_file"
                  type="file"
                  accept=".xlsx,.xls,.csv,.ods"
                  onChange={(e) => bulkForm.setData("file", e.target.files?.[0] || null)}
                  required
                />
              </div>
              <DialogFooter>
                <Button type="button" variant="outline" onClick={() => setIsBulkUploadOpen(false)}>
                  Cancel
                </Button>
                <Button type="submit" disabled={bulkForm.processing || !bulkForm.data.file}>
                  Upload
                </Button>
              </DialogFooter>
            </form>
          </DialogContent>
        </Dialog>
      </div>
    </AppLayout>
  );
}
