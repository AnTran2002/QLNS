import { useEffect, useMemo, useState } from "react";
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { useSearchParams } from "react-router";
import { AnimatePresence, motion } from "motion/react";
import { Ban, Eye, FileSignature, Loader2, MoreHorizontal, Pencil, ShieldCheck, Users, Wallet } from "lucide-react";
import { AddendumDialog, ExpiringContractsPanel, RenewDialog, TerminateDialog } from "@/pages/admin/contract-lifecycle";
import { toast } from "sonner";
import { Button } from "@/components/animate-ui/components/buttons/button";
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from "@/components/animate-ui/components/radix/dialog";
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from "@/components/animate-ui/components/radix/dropdown-menu";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Textarea } from "@/components/ui/textarea";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";
import { EmployeeStatusBadge, EmptyState, ErrorState, FormError, InfoItem, LoadingState, PageHeader, PersonAvatar, SearchField, StatTile } from "@/components/app/kit";
import { Count, Money, MoneyShort, Reveal, RevealGroup, SPRING } from "@/components/app/motion";
import { api } from "@/lib/api";
import { ROLES } from "@/lib/constants";
import { useMeta } from "@/hooks/use-meta";
import { formatDate, formatMoney, formatPeriod, tenureLabel } from "@/lib/format";
import { EmployeeFormDialog } from "./employee-form-dialog";

/** Xem chi tiết nhân viên (chỉ đọc) — mở từ menu thao tác của một hợp đồng. */
function EmployeeDetailDialog({ employee, allowanceItems, onOpenChange, onEdit }) {
  return (
    <Dialog open={Boolean(employee)} onOpenChange={onOpenChange}>
      <DialogContent className="max-h-[92svh] overflow-y-auto sm:max-w-lg">
        {employee && (
          <>
            <DialogHeader className="items-center gap-3 px-6 pt-10 pb-6 text-center">
              <motion.div initial={{ scale: 0.6, opacity: 0 }} animate={{ scale: 1, opacity: 1 }} transition={{ ...SPRING, delay: 0.1 }}>
                <PersonAvatar name={employee.full_name} seed={employee.employee_code} src={employee.avatar} size="xl" />
              </motion.div>
              <div className="space-y-1">
                <DialogTitle>{employee.full_name}</DialogTitle>
                <DialogDescription className="text-[15px]">{employee.position} · {employee.department}</DialogDescription>
              </div>
              <EmployeeStatusBadge status={employee.status} />
            </DialogHeader>
            <div className="space-y-4 px-6 pb-6">
              <RevealGroup step={60} delay={120}>
                <dl className="grid grid-cols-2 gap-5 rounded-2xl bg-muted p-5">
                  <InfoItem label="Mã nhân viên" mono>{employee.employee_code}</InfoItem>
                  <InfoItem label="Vai trò">{(employee.roles ?? ["EMPLOYEE"]).map((role) => ROLES[role] ?? role).join(" · ")}</InfoItem>
                  <InfoItem label="Email" className="col-span-2 break-all">{employee.email}</InfoItem>
                  <InfoItem label="Ngày vào làm">{formatDate(employee.joined_at)}</InfoItem>
                  <InfoItem label="Thâm niên">{tenureLabel(employee.joined_at)}</InfoItem>
                </dl>
                <div className="rounded-2xl bg-muted p-5">
                  <p className="text-eyebrow">Hợp đồng hiện hành</p>
                  {employee.contract_id ? (
                    <dl className="mt-4 grid grid-cols-2 gap-5">
                      <InfoItem label="Lương cơ bản"><span className="tabular">{formatMoney(employee.base_salary)}</span></InfoItem>
                      <InfoItem label="Lương đóng BHXH"><span className="tabular">{formatMoney(employee.insurance_salary)}</span></InfoItem>
                      <InfoItem label="Phụ cấp">
                    <span className="tabular">{formatMoney(employee.allowance)}</span>
                    <span className="mt-1 block text-[12px] font-normal text-muted-foreground">{allowanceText(allowanceItems)}</span>
                  </InfoItem>
                      <InfoItem label="Người phụ thuộc">{employee.dependents_count}</InfoItem>
                    </dl>
                  ) : (
                    <p className="mt-3 text-[14px] text-muted-foreground">Chưa có hợp đồng.</p>
                  )}
                </div>
                <Button variant="secondary" className="w-full" onClick={() => onEdit(employee)}>
                  <Pencil /> Sửa hồ sơ
                </Button>
              </RevealGroup>
            </div>
          </>
        )}
      </DialogContent>
    </Dialog>
  );
}

const FIELDS = [
  ["base_salary", "Lương cơ bản (₫)", "100000"],
  ["insurance_salary", "Lương đóng BHXH (₫)", "100000"],
  ["dependents_count", "Số người phụ thuộc", "1"],
];

/** Các khoản phụ cấp cố định của nhân viên văn phòng (khớp ContractAllowance::TYPES ở backend). */
const ALLOWANCE_ITEMS = [
  { key: "meal", label: "Ăn trưa", hint: "Hỗ trợ bữa ăn trong giờ làm việc" },
  { key: "transport", label: "Đi lại", hint: "Xăng xe, gửi xe từ nhà đến nơi làm việc" },
  { key: "phone", label: "Điện thoại / internet", hint: "Cước phục vụ công việc" },
];
/** Khoản "khác": chỉ hiện khi hợp đồng cũ có phụ cấp chưa phân loại. */
const OTHER_ALLOWANCE = { key: "other", label: "Phụ cấp khác", hint: "Khoản cố định khác, chưa phân loại" };
const ALLOWANCE_KEYS = [...ALLOWANCE_ITEMS, OTHER_ALLOWANCE].map((i) => i.key);
const sumAllowance = (items) => ALLOWANCE_KEYS.reduce((s, k) => s + (Number(items[k]) || 0), 0);

/** Các khoản có số tiền, kèm nhãn. */
const allowanceBreakdown = (items = {}) =>
  [...ALLOWANCE_ITEMS, OTHER_ALLOWANCE]
    .filter(({ key }) => Number(items?.[key]) > 0)
    .map(({ key, label }) => ({ key, label, amount: Number(items[key]) }));

/** "Ăn trưa 1.000.000 ₫ · Đi lại 500.000 ₫" hoặc "—" nếu không có khoản nào. */
const allowanceText = (items) => {
  const parts = allowanceBreakdown(items);
  return parts.length ? parts.map((p) => `${p.label} ${formatMoney(p.amount)}`).join(" · ") : "—";
};

function SalaryAdjustmentForm({ contract, onOpenChange }) {
  const queryClient = useQueryClient();
  const { data: history = [], isPending: historyPending, error: historyError } = useQuery({
    queryKey: ["salary-adjustments", contract.id],
    queryFn: () => api.salaryAdjustments(contract.id),
  });
  const [form, setForm] = useState(() => ({
    base_salary: contract.base_salary,
    insurance_salary: contract.insurance_salary,
    dependents_count: contract.dependents_count,
  }));
  // Chi tiết từng khoản phụ cấp (chuỗi để ô nhập gõ tự do).
  const [items, setItems] = useState(() =>
    Object.fromEntries(ALLOWANCE_KEYS.map((k) => [k, String(contract.allowance_items?.[k] ?? 0)])),
  );
  const showOther = Number(items.other) > 0 || Number(contract.allowance_items?.other ?? 0) > 0;
  const [reason, setReason] = useState("");
  const [error, setError] = useState("");
  const effectiveMonthDate = new Date();
  effectiveMonthDate.setDate(1);
  effectiveMonthDate.setMonth(effectiveMonthDate.getMonth() + 1);
  const effectiveMonth = `${effectiveMonthDate.getFullYear()}-${String(effectiveMonthDate.getMonth() + 1).padStart(2, "0")}`;
  const alreadyScheduled = history.some((adjustment) => adjustment.effective_month === effectiveMonth);

  const mutation = useMutation({
    mutationFn: () => api.createSalaryAdjustment(contract.id, { ...form, allowance_items: items, reason }),
    onSuccess: (adjustment) => {
      queryClient.setQueryData(["salary-adjustments", contract.id], (previous = []) => [adjustment, ...previous]);
      toast.success(`Đã ghi nhận điều chỉnh có hiệu lực từ ${formatPeriod(adjustment.effective_month)}`);
      onOpenChange(false);
    },
    onError: (err) => setError(err.message),
  });

  const submit = (e) => {
    e.preventDefault();
    if (historyPending || historyError) return setError("Không thể tải lịch sử điều chỉnh; hãy thử lại trước khi ghi nhận.");
    if (alreadyScheduled) return setError("Hợp đồng đã có điều chỉnh cho tháng kế tiếp.");
    for (const [key, label] of FIELDS) {
      const n = Number(form[key]);
      if (!Number.isFinite(n) || n < 0) return setError(`${label} phải là số không âm`);
    }
    for (const { key, label } of [...ALLOWANCE_ITEMS, ...(showOther ? [OTHER_ALLOWANCE] : [])]) {
      const n = Number(items[key] || 0);
      if (!Number.isFinite(n) || n < 0) return setError(`Phụ cấp ${label.toLowerCase()} phải là số không âm`);
    }
    if (!Number.isInteger(Number(form.dependents_count))) return setError("Số người phụ thuộc phải là số nguyên");
    if (reason.trim().length < 10 || reason.trim().length > 500) return setError("Lý do cần cụ thể, từ 10 đến 500 ký tự");
    const salaryChanged = FIELDS.some(([key]) => Number(form[key]) !== Number(contract[key]));
    const allowanceChanged = ALLOWANCE_KEYS.some((k) => Number(items[k] || 0) !== Number(contract.allowance_items?.[k] ?? 0));
    if (!salaryChanged && !allowanceChanged) {
      return setError("Cần thay đổi ít nhất một thông số lương");
    }
    setError("");
    mutation.mutate();
  };

  const rules = useMeta().payroll;
  const insurance = Number(form.insurance_salary || 0) * (rules?.insurance_rate ?? 0);
  const deduction = (rules?.personal_deduction ?? 0) + Number(form.dependents_count || 0) * (rules?.dependent_deduction ?? 0);

  return (
    <form onSubmit={submit} noValidate className="grid gap-5">
      <p className="rounded-xl border border-border/70 bg-muted/50 px-4 py-3 text-[13px] text-muted-foreground">
        Mức lương mới có hiệu lực từ tháng kế tiếp: <b className="font-medium text-foreground">{formatPeriod(effectiveMonth)}</b>.
        Mỗi hợp đồng chỉ tạo một điều chỉnh cho tháng hiệu lực này.
        Phụ cấp được ghi nhận theo mức cố định hằng tháng trong hợp đồng, không thay đổi riêng theo từng kỳ lương.
      </p>
      <div className="grid gap-4 sm:grid-cols-2">
        {FIELDS.map(([key, label, step]) => (
          <div key={key} className="space-y-2">
            <Label htmlFor={key}>{label}</Label>
            <Input
              id={key}
              type="number"
              min="0"
              step={step}
              value={form[key]}
              onChange={(e) => {
                setError("");
                setForm((f) => ({ ...f, [key]: e.target.value }));
              }}
              className="tabular"
              disabled={alreadyScheduled}
            />
          </div>
        ))}
      </div>
      <section className="space-y-3 rounded-2xl border border-border/70 p-5">
        <div className="flex items-baseline justify-between gap-3">
          <p className="text-eyebrow">Phụ cấp cố định theo khoản</p>
          <span className="tabular text-[13px] text-muted-foreground">Tổng: {formatMoney(sumAllowance(items))}/tháng</span>
        </div>
        <div className="grid gap-4 sm:grid-cols-2">
          {[...ALLOWANCE_ITEMS, ...(showOther ? [OTHER_ALLOWANCE] : [])].map(({ key, label, hint }) => (
            <div key={key} className="space-y-2">
              <Label htmlFor={`allowance-${key}`}>{label} (₫/tháng)</Label>
              <Input
                id={`allowance-${key}`}
                type="number"
                min="0"
                step="100000"
                value={items[key]}
                onChange={(e) => {
                  setError("");
                  setItems((it) => ({ ...it, [key]: e.target.value }));
                }}
                className="tabular"
                disabled={alreadyScheduled}
              />
              <p className="text-[12px] text-muted-foreground">{hint}. Để trống nếu không có.</p>
            </div>
          ))}
        </div>
      </section>
      <div className="space-y-2">
        <Label htmlFor="salary-adjustment-reason">Lý do điều chỉnh</Label>
        <Textarea
          id="salary-adjustment-reason"
          value={reason}
          onChange={(e) => {
            setError("");
            setReason(e.target.value);
          }}
          maxLength={500}
          placeholder="Mô tả căn cứ thay đổi cụ thể (10–500 ký tự)"
          disabled={alreadyScheduled}
        />
      </div>
      {/* Xem trước — số lăn theo từng lần gõ */}
      <div className="tile grid gap-4 p-5 sm:grid-cols-2">
        <div>
          <p className="text-[13px] text-tile-muted">Trích BHXH người lao động (10,5%)</p>
          <Money value={insurance} className="mt-1 text-[20px] font-semibold" />
        </div>
        <div>
          <p className="text-[13px] text-tile-muted">Giảm trừ gia cảnh / tháng</p>
          <Money value={deduction} className="mt-1 text-[20px] font-semibold" />
        </div>
      </div>
      {alreadyScheduled && (
        <p className="rounded-xl border border-warning/30 bg-warning/10 px-4 py-3 text-[13px] text-warning">
          Hợp đồng đã có điều chỉnh lương hiệu lực từ tháng kế tiếp.
        </p>
      )}
      {historyError && <FormError message={historyError.message} />}
      {historyPending ? (
        <p className="text-[13px] text-muted-foreground">Đang tải lịch sử điều chỉnh…</p>
      ) : history.length > 0 ? (
        <section className="space-y-3">
          <h3 className="text-[13px] font-semibold">Lịch sử điều chỉnh</h3>
          <div className="max-h-48 space-y-3 overflow-y-auto rounded-xl border border-border/70 p-3">
            {history.map((adjustment) => (
              <article key={adjustment.id} className="border-b border-border/60 pb-3 last:border-0 last:pb-0">
                <p className="text-[12px] font-medium">
                  Hiệu lực {formatPeriod(adjustment.effective_month)} · {adjustment.changed_by_name || "Quản trị viên"} · {formatDate(adjustment.created_at)}
                </p>
                <div className="mt-1 grid gap-x-4 text-[12px] text-muted-foreground sm:grid-cols-2">
                  <p>Lương cơ bản: {formatMoney(adjustment.previous_base_salary)} → {formatMoney(adjustment.base_salary)}</p>
                  <p>Lương BHXH: {formatMoney(adjustment.previous_insurance_salary)} → {formatMoney(adjustment.insurance_salary)}</p>
                  <p>Phụ cấp: {formatMoney(adjustment.previous_allowance)} → {formatMoney(adjustment.allowance)}</p>
                  <p className="sm:col-span-2">Chi tiết phụ cấp: {allowanceText(adjustment.previous_allowance_items)} → {allowanceText(adjustment.allowance_items)}</p>
                  <p>Người phụ thuộc: {adjustment.previous_dependents_count} → {adjustment.dependents_count}</p>
                </div>
                <p className="text-[12px] text-muted-foreground">Lý do: {adjustment.reason}</p>
              </article>
            ))}
          </div>
        </section>
      ) : null}
      <FormError message={error} />
      <DialogFooter>
        <Button type="button" variant="secondary" onClick={() => onOpenChange(false)}>Huỷ</Button>
        <Button type="submit" disabled={mutation.isPending || historyPending || historyError || alreadyScheduled}>
          {mutation.isPending && <Loader2 className="animate-spin" />} Ghi nhận điều chỉnh
        </Button>
      </DialogFooter>
    </form>
  );
}

export default function ContractsPage() {
  const { data: contracts = [], isPending, error, refetch } = useQuery({ queryKey: ["contracts"], queryFn: api.contracts });
  const { data: employees = [] } = useQuery({ queryKey: ["employees"], queryFn: api.employees });
  const [query, setQuery] = useState("");
  const [adjusting, setAdjusting] = useState(null);
  const [addending, setAddending] = useState(null); // hợp đồng đang lập phụ lục
  const [terminating, setTerminating] = useState(null); // { id, full_name, employee_code }
  const [renewing, setRenewing] = useState(null); // hợp đồng đang gia hạn
  const [viewingId, setViewingId] = useState(null); // user_id của nhân viên đang xem chi tiết
  const [editing, setEditing] = useState(null); // hồ sơ nhân viên đang sửa
  const [searchParams, setSearchParams] = useSearchParams();
  const rules = useMeta().payroll;
  const insuranceRate = rules?.insurance_rate ?? 0;

  // ?xem=<id> (từ tìm nhanh / trang Phòng ban) → mở chi tiết hợp đồng của nhân viên đó.
  useEffect(() => {
    const id = searchParams.get("xem");
    if (id) {
      setViewingId(Number(id));
      setSearchParams({}, { replace: true });
    }
  }, [searchParams, setSearchParams]);

  const employeeById = useMemo(() => new Map(employees.map((e) => [e.id, e])), [employees]);
  const viewing = viewingId != null ? employeeById.get(viewingId) ?? null : null;

  const filtered = useMemo(() => {
    const q = query.trim().toLowerCase();
    if (!q) return contracts;
    return contracts.filter((c) => [c.full_name, c.employee_code, c.department].some((v) => String(v).toLowerCase().includes(q)));
  }, [contracts, query]);

  const totals = useMemo(() => ({
    base: contracts.reduce((s, c) => s + c.base_salary, 0),
    allowance: contracts.reduce((s, c) => s + c.allowance, 0),
    insurance: contracts.reduce((s, c) => s + c.insurance_salary * insuranceRate, 0),
  }), [contracts, insuranceRate]);

  return (
    <div className="space-y-10">
      <PageHeader
        eyebrow="Tiền lương"
        title="Hợp đồng lao động"
        description="Thông số lương hiện hành chỉ xem; điều chỉnh lương phải có lý do và có hiệu lực từ tháng kế tiếp."
      />

      <div className="grid grid-cols-2 gap-3 lg:grid-cols-4 lg:gap-4">
        <RevealGroup step={70} itemClassName="h-full">
          <StatTile label="Số hợp đồng" value={<Count value={contracts.length} />} icon={FileSignature} hint="Đang hiệu lực" />
          <StatTile label="Tổng lương cơ bản" value={<MoneyShort value={totals.base} />} icon={Wallet} hint="Mỗi tháng" />
          <StatTile label="Tổng phụ cấp" value={<MoneyShort value={totals.allowance} />} icon={Users} hint="Mỗi tháng" />
          <StatTile label="BHXH người lao động" value={<MoneyShort value={totals.insurance} />} icon={ShieldCheck} hint={`${(insuranceRate * 100).toLocaleString("vi-VN", { maximumFractionDigits: 2 })}% lương đóng BHXH`} />
        </RevealGroup>
      </div>

      <ExpiringContractsPanel
        onTerminate={(row) => setTerminating({ id: row.contract_id, full_name: row.full_name, employee_code: row.employee_code })}
        onRenew={(row) => setRenewing({ id: row.contract_id, full_name: row.full_name, employee_code: row.employee_code })}
      />

      <Reveal delay={100}>
        <SearchField value={query} onChange={setQuery} placeholder="Tìm theo tên, mã nhân viên, phòng ban" label="Tìm hợp đồng" />
      </Reveal>

      {error ? (
        <ErrorState error={error} onRetry={refetch} />
      ) : isPending ? (
        <LoadingState rows={5} />
      ) : filtered.length === 0 ? (
        <EmptyState icon={FileSignature} title="Không có hợp đồng phù hợp" />
      ) : (
        <Reveal delay={160}>
          <div className="card overflow-hidden">
            <Table>
              <TableHeader>
                <TableRow className="hover:bg-transparent">
                  <TableHead>Nhân viên</TableHead>
                  <TableHead className="text-right">Lương cơ bản</TableHead>
                  <TableHead className="hidden text-right md:table-cell">Lương BHXH</TableHead>
                  <TableHead className="hidden text-right md:table-cell">Phụ cấp</TableHead>
                  <TableHead className="hidden text-center lg:table-cell">NPT</TableHead>
                  <TableHead className="hidden lg:table-cell">Ngày tạo</TableHead>
                  <TableHead className="w-14"><span className="sr-only">Thao tác</span></TableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                <AnimatePresence initial={false} mode="popLayout">
                  {filtered.map((c, i) => (
                    <motion.tr
                      key={c.id}
                      layout="position"
                      initial={{ opacity: 0, y: 8 }}
                      animate={{ opacity: 1, y: 0, transition: { ...SPRING, delay: Math.min(i, 12) * 0.025 } }}
                      exit={{ opacity: 0, transition: { duration: 0.15 } }}
                      transition={SPRING}
                      className="border-b border-border/60 transition-colors duration-200 hover:bg-muted/60"
                    >
                      <TableCell>
                        <div className="flex items-center gap-3">
                          <PersonAvatar name={c.full_name} seed={c.employee_code} src={c.avatar} size="sm" />
                          <span className="grid min-w-0">
                            <span className="text-[15px] font-medium text-foreground max-sm:whitespace-normal">{c.full_name}</span>
                            <span className="text-[13px] text-muted-foreground max-sm:whitespace-normal">
                              <span className="font-mono text-[12px]">HĐ-{String(c.id).padStart(3, "0")}</span> · {c.department}
                            </span>
                          </span>
                        </div>
                      </TableCell>
                      <TableCell className="tabular text-right text-foreground">{formatMoney(c.base_salary)}</TableCell>
                      <TableCell className="tabular hidden text-right text-foreground/85 md:table-cell">{formatMoney(c.insurance_salary)}</TableCell>
                      <TableCell className="tabular hidden text-right text-foreground/85 md:table-cell">
                        {formatMoney(c.allowance)}
                        <span className="block text-[12px] font-normal text-muted-foreground">{allowanceText(c.allowance_items)}</span>
                      </TableCell>
                      <TableCell className="tabular hidden text-center text-foreground/85 lg:table-cell">{c.dependents_count}</TableCell>
                      <TableCell className="tabular hidden text-foreground/85 lg:table-cell">{formatDate(c.created_at)}</TableCell>
                      <TableCell>
                        <DropdownMenu>
                          <DropdownMenuTrigger asChild>
                            <Button variant="ghost" size="icon-sm" aria-label={`Thao tác với ${c.full_name}`}>
                              <MoreHorizontal />
                            </Button>
                          </DropdownMenuTrigger>
                          <DropdownMenuContent align="end" className="w-52">
                            <DropdownMenuItem onSelect={() => setViewingId(c.user_id)}><Eye /> Xem chi tiết</DropdownMenuItem>
                            <DropdownMenuItem disabled={!employeeById.has(c.user_id)} onSelect={() => setEditing(employeeById.get(c.user_id))}>
                              <Pencil /> Sửa hồ sơ
                            </DropdownMenuItem>
                            <DropdownMenuSeparator />
                            <DropdownMenuItem onSelect={() => setAdjusting(c)}><Wallet /> Điều chỉnh lương</DropdownMenuItem>
                            <DropdownMenuItem onSelect={() => setAddending(c)}><FileSignature /> Lập phụ lục</DropdownMenuItem>
                            <DropdownMenuItem onSelect={() => setTerminating({ id: c.id, full_name: c.full_name, employee_code: c.employee_code })}>
                              <Ban /> Chấm dứt hợp đồng
                            </DropdownMenuItem>
                          </DropdownMenuContent>
                        </DropdownMenu>
                      </TableCell>
                    </motion.tr>
                  ))}
                </AnimatePresence>
              </TableBody>
            </Table>
          </div>
        </Reveal>
      )}

      <EmployeeDetailDialog
        employee={viewing}
        allowanceItems={contracts.find((c) => c.user_id === viewingId)?.allowance_items}
        onOpenChange={(o) => !o && setViewingId(null)}
        onEdit={(e) => { setViewingId(null); setEditing(e); }}
      />
      <EmployeeFormDialog open={Boolean(editing)} onOpenChange={(o) => !o && setEditing(null)} employee={editing} />

      <Dialog open={Boolean(adjusting)} onOpenChange={(o) => !o && setAdjusting(null)}>
        <DialogContent className="sm:max-w-xl">
          <DialogHeader>
            <DialogTitle>Điều chỉnh lương</DialogTitle>
            <DialogDescription>
              {adjusting?.full_name} · <span className="font-mono">{adjusting?.employee_code}</span>
            </DialogDescription>
          </DialogHeader>
          {adjusting && <SalaryAdjustmentForm contract={adjusting} onOpenChange={(o) => !o && setAdjusting(null)} />}
        </DialogContent>
      </Dialog>

      {addending && <AddendumDialog contract={addending} onOpenChange={(o) => !o && setAddending(null)} />}
      {terminating && <TerminateDialog contract={terminating} onOpenChange={(o) => !o && setTerminating(null)} />}
      {renewing && <RenewDialog contract={renewing} onOpenChange={(o) => !o && setRenewing(null)} />}
    </div>
  );
}
