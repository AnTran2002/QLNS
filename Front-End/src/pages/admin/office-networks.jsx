import { useState } from "react";
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { Plus, RotateCcw, ScanFace, Wifi } from "lucide-react";
import { toast } from "sonner";
import { Button } from "@/components/animate-ui/components/buttons/button";
import { EmptyState, ErrorState, FormError, LoadingState, PageHeader } from "@/components/app/kit";
import { Badge } from "@/components/ui/badge";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";
import { api } from "@/lib/api";
import { isValidCidr } from "@/lib/faceAttendance";

const isLocalDemo = (row) => /^(127\.0\.0\.1\/32|::1\/128)$/.test(row.cidr);

export function validateOfficeNetwork({ label, cidr }) {
  if (label.trim().length < 3) return "Tên mạng cần ít nhất 3 ký tự";
  if (!isValidCidr(cidr)) return "IP hoặc dải CIDR không hợp lệ, ví dụ 203.0.113.0/24";
  return "";
}

/** HR đặt lại hồ sơ khuôn mặt của nhân viên (khi thay đổi lớn hoặc hồ sơ lỗi) để nhân viên đăng ký lại. */
function FaceResetCard() {
  const [employeeId, setEmployeeId] = useState("");
  const employeesQuery = useQuery({ queryKey: ["employees", "list"], queryFn: api.employees });
  const resetMutation = useMutation({
    mutationFn: (userId) => api.resetFace(userId),
    onSuccess: (data) => {
      toast.success(data?.message ?? "Đã đặt lại hồ sơ khuôn mặt");
      setEmployeeId("");
    },
    onError: (err) => toast.error(err.message),
  });
  const employees = employeesQuery.data ?? [];
  const selected = employees.find((e) => String(e.id) === employeeId);

  function handleReset() {
    if (!selected) return;
    const ok = window.confirm(`Đặt lại hồ sơ khuôn mặt của ${selected.full_name}? Nhân viên phải đăng ký lại.`);
    if (ok) resetMutation.mutate(selected.id);
  }

  return (
    <Card>
      <CardHeader>
        <CardTitle className="flex items-center gap-2"><ScanFace className="size-4" /> Đặt lại khuôn mặt nhân viên</CardTitle>
        <CardDescription>
          Dùng khi nhân viên thay đổi lớn về ngoại hình hoặc hồ sơ bị lỗi. Sau khi đặt lại, nhân viên đăng ký khuôn mặt mới.
        </CardDescription>
      </CardHeader>
      <CardContent className="grid gap-4 md:grid-cols-[1fr_auto] md:items-end">
        <div className="space-y-2">
          <Label htmlFor="face-reset-employee">Nhân viên</Label>
          <select
            id="face-reset-employee"
            className="h-9 w-full rounded-md border bg-background px-3 text-sm"
            value={employeeId}
            onChange={(e) => setEmployeeId(e.target.value)}
          >
            <option value="">Chọn nhân viên…</option>
            {employees.map((e) => (
              <option key={e.id} value={e.id}>
                {e.full_name} ({e.employee_code})
              </option>
            ))}
          </select>
        </div>
        <Button variant="outline" disabled={!selected || resetMutation.isPending} onClick={handleReset}>
          <RotateCcw className="mr-2 size-4" /> {resetMutation.isPending ? "Đang đặt lại…" : "Đặt lại hồ sơ"}
        </Button>
      </CardContent>
    </Card>
  );
}

export default function OfficeNetworksPage() {
  const queryClient = useQueryClient();
  const query = useQuery({ queryKey: ["office", "networks"], queryFn: api.officeNetworks });
  const [label, setLabel] = useState("");
  const [cidr, setCidr] = useState("");
  const [error, setError] = useState("");

  const addMutation = useMutation({
    mutationFn: (data) => api.addOfficeNetwork(data),
    onSuccess: () => {
      toast.success("Đã thêm mạng văn phòng");
      setLabel("");
      setCidr("");
      setError("");
      queryClient.invalidateQueries({ queryKey: ["office"] });
    },
    onError: (err) => setError(err.message),
  });

  function handleSubmit(event) {
    event.preventDefault();
    const msg = validateOfficeNetwork({ label, cidr });
    if (msg) return setError(msg);
    setError("");
    addMutation.mutate({ label: label.trim(), cidr: cidr.trim() });
  }

  if (query.isPending) return <LoadingState />;
  if (query.isError) return <ErrorState error={query.error} onRetry={query.refetch} />;

  const rows = query.data ?? [];
  const hasDemo = rows.some(isLocalDemo);

  return (
    <div className="space-y-6">
      <PageHeader
        eyebrow="Nhân sự"
        title="Mạng văn phòng"
        description="Chỉ chấm công khuôn mặt khi IP của máy nằm trong dải dưới đây. Hãy nhập dải IP Wi-Fi cố định của văn phòng."
      />

      {hasDemo && (
        <Card className="border-amber-300 bg-amber-50 dark:bg-amber-950/30">
          <CardContent className="py-4 text-sm">
            Có dòng localhost (127.0.0.1 / ::1) chỉ dùng để mô phỏng khi demo. Hãy xoá khỏi CSDL trước khi triển khai thật.
          </CardContent>
        </Card>
      )}

      <FaceResetCard />

      <Card>
        <CardHeader>
          <CardTitle>Thêm mạng văn phòng</CardTitle>
          <CardDescription>Dùng IP đơn (ví dụ 203.0.113.10) hoặc dải CIDR (ví dụ 203.0.113.0/24).</CardDescription>
        </CardHeader>
        <CardContent>
          <form onSubmit={handleSubmit} className="grid gap-4 md:grid-cols-[1fr_1fr_auto] md:items-end">
            <div className="space-y-2">
              <Label htmlFor="office-label">Tên mạng</Label>
              <Input id="office-label" value={label} onChange={(e) => setLabel(e.target.value)} placeholder="Văn phòng Quận 1" />
            </div>
            <div className="space-y-2">
              <Label htmlFor="office-cidr">IP hoặc dải CIDR</Label>
              <Input id="office-cidr" value={cidr} onChange={(e) => setCidr(e.target.value)} placeholder="203.0.113.0/24" />
            </div>
            <Button type="submit" disabled={addMutation.isPending}>
              <Plus className="mr-2 size-4" /> {addMutation.isPending ? "Đang thêm…" : "Thêm"}
            </Button>
            {error && <div className="md:col-span-3"><FormError message={error} /></div>}
          </form>
        </CardContent>
      </Card>

      <Card>
        <CardHeader>
          <CardTitle className="flex items-center gap-2"><Wifi className="size-4" /> Danh sách</CardTitle>
        </CardHeader>
        <CardContent>
          {rows.length === 0 ? (
            <EmptyState title="Chưa có mạng văn phòng" description="Thêm dải IP để nhân viên có thể chấm công khuôn mặt." />
          ) : (
            <Table>
              <TableHeader>
                <TableRow>
                  <TableHead>Tên</TableHead>
                  <TableHead>IP / CIDR</TableHead>
                  <TableHead>Trạng thái</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                {rows.map((row) => (
                  <TableRow key={row.id}>
                    <TableCell>{row.label}</TableCell>
                    <TableCell className="font-mono text-sm">{row.cidr}</TableCell>
                    <TableCell>
                      {Number(row.is_active) === 1 ? <Badge>Đang dùng</Badge> : <Badge variant="secondary">Tắt</Badge>}
                      {isLocalDemo(row) && <Badge variant="outline" className="ml-2">Mô phỏng</Badge>}
                    </TableCell>
                  </TableRow>
                ))}
              </TableBody>
            </Table>
          )}
        </CardContent>
      </Card>
    </div>
  );
}
