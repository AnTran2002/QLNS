import { useState } from "react";
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { Clock, Send, XCircle } from "lucide-react";
import { toast } from "sonner";
import { Button } from "@/components/animate-ui/components/buttons/button";
import { EmptyState, ErrorState, FormError, LoadingState, PageHeader } from "@/components/app/kit";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";
import { Textarea } from "@/components/ui/textarea";
import { api } from "@/lib/api";
import { formatDate } from "@/lib/format";

export const OT_STATUS_LABEL = {
  PENDING: "Chờ duyệt",
  APPROVED: "Đã duyệt",
  REJECTED: "Từ chối",
  CANCELLED: "Đã huỷ",
};

/** Số ngày được tạo phiếu sau ngày làm thêm (khớp OvertimePolicy::REQUEST_DEADLINE_DAYS). */
export const REQUEST_DEADLINE_DAYS = 7;

/** Cộng n ngày vào một ngày dạng YYYY-MM-DD. */
/** Ngày theo giờ địa phương dạng YYYY-MM-DD (không dùng toISOString vì nó đổi sang UTC và lùi một ngày ở UTC+7). */
export function localDateKey(d = new Date()) {
  return [d.getFullYear(), String(d.getMonth() + 1).padStart(2, "0"), String(d.getDate()).padStart(2, "0")].join("-");
}

export function addDays(dateKey, n) {
  const d = new Date(`${dateKey}T00:00:00`);
  d.setDate(d.getDate() + n);
  return localDateKey(d);
}

/** Khớp OvertimePolicy::validateWindow và PayrollChangePolicy::validateReason ở backend. */
export function validateOvertimeForm({ date, start, end, reason, today }) {
  if (!date) return "Chọn ngày làm thêm";
  if (date > today) return "Không tạo phiếu cho ngày trong tương lai";
  if (today > addDays(date, REQUEST_DEADLINE_DAYS)) {
    return `Đã quá hạn ${REQUEST_DEADLINE_DAYS} ngày để tạo phiếu cho ngày này. Hãy nhờ Nhân sự mở phiếu ngoại lệ.`;
  }
  if (!start || !end) return "Nhập giờ bắt đầu và giờ kết thúc";
  const minutes = toMinutes(end) - toMinutes(start);
  if (minutes <= 0) return "Giờ kết thúc phải sau giờ bắt đầu";
  if (minutes > 240) return "Một phiếu làm thêm tối đa 4 giờ";
  const length = reason.trim().length;
  if (length < 10 || length > 500) return "Lý do cần từ 10 đến 500 ký tự";
  return "";
}

const toMinutes = (hhmm) => Number(hhmm.slice(0, 2)) * 60 + Number(hhmm.slice(3, 5));
const todayKey = () => localDateKey();

export default function EmployeeOvertimePage() {
  const queryClient = useQueryClient();
  const requestsQuery = useQuery({ queryKey: ["overtime", "mine"], queryFn: api.myOvertimeRequests });
  const [date, setDate] = useState("");
  const [start, setStart] = useState("17:30");
  const [end, setEnd] = useState("19:00");
  const [reason, setReason] = useState("");
  const [error, setError] = useState("");

  const createMutation = useMutation({
    mutationFn: (data) => api.createOvertimeRequest(data),
    onSuccess: () => {
      toast.success("Đã gửi phiếu làm thêm. Phiếu chỉ được tính OT sau khi Nhân sự duyệt.");
      setReason("");
      setError("");
      queryClient.invalidateQueries({ queryKey: ["overtime", "mine"] });
    },
    onError: (err) => setError(err.message),
  });

  const cancelMutation = useMutation({
    mutationFn: (id) => api.cancelOvertimeRequest(id),
    onSuccess: () => {
      toast.success("Đã huỷ phiếu");
      queryClient.invalidateQueries({ queryKey: ["overtime", "mine"] });
    },
    onError: (err) => toast.error(err.message),
  });

  function handleSubmit(event) {
    event.preventDefault();
    const msg = validateOvertimeForm({ date, start, end, reason, today: todayKey() });
    if (msg) return setError(msg);
    setError("");
    createMutation.mutate({ work_date: date, start_time: start, end_time: end, reason: reason.trim() });
  }

  const rows = requestsQuery.data ?? [];

  return (
    <div className="space-y-8">
      <PageHeader
        eyebrow="Công việc"
        title="Làm thêm giờ"
        description="Chỉ giờ làm thêm trên phiếu được Nhân sự duyệt mới được tính OT. Ở lại công ty không có phiếu sẽ không được tính."
      />

      <Card>
        <CardHeader>
          <CardTitle className="flex items-center gap-2"><Clock className="size-4" /> Gửi phiếu làm thêm</CardTitle>
          <CardDescription>Tối đa 4 giờ mỗi phiếu. Mỗi ngày chỉ có một phiếu hiệu lực.</CardDescription>
        </CardHeader>
        <CardContent>
          <form className="grid gap-4 sm:grid-cols-2" onSubmit={handleSubmit}>
            <div className="grid gap-2 sm:col-span-2">
              <Label htmlFor="ot-date">Ngày làm thêm</Label>
              <Input id="ot-date" type="date" max={todayKey()} min={addDays(todayKey(), -REQUEST_DEADLINE_DAYS)} value={date} onChange={(e) => setDate(e.target.value)} />
              <p className="text-[12.5px] text-muted-foreground">
                Chỉ tạo được phiếu trong {REQUEST_DEADLINE_DAYS} ngày kể từ ngày làm thêm.
                {date && ` Hạn tạo phiếu cho ngày này: ${formatDate(addDays(date, REQUEST_DEADLINE_DAYS))}.`}
              </p>
            </div>
            <div className="grid gap-2">
              <Label htmlFor="ot-start">Từ giờ</Label>
              <Input id="ot-start" type="time" value={start} onChange={(e) => setStart(e.target.value)} />
            </div>
            <div className="grid gap-2">
              <Label htmlFor="ot-end">Đến giờ</Label>
              <Input id="ot-end" type="time" value={end} onChange={(e) => setEnd(e.target.value)} />
            </div>
            <div className="grid gap-2 sm:col-span-2">
              <Label htmlFor="ot-reason">Công việc làm thêm</Label>
              <Textarea id="ot-reason" rows={3} value={reason} onChange={(e) => setReason(e.target.value)} placeholder="Từ 10 đến 500 ký tự" />
            </div>
            <div className="sm:col-span-2 space-y-3">
              <FormError message={error} />
              <Button type="submit" disabled={createMutation.isPending}>
                <Send /> {createMutation.isPending ? "Đang gửi…" : "Gửi phiếu"}
              </Button>
            </div>
          </form>
        </CardContent>
      </Card>

      <section aria-labelledby="ot-mine-title" className="space-y-3">
        <h2 id="ot-mine-title" className="font-display text-[18px] font-semibold tracking-[-0.02em]">Phiếu của tôi</h2>
        {requestsQuery.isPending ? (
          <LoadingState rows={3} />
        ) : requestsQuery.error ? (
          <ErrorState error={requestsQuery.error} onRetry={requestsQuery.refetch} />
        ) : rows.length === 0 ? (
          <EmptyState title="Chưa có phiếu làm thêm nào" />
        ) : (
          <Table>
            <TableHeader>
              <TableRow className="hover:bg-transparent">
                <TableHead>Ngày</TableHead>
                <TableHead>Khung giờ</TableHead>
                <TableHead>Trạng thái</TableHead>
                <TableHead>Ghi chú của Nhân sự</TableHead>
                <TableHead className="w-24"><span className="sr-only">Thao tác</span></TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {rows.map((r) => (
                <TableRow key={r.id}>
                  <TableCell>{formatDate(r.work_date)}</TableCell>
                  <TableCell className="tabular">{String(r.start_time).slice(0, 5)} – {String(r.end_time).slice(0, 5)}</TableCell>
                  <TableCell>{OT_STATUS_LABEL[r.status] ?? r.status}</TableCell>
                  <TableCell className="text-foreground/85">{r.review_note ?? "—"}</TableCell>
                  <TableCell>
                    {r.status === "PENDING" && (
                      <Button variant="ghost" size="sm" onClick={() => cancelMutation.mutate(r.id)} disabled={cancelMutation.isPending}>
                        <XCircle /> Huỷ
                      </Button>
                    )}
                  </TableCell>
                </TableRow>
              ))}
            </TableBody>
          </Table>
        )}
      </section>
    </div>
  );
}
