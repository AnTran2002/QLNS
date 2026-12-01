import { useState } from "react";
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { History, Loader2 } from "lucide-react";
import { toast } from "sonner";
import { Button } from "@/components/animate-ui/components/buttons/button";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/animate-ui/components/radix/dialog";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Textarea } from "@/components/ui/textarea";
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from "@/components/ui/select";
import { FormError, LoadingState } from "@/components/app/kit";
import { api } from "@/lib/api";
import { useMeta } from "@/hooks/use-meta";
import { formatDate } from "@/lib/format";
import { cn } from "@/lib/utils";

/* Form này chỉ SỬA hồ sơ. Tài khoản nhân viên mới chỉ được tạo khi duyệt hồ sơ hợp đồng (ho-so-hop-dong). */

const DEFAULT_STATUS = "Nhân viên chính thức";

/** Nhãn hiển thị cho từng trường được ghi nhật ký (khớp UserProfileChangeModel::TRACKED_FIELDS). */
const FIELD_LABELS = {
  department: "Phòng ban",
  position: "Chức danh",
  status: "Trạng thái",
  joined_at: "Ngày vào làm",
};

const FIELD_VALUE_FORMAT = {
  joined_at: (v) => formatDate(v),
};

function Field({ label, htmlFor, hint, children, className }) {
  return (
    <div className={cn("space-y-2", className)}>
      <Label htmlFor={htmlFor}>{label}</Label>
      {children}
      {hint && <p className="text-[12px] text-muted-foreground">{hint}</p>}
    </div>
  );
}

/** Kiểm tra phía client — cùng quy tắc với EmployeeController::update() */
function validate(f) {
  const reason = String(f.reason ?? "").trim();
  if (reason.length < 10 || reason.length > 500) return "Vui lòng nhập lý do thay đổi hồ sơ (10–500 ký tự)";
  for (const [key, label, max] of [
    ["department", "Phòng ban", 100],
    ["position", "Chức danh", 100],
  ]) {
    const v = String(f[key] ?? "").trim();
    if (!v) return `${label} không được để trống`;
    if (v.length > max) return `${label} tối đa ${max} ký tự`;
  }
  return null;
}

/** "2026-11-27 08:45:04" → "27/11/2026 08:45" */
function formatDateTime(value) {
  if (!value) return "";
  const [date, time = ""] = String(value).split(" ");
  return `${formatDate(date)}${time ? ` ${time.slice(0, 5)}` : ""}`;
}

function displayValue(field, value) {
  if (value === null || value === undefined || value === "") return "(trống)";
  return FIELD_VALUE_FORMAT[field] ? FIELD_VALUE_FORMAT[field](value) : value;
}

/** Lịch sử chỉnh sửa: ai sửa, lúc nào, trường nào đổi từ giá trị nào sang giá trị nào. */
function ProfileHistory({ employeeId }) {
  const history = useQuery({
    queryKey: ["employee-history", employeeId],
    queryFn: () => api.employeeHistory(employeeId),
  });

  return (
    <section className="space-y-3 rounded-2xl border border-border/70 p-5">
      <p className="text-eyebrow flex items-center gap-2"><History className="size-3.5" /> Lịch sử chỉnh sửa</p>
      {history.isPending ? (
        <LoadingState rows={2} />
      ) : history.error ? (
        <p className="text-[13px] text-destructive">{history.error.message}</p>
      ) : history.data.length === 0 ? (
        <p className="text-[13px] text-muted-foreground">Chưa có chỉnh sửa nào.</p>
      ) : (
        <ul className="divide-y divide-border/60">
          {history.data.map((h) => (
            <li key={h.id} className="grid gap-1 py-3 text-[13px]">
              <div className="flex flex-wrap items-baseline justify-between gap-2">
                <span className="font-medium">{FIELD_LABELS[h.field] ?? h.field}</span>
                <span className="tabular text-muted-foreground">{formatDateTime(h.changed_at)}</span>
              </div>
              <p>
                <span className="text-muted-foreground line-through">{displayValue(h.field, h.old_value)}</span>
                <span className="mx-1.5 text-muted-foreground">→</span>
                <span>{displayValue(h.field, h.new_value)}</span>
              </p>
              <p className="text-[12px] text-muted-foreground">
                Người sửa: {h.changed_by_name ?? "Không rõ"}{h.changed_by_code ? ` (${h.changed_by_code})` : ""}
              </p>
              <p className="text-[12px] text-muted-foreground">
                Lý do: {h.reason || "(không ghi)"}
              </p>
            </li>
          ))}
        </ul>
      )}
    </section>
  );
}

function EmployeeForm({ employee, onDone }) {
  const queryClient = useQueryClient();
  const [form, setForm] = useState(() => ({
    employee_code: employee.employee_code ?? "",
    full_name: employee.full_name ?? "",
    email: employee.email ?? "",
    department: employee.department ?? "",
    position: employee.position ?? "",
    status: employee.status || DEFAULT_STATUS,
    joined_at: employee.joined_at ?? "",
    reason: "",
  }));
  const [error, setError] = useState("");
  const meta = useMeta();
  const set = (key) => (e) => setForm((f) => ({ ...f, [key]: e?.target ? e.target.value : e }));

  const mutation = useMutation({
    mutationFn: (payload) => api.updateEmployee(employee.id, payload),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["employees"] });
      queryClient.invalidateQueries({ queryKey: ["contracts"] });
      queryClient.invalidateQueries({ queryKey: ["employee-history", employee.id] });
      toast.success("Đã cập nhật hồ sơ nhân viên");
      onDone();
    },
    onError: (err) => setError(err.message),
  });

  const submit = (e) => {
    e.preventDefault();
    const msg = validate(form);
    if (msg) return setError(msg);
    setError("");
    mutation.mutate(form);
  };

  // Danh mục phòng ban (bảng departments). Giữ thêm phòng ban hiện tại của nhân viên nếu nó không còn trong danh mục.
  const departments = [...new Set([...meta.departments, form.department])].filter(Boolean).sort((a, b) => a.localeCompare(b, "vi"));

  return (
    <form onSubmit={submit} noValidate className="grid gap-6">
      <section className="grid gap-4 sm:grid-cols-2">
        <p className="text-eyebrow sm:col-span-2">Hồ sơ</p>
        <Field label="Mã nhân viên" htmlFor="employee_code" hint="Không thể sửa.">
          <Input id="employee_code" value={form.employee_code} disabled readOnly className="font-mono" />
        </Field>
        <Field label="Họ và tên" htmlFor="full_name" hint="Không thể sửa.">
          <Input id="full_name" value={form.full_name} disabled readOnly />
        </Field>
        <Field label="Email" htmlFor="email" className="sm:col-span-2" hint="Không thể sửa.">
          <Input id="email" type="email" value={form.email} disabled readOnly />
        </Field>
        <Field label="Phòng ban" htmlFor="department" hint="Chọn trong danh sách phòng ban hiện có.">
          <Select value={form.department} onValueChange={set("department")}>
            <SelectTrigger id="department" className="w-full"><SelectValue placeholder="Chọn phòng ban" /></SelectTrigger>
            <SelectContent>
              {departments.map((d) => <SelectItem key={d} value={d}>{d}</SelectItem>)}
            </SelectContent>
          </Select>
        </Field>
        <Field label="Chức danh" htmlFor="position">
          <Input id="position" value={form.position} onChange={set("position")} maxLength={100} />
        </Field>
        <Field label="Trạng thái" htmlFor="status">
          <Select value={form.status} onValueChange={set("status")}>
            <SelectTrigger id="status" className="w-full"><SelectValue /></SelectTrigger>
            <SelectContent>
              {meta.employeeStatuses.map((s) => <SelectItem key={s} value={s}>{s}</SelectItem>)}
            </SelectContent>
          </Select>
        </Field>
        <Field label="Ngày vào làm" htmlFor="joined_at">
          <Input id="joined_at" type="date" value={form.joined_at ?? ""} onChange={set("joined_at")} />
        </Field>
      </section>

      <div className="rounded-2xl border border-border/70 bg-muted/50 p-5">
        <p className="text-eyebrow">Thông tin hợp đồng</p>
        <p className="mt-2 text-[13px] text-muted-foreground">
          Không thể sửa lương từ hồ sơ nhân viên. Dùng mục Hợp đồng → Điều chỉnh lương để ghi lý do và lưu lịch sử.
        </p>
      </div>

      <ProfileHistory employeeId={employee.id} />

      <div className="space-y-2">
        <Label htmlFor="reason">Lý do thay đổi <span className="text-destructive">*</span></Label>
        <Textarea
          id="reason"
          value={form.reason}
          onChange={set("reason")}
          maxLength={500}
          placeholder="Nêu rõ căn cứ thay đổi (10–500 ký tự), ví dụ: điều chuyển phòng ban theo quyết định ngày ..."
        />
        <p className="text-[12px] text-muted-foreground">Bắt buộc. Lý do được lưu cùng lịch sử chỉnh sửa.</p>
      </div>

      <FormError message={error} />

      <DialogFooter>
        <Button type="button" variant="secondary" onClick={onDone}>Huỷ</Button>
        <Button type="submit" disabled={mutation.isPending}>
          {mutation.isPending && <Loader2 className="animate-spin" />}
          Lưu thay đổi
        </Button>
      </DialogFooter>
    </form>
  );
}

export function EmployeeFormDialog({ open, onOpenChange, employee }) {
  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="max-h-[92svh] overflow-y-auto sm:max-w-2xl">
        <DialogHeader>
          <DialogTitle>Sửa hồ sơ nhân viên</DialogTitle>
          <DialogDescription>
            {employee ? `Cập nhật hồ sơ của ${employee.full_name}. Thông tin lương được quản lý riêng trong hợp đồng.` : ""}
          </DialogDescription>
        </DialogHeader>
        {open && employee && <EmployeeForm employee={employee} onDone={() => onOpenChange(false)} />}
      </DialogContent>
    </Dialog>
  );
}
