import { useState } from "react";
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { AlertTriangle, Ban, RefreshCw } from "lucide-react";
import { toast } from "sonner";
import { Button } from "@/components/animate-ui/components/buttons/button";
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from "@/components/animate-ui/components/radix/dialog";
import { EmptyState, FormError } from "@/components/app/kit";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from "@/components/ui/select";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";
import { Textarea } from "@/components/ui/textarea";
import { api } from "@/lib/api";
import { formatDate } from "@/lib/format";

/** Khớp ContractAddendumPolicy::FIELDS. */
export const ADDENDUM_FIELDS = {
  job_title: { label: "Chức danh", type: "text" },
  branch_id: { label: "Mã chi nhánh", type: "int" },
  department: { label: "Phòng ban", type: "text" },
  working_hours_per_day: { label: "Số giờ làm mỗi ngày (tối đa 8)", type: "int" },
  working_days_per_week: { label: "Số ngày làm mỗi tuần (tối đa 6)", type: "int" },
  annual_leave_days: { label: "Số ngày phép năm (tối thiểu 12)", type: "int" },
};

const REASON_MIN = 10;
const REASON_MAX = 500;

function reasonError(text) {
  const length = text.trim().length;
  return length < REASON_MIN || length > REASON_MAX ? `Lý do cần từ ${REASON_MIN} đến ${REASON_MAX} ký tự` : "";
}

/** Chấm dứt hợp đồng: ngày chấm dứt và lý do. Nhân viên chuyển "Đã thôi việc". */
export function TerminateDialog({ contract, onOpenChange }) {
  const queryClient = useQueryClient();
  const today = new Date().toISOString().slice(0, 10);
  const [date, setDate] = useState(today);
  const [reason, setReason] = useState("");
  const [minutes, setMinutes] = useState(null);
  const [companySigned, setCompanySigned] = useState(false);
  const [employeeSigned, setEmployeeSigned] = useState(false);
  const [error, setError] = useState("");

  const mutation = useMutation({
    mutationFn: (form) => api.terminateContract(form),
    onSuccess: () => {
      toast.success("Đã chấm dứt hợp đồng");
      queryClient.invalidateQueries({ queryKey: ["contracts"] });
      queryClient.invalidateQueries({ queryKey: ["employees"] });
      onOpenChange(false);
    },
    onError: (err) => setError(err.message),
  });

  function handleSubmit(event) {
    event.preventDefault();
    setError("");
    if (!date) return setError("Chọn ngày chấm dứt");
    const msg = reasonError(reason);
    if (msg) return setError(msg);
    if (!minutes) return setError("Cần tải lên biên bản chấm dứt hợp đồng đã ký");
    if (!companySigned || !employeeSigned) return setError("Xác nhận biên bản đã có chữ ký của cả công ty và người lao động");
    const form = new FormData();
    form.append("contract_id", String(contract.id));
    form.append("termination_date", date);
    form.append("reason", reason.trim());
    form.append("signed_by_company", companySigned ? "1" : "0");
    form.append("signed_by_employee", employeeSigned ? "1" : "0");
    form.append("minutes", minutes);
    mutation.mutate(form);
  }

  return (
    <Dialog open onOpenChange={onOpenChange}>
      <DialogContent className="sm:max-w-lg">
        <DialogHeader>
          <DialogTitle>Chấm dứt hợp đồng</DialogTitle>
          <DialogDescription>
            {contract.full_name} · <span className="font-mono">{contract.employee_code}</span>. Thao tác này không hoàn tác.
          </DialogDescription>
        </DialogHeader>
        <form className="grid gap-4" onSubmit={handleSubmit}>
          <div className="grid gap-2">
            <Label htmlFor="terminate-date">Ngày chấm dứt</Label>
            <Input id="terminate-date" type="date" value={date} onChange={(e) => setDate(e.target.value)} />
            <p className="text-[12.5px] text-muted-foreground">
              Nhân viên nghỉ trước đầu kỳ lương sẽ không được tính lương kỳ đó. Nghỉ giữa tháng vẫn được tính theo ngày công thực tế.
            </p>
          </div>
          <div className="grid gap-2">
            <Label htmlFor="terminate-reason">Lý do</Label>
            <Textarea id="terminate-reason" rows={3} value={reason} onChange={(e) => setReason(e.target.value)} placeholder={`Từ ${REASON_MIN} đến ${REASON_MAX} ký tự`} />
          </div>
          <div className="grid gap-2">
            <Label htmlFor="terminate-minutes">Biên bản chấm dứt đã ký (PDF, JPG hoặc PNG, tối đa 10 MB)</Label>
            <Input id="terminate-minutes" type="file" accept=".pdf,.jpg,.jpeg,.png" onChange={(e) => setMinutes(e.target.files?.[0] ?? null)} />
          </div>
          <div className="grid gap-2 text-sm">
            <label className="flex items-start gap-2">
              <input type="checkbox" className="mt-1" checked={companySigned} onChange={(e) => setCompanySigned(e.target.checked)} />
              <span>Biên bản đã có chữ ký của công ty</span>
            </label>
            <label className="flex items-start gap-2">
              <input type="checkbox" className="mt-1" checked={employeeSigned} onChange={(e) => setEmployeeSigned(e.target.checked)} />
              <span>Biên bản đã có chữ ký của người lao động</span>
            </label>
          </div>
          <FormError message={error} />
          <DialogFooter>
            <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>Huỷ</Button>
            <Button type="submit" disabled={mutation.isPending}>{mutation.isPending ? "Đang lưu…" : "Chấm dứt"}</Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  );
}

/** Phụ lục: thay đổi điều khoản ngoài lương, áp dụng ngay trong ngày. Lương dùng "Điều chỉnh lương". */
export function AddendumDialog({ contract, onOpenChange }) {
  const queryClient = useQueryClient();
  const today = new Date().toISOString().slice(0, 10);
  const [field, setField] = useState("job_title");
  const [value, setValue] = useState("");
  const [reason, setReason] = useState("");
  const [error, setError] = useState("");
  const historyQuery = useQuery({
    queryKey: ["contract-addenda", contract.id],
    queryFn: () => api.contractAddenda(contract.id),
  });

  const mutation = useMutation({
    mutationFn: (data) => api.addContractAddendum(data),
    onSuccess: () => {
      toast.success("Đã ghi nhận phụ lục hợp đồng");
      queryClient.invalidateQueries({ queryKey: ["contract-addenda", contract.id] });
      queryClient.invalidateQueries({ queryKey: ["contracts"] });
      setValue("");
      setReason("");
    },
    onError: (err) => setError(err.message),
  });

  function handleSubmit(event) {
    event.preventDefault();
    setError("");
    if (value.trim() === "") return setError("Nhập giá trị mới");
    const msg = reasonError(reason);
    if (msg) return setError(msg);
    const meta = ADDENDUM_FIELDS[field];
    mutation.mutate({
      contract_id: contract.id,
      field,
      value: meta.type === "int" ? Number(value) : value.trim(),
      effective_date: today,
      reason: reason.trim(),
    });
  }

  const meta = ADDENDUM_FIELDS[field];

  return (
    <Dialog open onOpenChange={onOpenChange}>
      <DialogContent className="max-h-[92svh] overflow-y-auto sm:max-w-xl">
        <DialogHeader>
          <DialogTitle>Lập phụ lục hợp đồng</DialogTitle>
          <DialogDescription>
            {contract.full_name} · áp dụng từ hôm nay ({formatDate(today)}). Lương không đổi ở đây; hãy dùng "Điều chỉnh lương".
          </DialogDescription>
        </DialogHeader>
        <form className="grid gap-4" onSubmit={handleSubmit}>
          <div className="grid gap-2">
            <Label>Điều khoản thay đổi</Label>
            <Select value={field} onValueChange={(v) => { setField(v); setValue(""); }}>
              <SelectTrigger aria-label="Điều khoản thay đổi" className="w-full"><SelectValue /></SelectTrigger>
              <SelectContent>
                {Object.entries(ADDENDUM_FIELDS).map(([key, info]) => (
                  <SelectItem key={key} value={key}>{info.label}</SelectItem>
                ))}
              </SelectContent>
            </Select>
          </div>
          <div className="grid gap-2">
            <Label htmlFor="addendum-value">Giá trị mới</Label>
            <Input
              id="addendum-value"
              type={meta.type === "int" ? "number" : "text"}
              min={meta.type === "int" ? 0 : undefined}
              value={value}
              onChange={(e) => setValue(e.target.value)}
            />
          </div>
          <div className="grid gap-2">
            <Label htmlFor="addendum-reason">Lý do</Label>
            <Textarea id="addendum-reason" rows={3} value={reason} onChange={(e) => setReason(e.target.value)} placeholder={`Từ ${REASON_MIN} đến ${REASON_MAX} ký tự`} />
          </div>
          <FormError message={error} />
          <DialogFooter>
            <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>Đóng</Button>
            <Button type="submit" disabled={mutation.isPending}>{mutation.isPending ? "Đang lưu…" : "Ghi nhận phụ lục"}</Button>
          </DialogFooter>
        </form>

        <div className="mt-2 space-y-2">
          <h3 className="text-[14px] font-semibold">Lịch sử phụ lục</h3>
          {historyQuery.isPending ? null : (historyQuery.data ?? []).length === 0 ? (
            <EmptyState title="Chưa có phụ lục nào" />
          ) : (
            <Table>
              <TableHeader>
                <TableRow className="hover:bg-transparent">
                  <TableHead>Ngày</TableHead>
                  <TableHead>Điều khoản</TableHead>
                  <TableHead>Cũ → mới</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                {historyQuery.data.map((row) => (
                  <TableRow key={row.id}>
                    <TableCell>{formatDate(row.created_at)}</TableCell>
                    <TableCell>{ADDENDUM_FIELDS[row.field]?.label ?? row.field}</TableCell>
                    <TableCell>{row.old_value ?? "—"} → {row.new_value}</TableCell>
                  </TableRow>
                ))}
              </TableBody>
            </Table>
          )}
        </div>
      </DialogContent>
    </Dialog>
  );
}

/**
 * Gia hạn hợp đồng xác định thời hạn. Theo Điều 20 BLLĐ 2019, sau hai hợp đồng xác định thời hạn liên tiếp
 * mà người lao động vẫn làm việc, hợp đồng gia hạn tiếp theo chuyển sang không xác định thời hạn.
 */
export function RenewDialog({ contract, onOpenChange }) {
  const queryClient = useQueryClient();
  const [number, setNumber] = useState("");
  const [endDate, setEndDate] = useState("");
  const [reason, setReason] = useState("");
  const [error, setError] = useState("");

  const mutation = useMutation({
    mutationFn: (data) => api.renewContract(data),
    onSuccess: (res) => {
      toast.success(res.message);
      queryClient.invalidateQueries({ queryKey: ["contracts"] });
      onOpenChange(false);
    },
    onError: (err) => setError(err.message),
  });

  function handleSubmit(event) {
    event.preventDefault();
    setError("");
    if (!number.trim()) return setError("Nhập số hợp đồng mới");
    const msg = reasonError(reason);
    if (msg) return setError(msg);
    mutation.mutate({
      contract_id: contract.id,
      contract_number: number.trim(),
      new_end_date: endDate || undefined,
      reason: reason.trim(),
    });
  }

  return (
    <Dialog open onOpenChange={onOpenChange}>
      <DialogContent className="sm:max-w-lg">
        <DialogHeader>
          <DialogTitle>Gia hạn hợp đồng</DialogTitle>
          <DialogDescription>
            {contract.full_name} · <span className="font-mono">{contract.employee_code}</span>
          </DialogDescription>
        </DialogHeader>
        <form className="grid gap-4" onSubmit={handleSubmit}>
          <div className="grid gap-2">
            <Label htmlFor="renew-number">Số hợp đồng mới</Label>
            <Input id="renew-number" value={number} onChange={(e) => setNumber(e.target.value)} placeholder="VD: 016/2027/HĐLĐ-PEOPLEOS" />
          </div>
          <div className="grid gap-2">
            <Label htmlFor="renew-end">Ngày kết thúc mới</Label>
            <Input id="renew-end" type="date" value={endDate} onChange={(e) => setEndDate(e.target.value)} />
            <p className="text-[12.5px] text-muted-foreground">
              Hợp đồng xác định thời hạn tối đa 36 tháng. Nếu đây là lần gia hạn thứ hai (đã có hai hợp đồng xác định thời hạn), hệ thống tự chuyển sang không xác định thời hạn và bỏ qua ngày này.
            </p>
          </div>
          <div className="grid gap-2">
            <Label htmlFor="renew-reason">Lý do gia hạn</Label>
            <Textarea id="renew-reason" rows={3} value={reason} onChange={(e) => setReason(e.target.value)} placeholder={`Từ ${REASON_MIN} đến ${REASON_MAX} ký tự`} />
          </div>
          <FormError message={error} />
          <DialogFooter>
            <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>Huỷ</Button>
            <Button type="submit" disabled={mutation.isPending}>{mutation.isPending ? "Đang lưu…" : "Gia hạn"}</Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  );
}

/** Cảnh báo hợp đồng xác định thời hạn đã hoặc sắp hết hạn trong 60 ngày. Ẩn hoàn toàn khi không có gì cần xử lý. */
export function ExpiringContractsPanel({ onTerminate, onRenew }) {
  const query = useQuery({ queryKey: ["contracts", "expiring"], queryFn: () => api.contractsExpiring(60) });
  const rows = query.data ?? [];
  if (query.isPending || rows.length === 0) return null;

  return (
    <section aria-labelledby="expiring-title" className="card space-y-3 border-warning/40 p-5">
      <h2 id="expiring-title" className="flex items-center gap-2 text-[15px] font-semibold text-warning">
        <AlertTriangle className="size-4" /> Hợp đồng cần xử lý ({rows.length})
      </h2>
      <ul className="divide-y divide-border">
        {rows.map((row) => (
          <li key={row.contract_id} className="flex flex-wrap items-center justify-between gap-3 py-2.5 text-[14px]">
            <span>
              <span className="font-medium">{row.full_name}</span>{" "}
              <span className="font-mono text-[12px] text-muted-foreground">{row.employee_code}</span>
            </span>
            <span className="text-foreground/85">
              {row.state === "EXPIRED" ? "Đã hết hạn" : `Còn ${row.days_left} ngày`} · hết hạn {formatDate(row.end_date)}
            </span>
            <span className="flex gap-2">
              <Button variant="outline" size="sm" onClick={() => onRenew(row)}>
                <RefreshCw /> Gia hạn
              </Button>
              <Button variant="outline" size="sm" onClick={() => onTerminate(row)}>
                <Ban /> Chấm dứt
              </Button>
            </span>
          </li>
        ))}
      </ul>
    </section>
  );
}
