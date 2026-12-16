import AppLayout from "@/layouts/app-layout";
import { Head, Link, router } from "@inertiajs/react";
import { FormEvent, useEffect, useState } from "react";
import { Search, Save, CreditCard } from "lucide-react";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";

interface RecordRow {
  staff_id: string;
  name: string;
  company: string | null;
  shop: string | null;
  national_id: string | null;
}

interface Props {
  records: {
    data: RecordRow[];
    current_page: number;
    last_page: number;
    total: number;
    links: Array<{ url: string | null; label: string; active: boolean }>;
  };
  search: string;
  flash?: { success?: string; error?: string };
}

export default function TranssionBfaNationalId({ records, search, flash }: Props) {
  const [query, setQuery] = useState(search || "");
  const [values, setValues] = useState<Record<string, string>>({});
  const [saving, setSaving] = useState<string | null>(null);

  useEffect(() => {
    setValues(Object.fromEntries(records.data.map((row) => [row.staff_id, row.national_id || ""])));
  }, [records.data]);

  const searchEmployees = (event: FormEvent) => {
    event.preventDefault();
    router.get("/transsion-bfa/national-id", { search: query }, { preserveState: true, preserveScroll: true });
  };

  const saveNationalId = (staffId: string) => {
    setSaving(staffId);
    router.post("/transsion-bfa/national-id", {
      staff_id: staffId,
      national_id: values[staffId] || "",
    }, {
      preserveScroll: true,
      onFinish: () => setSaving(null),
    });
  };

  return (
    <AppLayout breadcrumbs={[
      { title: "Transsion BFA", href: "/transsion-bfa" },
      { title: "National ID", href: "/transsion-bfa/national-id" },
    ]}>
      <Head title="Transsion BFA National ID" />
      <div className="space-y-5 p-6">
        <div>
          <h1 className="flex items-center gap-2 text-2xl font-bold">
            <CreditCard className="h-6 w-6 text-blue-600" />
            Transsion BFA National ID Database
          </h1>
          <p className="mt-1 text-sm text-muted-foreground">View and maintain national ID numbers for Transsion BFA employees.</p>
        </div>

        {flash?.success && <div className="rounded-md border border-green-200 bg-green-50 p-3 text-sm text-green-800">{flash.success}</div>}
        {flash?.error && <div className="rounded-md border border-red-200 bg-red-50 p-3 text-sm text-red-800">{flash.error}</div>}

        <Card>
          <CardHeader className="flex flex-row items-center justify-between gap-4">
            <CardTitle className="text-base">Employees ({records.total})</CardTitle>
            <form onSubmit={searchEmployees} className="flex gap-2">
              <Input value={query} onChange={(event) => setQuery(event.target.value)} placeholder="Search ID, name, or staff number" className="w-64" />
              <Button type="submit" variant="outline" aria-label="Search"><Search className="h-4 w-4" /></Button>
            </form>
          </CardHeader>
          <CardContent>
            <div className="overflow-x-auto">
              <Table>
                <TableHeader>
                  <TableRow>
                    <TableHead>Staff ID</TableHead>
                    <TableHead>Employee Name</TableHead>
                    <TableHead>Department / Shop</TableHead>
                    <TableHead>National ID Number</TableHead>
                    <TableHead className="w-24">Action</TableHead>
                  </TableRow>
                </TableHeader>
                <TableBody>
                  {records.data.length ? records.data.map((row) => (
                    <TableRow key={row.staff_id}>
                      <TableCell className="font-mono">{row.staff_id}</TableCell>
                      <TableCell>{row.name}</TableCell>
                      <TableCell>{row.shop || row.company || "—"}</TableCell>
                      <TableCell>
                        <Input
                          value={values[row.staff_id] || ""}
                          onChange={(event) => setValues((current) => ({ ...current, [row.staff_id]: event.target.value }))}
                          placeholder="Not recorded"
                          aria-label={`National ID for ${row.name}`}
                        />
                      </TableCell>
                      <TableCell>
                        <Button size="sm" onClick={() => saveNationalId(row.staff_id)} disabled={saving === row.staff_id}>
                          <Save className="mr-1 h-4 w-4" /> {saving === row.staff_id ? "Saving" : "Save"}
                        </Button>
                      </TableCell>
                    </TableRow>
                  )) : (
                    <TableRow><TableCell colSpan={5} className="py-10 text-center text-muted-foreground">No Transsion BFA employees found.</TableCell></TableRow>
                  )}
                </TableBody>
              </Table>
            </div>
            {records.last_page > 1 && (
              <div className="mt-4 flex flex-wrap gap-2">
                {records.links.map((link, index) => link.url ? (
                  <Link key={index} href={link.url} preserveScroll className={`rounded border px-3 py-1 text-sm ${link.active ? "bg-primary text-primary-foreground" : ""}`} dangerouslySetInnerHTML={{ __html: link.label }} />
                ) : <span key={index} className="rounded border px-3 py-1 text-sm text-muted-foreground" dangerouslySetInnerHTML={{ __html: link.label }} />)}
              </div>
            )}
          </CardContent>
        </Card>
      </div>
    </AppLayout>
  );
}
