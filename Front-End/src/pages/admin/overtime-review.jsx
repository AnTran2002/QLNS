import { useState } from "react";
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { Check, X } from "lucide-react";
import { toast } from "sonner";
import { Button } from "@/components/animate-ui/components/buttons/button";
import { EmptyState, ErrorState, FormError, LoadingState, PageHeader } from "@/components/app/kit";
import { Badge } from "@/components/ui/badge";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from "@/components/animate-ui/components/radix/dialog";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from "@/components/ui/select";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";
import { Textarea } from "@/components/ui/textarea";
import { api } from "@/lib/api";
import { formatDate } from "@/lib/format";
import { localDateKey, OT_STATUS_LABEL } from "@/pages/employee/overtime";
import { otReasonError } from "@/pages/admin/overtime-check";

/** Khớp OvertimeRequestController::review: từ chối phải có lý do tối thiểu 3 ký tự. */
export function rejectNoteError(note) {
  return note.trim().length < 3 ? "Từ chối phiếu cần ghi lý do (tối thiểu 3 ký tự)" : "";
}

const currentMonth = () => localDateKey().slice(0, 7);

/**
 * HR mở phiếu ngoại lệ cho nhân viên đã quá hạn tạo phiếu. Phiếu chờ một HR khác duyệt.
 */
function LateRequestDialog({ open, onOpenChange, employees }) {
  const queryClient = useQueryClient();
  const [userId, setUserId] = useState("");
  const [date, setDate] = useState("");
  const [start, setStart] = useState("17:30");
  const [end, setEnd] = useState("19:00");
  const [reason, setReason] = useState("");
  const [lateReason, setLateReason] = useState("");
  const [error, setError] = useState("");

  const mutation = useMutation({
    mutationFn: (data) => api.createLateOvertimeRequest(data),
    onSuccess: () => {
      toast.success("Đã tạo phiếu ngoại lệ. Một Nhân sự khác cần duyệt.");
      queryClient.invalidateQueries({ queryKey: ["overtime"] });
      onOpenChange(false);
    },
    onError: (err) => setError(err.message),
  });

  function submit(event) {
    event.preventDefault();
    setError("");
    if (!userId) return setError("Chọn nhân viên");
    if (!date) return setError("Chọn ngày làm thêm");
    if (!start || !end || end <= start) return setError("Giờ kết thúc phải sau giờ bắt đầu");
    const msg = otReasonError(reason);
    if (msg) return setError(msg);
    if (lateReason.trim().length < 10) return setError("Lý do quá hạn cần từ 10 đến 500 ký tự");
    mutation.mutate({
      user_id: Number(userId),
      work_date: date,
      start_time: start,
      end_time: end,
      reason: reason.trim(),
      late_reason: lateReason.trim(),
    });
  }

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="sm:max-w-lg">
        <DialogHeader>
          <DialogTitle>Tạo phiếu ngoại lệ (quá hạn)</DialogTitle>
          <DialogDescription>Chỉ dùng khi nhân viên không tạo phiếu trong hạn. Lý do quá hạn được lưu lại.</DialogDescription>
        </DialogHeader>
        <form className="grid gap-4" onSubmit={submit}>
          <div className="grid gap-2">
            <Label>Nhân viên</Label>
            <Select value={userId} onValueChange={setUserId}>
              <SelectTrigger aria-label="Chọn nhân viên" className="w-full"><SelectValue placeholder="Chọn nhân viên" /></SelectTrigger>
              <SelectContent>
                {employees.map((e) => (
                  <SelectItem key={e.id} value={String(e.id)}>{e.full_name} · {e.employee_code}</SelectItem>
                ))}
              </SelectContent>
            </Select>
          </div>
          <div className="grid gap-2 sm:grid-cols-3">
            <div className="grid gap-2 sm:col-span-1">
              <Label htmlFor="late-date">Ngày làm thêm</Label>
              <Input id="late-date" type="date" value={date} max={localDateKey()} onChange={(e) => setDate(e.target.value)} />
            </div>
            <div className="grid gap-2">
              <Label htmlFor="late-start">Từ giờ</Label>
              <Input id="late-start" type="time" value={start} onChange={(e) => setStart(e.target.value)} />
            </div>
            <div className="grid gap-2">
              <Label htmlFor="late-end">Đến giờ</Label>
              <Input id="late-end" type="time" value={end} onChange={(e) => setEnd(e.target.value)} />
            </div>
          </div>
          <div className="grid gap-2">
            <Label htmlFor="late-work">Công việc làm thêm</Label>
            <Textarea id="late-work" rows={2} value={reason} onChange={(e) => setReason(e.target.value)} placeholder="Từ 10 đến 500 ký tự" />
          </div>
          <div className="grid gap-2">
            <Label htmlFor="late-why">Lý do quá hạn</Label>
            <Textarea id="late-why" rows={2} value={lateReason} onChange={(e) => setLateReason(e.target.value)} placeholder="Từ 10 đến 500 ký tự" />
          </div>
          <FormError message={error} />
          <DialogFooter>
            <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>Huỷ</Button>
            <Button type="submit" disabled={mutation.isPending}>{mutation.isPending ? "Đang lưu…" : "Tạo phiếu ngoại lệ"}</Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  );
}

export default function OvertimeReviewPage() {
  const queryClient = useQueryClient();
  const [status, setStatus] = useState("PENDING");
  const [month, setMonth] = useState(currentMonth());
  const [rejectingId, setRejectingId] = useState(null);
  const [lateOpen, setLateOpen] = useState(false);
  const rosterQuery = useQuery({ queryKey: ["payroll", "roster"], queryFn: api.payrollRoster });
  const [rejectNote, setRejectNote] = useState("");
  const [error, setError] = useState("");

  const requestsQuery = useQuery({
    queryKey: ["overtime", "requests", status, month],
    queryFn: () => api.overtimeRequests({ status: status === "ALL" ? undefined : status, month }),
  });
  const totalsQuery = useQuery({
    queryKey: ["overtime", "totals", month],
    queryFn: () => api.overtimeTotals(month),
  });

  const reviewMutation = useMutation({
    mutationFn: (payload) => api.reviewOvertimeRequest(payload),
    onSuccess: (_res, vars) => {
      toast.success(vars.decision === "APPROVED" ? "Đã duyệt phiếu làm thêm" : "Đã từ chối phiếu làm thêm");
      setRejectingId(null);
      setRejectNote("");
      setError("");
      queryClient.invalidateQueries({ queryKey: ["overtime"] });
    },
    onError: (err) => setError(err.message),
  });

  function reject(id) {
    const msg = rejectNoteError(rejectNote);
    if (msg) return setError(msg);
    reviewMutation.mutate({ id, decision: "REJECTED", note: rejectNote.trim() });
  }

  const rows = requestsQuery.data ?? [];
  const totals = totalsQuery.data ?? [];

  return (
    <div className="space-y-8">
      <PageHeader
        eyebrow="Nhân sự"
        title="Duyệt làm thêm giờ"
        description="Xác nhận đúng là làm thêm thì duyệt. Chỉ phiếu đã duyệt được tính OT khi chấm lương."
        actions={
          <Input type="month" aria-label="Chọn tháng" className="w-44" value={month} onChange={(e) => setMonth(e.target.value)} />
        }
      />

      <Card>
        <CardHeader>
          <CardTitle>Phiếu làm thêm</CardTitle>
          <CardDescription>Người tạo phiếu không được tự duyệt phiếu của mình.</CardDescription>
        </CardHeader>
        <CardContent className="space-y-4">
          <div className="flex flex-wrap items-center justify-between gap-3">
            <Select value={status} onValueChange={setStatus}>
            <SelectTrigger aria-label="Lọc trạng thái" className="w-48"><SelectValue /></SelectTrigger>
            <SelectContent>
              <SelectItem value="PENDING">Chờ duyệt</SelectItem>
              <SelectItem value="APPROVED">Đã duyệt</SelectItem>
              <SelectItem value="REJECTED">Từ chối</SelectItem>
              <SelectItem value="ALL">Tất cả</SelectItem>
            </SelectContent>
          </Select>
            <Button variant="outline" size="sm" onClick={() => setLateOpen(true)}>Tạo phiếu ngoại lệ</Button>
          </div>

          {requestsQuery.isPending ? (
            <LoadingState rows={3} />
          ) : requestsQuery.error ? (
            <ErrorState error={requestsQuery.error} onRetry={requestsQuery.refetch} />
          ) : rows.length === 0 ? (
            <EmptyState title="Không có phiếu nào" />
          ) : (
            <Table>
              <TableHeader>
                <TableRow className="hover:bg-transparent">
                  <TableHead>Nhân viên</TableHead>
                  <TableHead>Ngày</TableHead>
                  <TableHead>Khung giờ</TableHead>
                  <TableHead>Công việc</TableHead>
                  <TableHead>Trạng thái</TableHead>
                  <TableHead className="text-right">Thao tác</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                {rows.map((r) => (
                  <TableRow key={r.id}>
                    <TableCell>
                      <span className="font-medium">{r.full_name}</span>{" "}
                      <span className="font-mono text-[12px] text-muted-foreground">{r.employee_code}</span>
                    </TableCell>
                    <TableCell>{formatDate(r.work_date)}</TableCell>
                    <TableCell className="tabular">{String(r.start_time).slice(0, 5)} – {String(r.end_time).slice(0, 5)}</TableCell>
                    <TableCell className="max-w-xs truncate">{r.reason}</TableCell>
                    <TableCell>{OT_STATUS_LABEL[r.status] ?? r.status}</TableCell>
                    <TableCell className="text-right">
                      {r.status === "PENDING" && rejectingId !== r.id && (
                        <div className="flex justify-end gap-2">
                          <Button size="sm" onClick={() => reviewMutation.mutate({ id: r.id, decision: "APPROVED" })} disabled={reviewMutation.isPending}>
                            <Check /> Duyệt
                          </Button>
                          <Button variant="outline" size="sm" onClick={() => { setRejectingId(r.id); setError(""); }}>
                            <X /> Từ chối
                          </Button>
                        </div>
                      )}
                      {rejectingId === r.id && (
                        <div className="ml-auto grid max-w-xs gap-2 text-left">
                          <Textarea rows={2} aria-label="Lý do từ chối" value={rejectNote} onChange={(e) => setRejectNote(e.target.value)} placeholder="Lý do từ chối" />
                          <FormError message={error} />
                          <div className="flex gap-2">
                            <Button variant="outline" size="sm" onClick={() => setRejectingId(null)}>Huỷ</Button>
                            <Button size="sm" onClick={() => reject(r.id)} disabled={reviewMutation.isPending}>Xác nhận từ chối</Button>
                          </div>
                        </div>
                      )}
                    </TableCell>
                  </TableRow>
                ))}
              </TableBody>
            </Table>
          )}
        </CardContent>
      </Card>

      <Card>
        <CardHeader>
          <CardTitle>Tổng giờ làm thêm đã duyệt trong tháng</CardTitle>
          <CardDescription>Chỉ tính phần giờ trên phiếu đã duyệt, giao với giờ làm thêm thực tế. Giới hạn 40 giờ/tháng.</CardDescription>
        </CardHeader>
        <CardContent>
          {totalsQuery.isPending ? (
            <LoadingState rows={2} />
          ) : totals.length === 0 ? (
            <EmptyState title="Chưa có giờ làm thêm được duyệt trong tháng này" />
          ) : (
            <Table>
              <TableHeader>
                <TableRow className="hover:bg-transparent">
                  <TableHead>Nhân viên</TableHead>
                  <TableHead className="text-right">Giờ OT đã duyệt</TableHead>
                  <TableHead>Giới hạn</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                {totals.map((t) => (
                  <TableRow key={t.user_id}>
                    <TableCell>
                      <span className="font-medium">{t.full_name}</span>{" "}
                      <span className="font-mono text-[12px] text-muted-foreground">{t.employee_code}</span>
                    </TableCell>
                    <TableCell className="tabular text-right font-medium">{Number(t.approved_ot_hours).toFixed(2)} giờ</TableCell>
                    <TableCell>
                      {t.over_limit ? <Badge variant="destructive">Vượt {t.monthly_limit} giờ</Badge> : <span className="text-muted-foreground">Trong giới hạn</span>}
                    </TableCell>
                  </TableRow>
                ))}
              </TableBody>
            </Table>
          )}
        </CardContent>
      </Card>
      {lateOpen && <LateRequestDialog open={lateOpen} onOpenChange={setLateOpen} employees={rosterQuery.data ?? []} />}
    </div>
  );
}
