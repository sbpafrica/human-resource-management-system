import AppLayout from "@/layouts/app-layout";
import { Head, Link, router } from "@inertiajs/react";
import { FormEvent, useState } from "react";
import { ClipboardCheck, Search } from "lucide-react";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";

interface AuditRecord {
  staff_id: string;
  name: string;
  company: string | null;
  shop: string | null;
  position: string | null;
  startdate: string | null;
  email: string | null;
  phone1: string | null;
  phone2: string | null;
  contact_phone?: string | null;
  pincode?: string | null;
  national_id?: string | null;
  contract_end_date?: string | null;
  has_contact: boolean;
  has_pin: boolean;
  has_national_id: boolean;
  has_contract: boolean;
  has_payroll: boolean;
}

interface Props {
  records: {
    data: AuditRecord[];
    total: number;
    last_page: number;
    links: Array<{ url: string | null; label: string; active: boolean }>;
  };
  filters: { search: string; missing_only: boolean };
  payrollMonth: string | null;
}

function Status({ complete, label }: { complete: boolean; label: string }) {
  return <span className={`inline-flex rounded-full px-2 py-1 text-xs font-medium ${complete ? "bg-green-100 text-green-800" : "bg-amber-100 text-amber-800"}`}>{complete ? "Complete" : `Missing ${label}`}</span>;
}

export default function TranssionBfaHrAudit({ records, filters, payrollMonth }: Props) {
  const [search, setSearch] = useState(filters.search || "");

  const applyFilters = (event: FormEvent) => {
    event.preventDefault();
    router.get("/transsion-bfa/hr-audit", {
      search,
      missing_only: filters.missing_only ? 1 : undefined,
    }, { preserveState: true, preserveScroll: true });
  };

  const toggleMissing = () => router.get("/transsion-bfa/hr-audit", {
    search,
    missing_only: filters.missing_only ? undefined : 1,
  }, { preserveState: true, preserveScroll: true });

  return (
    <AppLayout breadcrumbs={[
      { title: "Transsion BFA", href: "/transsion-bfa" },
      { title: "HR Audit", href: "/transsion-bfa/hr-audit" },
    ]}>
      <Head title="Transsion BFA HR Audit" />
      <div className="space-y-5 p-6">
        <div>
          <h1 className="flex items-center gap-2 text-2xl font-bold"><ClipboardCheck className="h-6 w-6 text-blue-600" />Transsion BFA HR Audit</h1>
          <p className="mt-1 text-sm text-muted-foreground">Review employee records, contact details, PINs, national IDs, contracts, and payroll coverage{payrollMonth ? ` for ${payrollMonth}` : ""}.</p>
        </div>

        <Card>
          <CardHeader className="flex flex-row flex-wrap items-center justify-between gap-3">
            <CardTitle className="text-base">BFA Employees ({records.total})</CardTitle>
            <div className="flex flex-wrap items-center gap-2">
              <form onSubmit={applyFilters} className="flex gap-2">
                <Input value={search} onChange={(event) => setSearch(event.target.value)} placeholder="Search staff ID, name, department" className="w-64" />
                <Button type="submit" variant="outline" aria-label="Search"><Search className="h-4 w-4" /></Button>
              </form>
              <Button type="button" variant={filters.missing_only ? "default" : "outline"} onClick={toggleMissing}>
                {filters.missing_only ? "Showing missing items" : "Show missing items"}
              </Button>
            </div>
          </CardHeader>
          <CardContent>
            <div className="overflow-x-auto">
              <Table>
                <TableHeader><TableRow>
                  <TableHead>Employee</TableHead><TableHead>Employment</TableHead><TableHead>Contact</TableHead>
                  <TableHead>PIN</TableHead><TableHead>National ID</TableHead><TableHead>Contract</TableHead><TableHead>Payroll</TableHead>
                </TableRow></TableHeader>
                <TableBody>
                  {records.data.length ? records.data.map((row) => (
                    <TableRow key={row.staff_id}>
                      <TableCell><div className="font-medium">{row.name}</div><div className="font-mono text-xs text-muted-foreground">{row.staff_id}</div></TableCell>
                      <TableCell><div>{row.position || row.shop || row.company || "—"}</div><div className="text-xs text-muted-foreground">Start: {row.startdate || "Missing"}</div></TableCell>
                      <TableCell><Status complete={row.has_contact && Boolean(row.email)} label="contact or email" /></TableCell>
                      <TableCell><Status complete={row.has_pin} label="PIN" /></TableCell>
                      <TableCell><Status complete={row.has_national_id} label="ID" /></TableCell>
                      <TableCell><Status complete={row.has_contract} label="contract" />{row.contract_end_date && <div className="mt-1 text-xs text-muted-foreground">Ends {row.contract_end_date}</div>}</TableCell>
                      <TableCell><Status complete={row.has_payroll} label="payroll" /></TableCell>
                    </TableRow>
                  )) : <TableRow><TableCell colSpan={7} className="py-10 text-center text-muted-foreground">No Transsion BFA employee records found.</TableCell></TableRow>}
                </TableBody>
              </Table>
            </div>
            {records.last_page > 1 && <div className="mt-4 flex flex-wrap gap-2">
              {records.links.map((link, index) => link.url
                ? <Link key={index} href={link.url} preserveScroll className={`rounded border px-3 py-1 text-sm ${link.active ? "bg-primary text-primary-foreground" : ""}`} dangerouslySetInnerHTML={{ __html: link.label }} />
                : <span key={index} className="rounded border px-3 py-1 text-sm text-muted-foreground" dangerouslySetInnerHTML={{ __html: link.label }} />)}
            </div>}
          </CardContent>
        </Card>
      </div>
    </AppLayout>
  );
}
