import { useState } from "react";
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { Plus, Trash2, Undo2 } from "lucide-react";
import { toast } from "sonner";
import { Button } from "@/components/animate-ui/components/buttons/button";
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from "@/components/animate-ui/components/radix/dialog";
import { EmptyState, FormError, LoadingState } from "@/components/app/kit";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from "@/components/ui/select";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";
import { Textarea } from "@/components/ui/textarea";
import { api } from "@/lib/api";
import { formatMoney, formatPeriod } from "@/lib/format";

/** Khớp PayrollExtraPolicy::KINDS và PayrollExtraPolicy::validate. */
export const EXTRA_KINDS = {
  BONUS: { label: "Thưởng", hint: "Cộng vào Gross, chịu thuế TNCN" },
  ADVANCE: { label: "Tạm ứng", hint: "Trừ vào thực nhận, không chịu thuế" },
  DEDUCTION: { label: "Khấu trừ khác", hint: "Trừ vào thực nhận" },
};

export const REASON_MIN = 10;
export const REASON_MAX = 500;
const RERUN_HINT = "Sau khi thay đổi, hãy chạy lại bảng lương để cập nhật thực nhận.";

/** Kiểm tra lý do giống backend: 10–500 ký tự sau khi cắt khoảng trắng. */
export function validateReason(text) {
  const length = text.trim().length;
  if (length < REASON_MIN || length > REASON_MAX) return `Lý do cần từ ${REASON_MIN} đến ${REASON_MAX} ký tự`;
  return "";
}

function EmployeeSelect({ value, onValueChange, employees }) {
  return (
    <Select value={value} onValueChange={onValueChange}>
      <SelectTrigger aria-label="Chọn nhân viên" className="w-full">
        <SelectValue placeholder="Chọn nhân viên" />
      </SelectTrigger>
      <SelectContent>
        {employees.map((e) => (
          <SelectItem key={e.id} value={String(e.id)}>
            {e.full_name} · {e.employee_code}
          </SelectItem>
        ))}
      </SelectContent>
    </Select>
  );
}

function ExtraDialog({ open, onOpenChange, period, employees }) {
  const queryClient = useQueryClient();
  const [userId, setUserId] = useState("");
  const [kind, setKind] = useState("BONUS");
  const [amount, setAmount] = useState("");
  const [reason, setReason] = useState("");
  const [error, setError] = useState("");

  const mutation = useMutation({
    mutationFn: (data) => api.addPayrollExtra(data),
    onSuccess: () => {
      toast.success(`Đã ghi nhận khoản ${EXTRA_KINDS[kind].label.toLowerCase()}. ${RERUN_HINT}`);
      queryClient.invalidateQueries({ queryKey: ["payroll", "extras", period.id] });
      onOpenChange(false);
    },
    onError: (err) => setError(err.message),
  });

  function handleSubmit(event) {
    event.preventDefault();
    setError("");
    if (!userId) return setError("Chọn nhân viên nhận khoản này");
    const value = Number(amount);
    if (!(value > 0)) return setError("Số tiền phải lớn hơn 0");
    const reasonError = validateReason(reason);
    if (reasonError) return setError(reasonError);
    mutation.mutate({ period_id: period.id, user_id: Number(userId), kind, amount: value, reason: reason.trim() });
  }

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="sm:max-w-lg">
        <DialogHeader>
          <DialogTitle>Thêm thưởng, tạm ứng hoặc khấu trừ</DialogTitle>
          <DialogDescription>Kỳ {formatPeriod(period?.month_year)} · chỉ áp dụng khi kỳ đang nháp</DialogDescription>
        </DialogHeader>
        <form className="grid gap-4" onSubmit={handleSubmit}>
          <div className="grid gap-2">
            <Label>Nhân viên</Label>
            <EmployeeSelect value={userId} onValueChange={setUserId} employees={employees} />
          </div>
          <div className="grid gap-2">
            <Label>Loại khoản</Label>
            <Select value={kind} onValueChange={setKind}>
              <SelectTrigger aria-label="Loại khoản" className="w-full"><SelectValue /></SelectTrigger>
              <SelectContent>
                {Object.entries(EXTRA_KINDS).map(([key, info]) => (
                  <SelectItem key={key} value={key}>{info.label} — {info.hint}</SelectItem>
                ))}
              </SelectContent>
            </Select>
          </div>
          <div className="grid gap-2">
            <Label htmlFor="extra-amount">Số tiền (đ)</Label>
            {/* step="any": tránh kiểm tra bước HTML5 chặn gửi form (ví dụ 500000 với min=1, step=1000). */}
            <Input id="extra-amount" type="number" min="1" step="any" value={amount} onChange={(e) => setAmount(e.target.value)} />
          </div>
          <div className="grid gap-2">
            <Label htmlFor="extra-reason">Lý do</Label>
            <Textarea id="extra-reason" rows={3} value={reason} onChange={(e) => setReason(e.target.value)} placeholder={`Từ ${REASON_MIN} đến ${REASON_MAX} ký tự`} />
          </div>
          <FormError message={error} />
          <DialogFooter>
            <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>Huỷ</Button>
            <Button type="submit" disabled={mutation.isPending}>{mutation.isPending ? "Đang lưu…" : "Ghi nhận"}</Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  );
}

/** Sửa sai cho kỳ đã khóa/chi trả: khoản chênh lệch (có thể âm) cộng vào kỳ đích đang nháp. */
function PriorAdjustmentDialog({ open, onOpenChange, target, periods, employees }) {
  const queryClient = useQueryClient();
  const [sourceId, setSourceId] = useState("");
  const [userId, setUserId] = useState("");
  const [amount, setAmount] = useState("");
  const [reason, setReason] = useState("");
  const [error, setError] = useState("");
  // Kỳ nguồn: đã khóa/chi trả và đứng trước kỳ đích (khớp backend priorAdjustment).
  const sourcePeriods = periods.filter(
    (p) => (p.status === "LOCKED" || p.status === "PAID") && p.month_year < target?.month_year,
  );

  const mutation = useMutation({
    mutationFn: (data) => api.addPriorAdjustment(data),
    onSuccess: () => {
      toast.success(`Đã ghi nhận khoản sửa sai vào kỳ ${formatPeriod(target.month_year)}. ${RERUN_HINT}`);
      queryClient.invalidateQueries({ queryKey: ["payroll", "extras", target.id] });
      onOpenChange(false);
    },
    onError: (err) => setError(err.message),
  });

  function handleSubmit(event) {
    event.preventDefault();
    setError("");
    if (!sourceId) return setError("Chọn kỳ đã chi trả cần sửa");
    if (!userId) return setError("Chọn nhân viên");
    const value = Number(amount);
    if (!amount || value === 0) return setError("Số tiền điều chỉnh phải khác 0 (có thể âm để trừ lại)");
    const reasonError = validateReason(reason);
    if (reasonError) return setError(reasonError);
    mutation.mutate({
      source_period_id: Number(sourceId),
      target_period_id: target.id,
      user_id: Number(userId),
      gross_amount: value,
      reason: reason.trim(),
    });
  }

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="sm:max-w-lg">
        <DialogHeader>
          <DialogTitle>Sửa sai kỳ đã chi trả</DialogTitle>
          <DialogDescription>
            Kỳ đã khóa không được mở lại. Khoản này được cộng vào kỳ {formatPeriod(target?.month_year)} (đang nháp).
          </DialogDescription>
        </DialogHeader>
        {sourcePeriods.length === 0 ? (
          <EmptyState title="Chưa có kỳ nào để sửa" description="Chỉ kỳ đã khóa hoặc đã chi trả, đứng trước kỳ hiện tại, mới cần sửa sai." />
        ) : (
          <form className="grid gap-4" onSubmit={handleSubmit}>
            <div className="grid gap-2">
              <Label>Kỳ cần sửa</Label>
              <Select value={sourceId} onValueChange={setSourceId}>
                <SelectTrigger aria-label="Kỳ cần sửa" className="w-full"><SelectValue placeholder="Chọn kỳ" /></SelectTrigger>
                <SelectContent>
                  {sourcePeriods.map((p) => (
                    <SelectItem key={p.id} value={String(p.id)}>{formatPeriod(p.month_year)} · {p.status === "PAID" ? "đã chi trả" : "đã khóa"}</SelectItem>
                  ))}
                </SelectContent>
              </Select>
            </div>
            <div className="grid gap-2">
              <Label>Nhân viên</Label>
              <EmployeeSelect value={userId} onValueChange={setUserId} employees={employees} />
            </div>
            <div className="grid gap-2">
              <Label htmlFor="prior-amount">Số tiền điều chỉnh (đ, có thể âm)</Label>
              <Input id="prior-amount" type="number" step="any" value={amount} onChange={(e) => setAmount(e.target.value)} />
            </div>
            <div className="grid gap-2">
              <Label htmlFor="prior-reason">Lý do</Label>
              <Textarea id="prior-reason" rows={3} value={reason} onChange={(e) => setReason(e.target.value)} placeholder={`Từ ${REASON_MIN} đến ${REASON_MAX} ký tự`} />
            </div>
            <FormError message={error} />
            <DialogFooter>
              <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>Huỷ</Button>
              <Button type="submit" disabled={mutation.isPending}>{mutation.isPending ? "Đang lưu…" : "Ghi nhận"}</Button>
            </DialogFooter>
          </form>
        )}
      </DialogContent>
    </Dialog>
  );
}

/**
 * Khối thưởng/tạm ứng/khấu trừ của một kỳ lương.
 * Thêm và xoá chỉ khi kỳ DRAFT (editable); sửa sai luôn khả dụng khi có kỳ đã khóa phía trước.
 */
export function PayrollExtrasSection({ period, editable, periods, employees }) {
  const queryClient = useQueryClient();
  const [adding, setAdding] = useState(false);
  const [adjusting, setAdjusting] = useState(false);

  const extrasQuery = useQuery({
    queryKey: ["payroll", "extras", period?.id],
    queryFn: () => api.payrollExtras(period.id),
    enabled: Boolean(period?.id),
  });

  const deleteMutation = useMutation({
    mutationFn: (id) => api.deletePayrollExtra(id),
    onSuccess: () => {
      toast.success(`Đã xoá khoản. ${RERUN_HINT}`);
      queryClient.invalidateQueries({ queryKey: ["payroll", "extras", period.id] });
    },
    onError: (err) => toast.error(err.message),
  });

  const rows = extrasQuery.data ?? [];

  return (
    <section aria-labelledby="extras-title" className="card space-y-4 p-5 md:p-6">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h2 id="extras-title" className="font-display text-[18px] font-semibold tracking-[-0.02em]">Thưởng, tạm ứng và khấu trừ</h2>
          <p className="text-[13px] text-muted-foreground">
            {editable ? RERUN_HINT : "Kỳ đã khóa: không thêm hoặc xoá khoản. Sai sót được sửa bằng khoản điều chỉnh ở kỳ đang nháp."}
          </p>
        </div>
        <div className="flex gap-2">
          <Button variant="outline" size="sm" onClick={() => setAdjusting(true)} disabled={!period}>
            <Undo2 /> Sửa sai kỳ đã chi trả
          </Button>
          <Button size="sm" onClick={() => setAdding(true)} disabled={!editable}>
            <Plus /> Thêm khoản
          </Button>
        </div>
      </div>

      {extrasQuery.isPending ? (
        <LoadingState rows={2} />
      ) : rows.length === 0 ? (
        <EmptyState title="Chưa có khoản thưởng, tạm ứng hay khấu trừ" description="Các khoản thêm vào kỳ này sẽ hiện ở đây." />
      ) : (
        <Table>
          <TableHeader>
            <TableRow className="hover:bg-transparent">
              <TableHead>Nhân viên</TableHead>
              <TableHead>Loại</TableHead>
              <TableHead className="text-right">Số tiền</TableHead>
              <TableHead className="hidden md:table-cell">Lý do</TableHead>
              <TableHead className="w-14"><span className="sr-only">Thao tác</span></TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {rows.map((row) => (
              <TableRow key={row.id}>
                <TableCell>
                  <span className="font-medium">{row.full_name}</span>
                  <span className="ml-2 font-mono text-[12px] text-muted-foreground">{row.employee_code}</span>
                </TableCell>
                <TableCell>{EXTRA_KINDS[row.kind]?.label ?? row.kind}</TableCell>
                <TableCell className="tabular text-right">{formatMoney(row.amount)}</TableCell>
                <TableCell className="hidden max-w-xs truncate text-foreground/85 md:table-cell">{row.reason}</TableCell>
                <TableCell>
                  {editable && (
                    <Button
                      variant="ghost"
                      size="icon-sm"
                      aria-label={`Xoá khoản của ${row.full_name}`}
                      disabled={deleteMutation.isPending}
                      onClick={() => {
                        if (window.confirm("Xoá khoản này khỏi kỳ lương đang nháp?")) deleteMutation.mutate(row.id);
                      }}
                    >
                      <Trash2 />
                    </Button>
                  )}
                </TableCell>
              </TableRow>
            ))}
          </TableBody>
        </Table>
      )}

      {adding && (
        <ExtraDialog open={adding} onOpenChange={setAdding} period={period} employees={employees} />
      )}
      {adjusting && (
        <PriorAdjustmentDialog open={adjusting} onOpenChange={setAdjusting} target={period} periods={periods} employees={employees} />
      )}
    </section>
  );
}
