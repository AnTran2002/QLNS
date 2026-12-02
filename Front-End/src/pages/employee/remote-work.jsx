import { useState } from "react";
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { Briefcase, Send, XCircle } from "lucide-react";
import { toast } from "sonner";
import { Button } from "@/components/animate-ui/components/buttons/button";
import { EmptyState, ErrorState, FormError, LoadingState, PageHeader } from "@/components/app/kit";
import { Badge } from "@/components/ui/badge";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from "@/components/ui/select";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";
import { Textarea } from "@/components/ui/textarea";
import { api } from "@/lib/api";
import { formatDate } from "@/lib/format";

export const REMOTE_MONTHLY_DAYS = 4;
export const TRIP_MAX_WORKDAYS = 31;
export const REPORT_MIN = 50;
export const REPORT_MAX = 2000;

export const WL_STATUS_LABEL = { PENDING: "Chờ duyệt", APPROVED: "Đã duyệt", REJECTED: "Từ chối", CANCELLED: "Đã huỷ" };
export const WL_TYPE_LABEL = { REMOTE: "Làm từ xa", BUSINESS_TRIP: "Công tác" };

/** Số ngày làm việc (T2–T6) từ start đến end (YYYY-MM-DD, gồm cả hai đầu). Tính theo giờ địa phương, không dùng toISOString. */
export function countWorkdays(start, end) {
  let n = 0;
  const d = new Date(`${start}T00:00:00`);
  const last = new Date(`${end}T00:00:00`);
  while (d <= last) {
    const day = d.getDay();
    if (day !== 0 && day !== 6) n += 1;
    d.setDate(d.getDate() + 1);
  }
  return n;
}

/** Kiểm tra phiếu phía client, khớp WorkLocationPolicy ở backend. */
export function validateWorkLocation({ type, start, end, purpose, today, remainingDays }) {
  if (!type) return "Chọn loại phiếu";
  if (!start || !end || end < start) return "Ngày kết thúc phải sau hoặc bằng ngày bắt đầu";
  if (start < today) return "Phiếu phải được tạo trước ngày bắt đầu";
  const days = countWorkdays(start, end);
  if (days === 0) return "Khoảng ngày không có ngày làm việc";
  const len = purpose.trim().length;
  if (len < 10 || len > 500) return "Mục đích cần từ 10 đến 500 ký tự";
  if (type === "REMOTE") {
    if (start.slice(0, 7) !== end.slice(0, 7)) return "Phiếu làm từ xa phải nằm trong một tháng";
    if (days > REMOTE_MONTHLY_DAYS) return `Mỗi phiếu làm từ xa tối đa ${REMOTE_MONTHLY_DAYS} ngày`;
    if (days > remainingDays) return `Chỉ còn ${remainingDays} ngày làm từ xa trong tháng này`;
  } else if (days > TRIP_MAX_WORKDAYS) {
    return `Phiếu công tác tối đa ${TRIP_MAX_WORKDAYS} ngày làm việc`;
  }
  return "";
}

export function validateReport(content) {
  const len = content.trim().length;
  if (len < REPORT_MIN || len > REPORT_MAX) return `Báo cáo cần từ ${REPORT_MIN} đến ${REPORT_MAX} ký tự`;
  return "";
}

const todayKey = () => {
  const d = new Date();
  return [d.getFullYear(), String(d.getMonth() + 1).padStart(2, "0"), String(d.getDate()).padStart(2, "0")].join("-");
};

/** Các thứ Hai của 8 tuần gần nhất (khớp lưới báo cáo ở backend). */
export function lastMondays() {
  const now = new Date();
  const offset = (now.getDay() + 6) % 7;
  const monday = new Date(now.getFullYear(), now.getMonth(), now.getDate() - offset);
  return Array.from({ length: 8 }, (_, i) => {
    const d = new Date(monday.getFullYear(), monday.getMonth(), monday.getDate() - i * 7);
    return [d.getFullYear(), String(d.getMonth() + 1).padStart(2, "0"), String(d.getDate()).padStart(2, "0")].join("-");
  });
}

export default function RemoteWorkPage() {
  const queryClient = useQueryClient();
  const requestsQuery = useQuery({ queryKey: ["remote", "mine"], queryFn: api.myWorkLocationRequests });
  const reportsQuery = useQuery({ queryKey: ["remote", "reports"], queryFn: api.myWeeklyReports });
  const [type, setType] = useState("REMOTE");
  const [start, setStart] = useState("");
  const [end, setEnd] = useState("");
  const [purpose, setPurpose] = useState("");
  const [error, setError] = useState("");
  const [reportWeek, setReportWeek] = useState("");
  const [reportText, setReportText] = useState("");
  const [reportError, setReportError] = useState("");

  const requests = requestsQuery.data ?? [];
  const month = start ? start.slice(0, 7) : todayKey().slice(0, 7);
  const usedRemote = requests
    .filter((r) => r.type === "REMOTE" && (r.status === "PENDING" || r.status === "APPROVED") && String(r.start_date).slice(0, 7) === month)
    .reduce((s, r) => s + Number(r.days), 0);
  const remainingDays = Math.max(0, REMOTE_MONTHLY_DAYS - usedRemote);

  const createMutation = useMutation({
    mutationFn: (data) => api.createWorkLocationRequest(data),
    onSuccess: () => {
      toast.success("Đã gửi phiếu. HR duyệt xong mới được ghi nhận ngày công.");
      setPurpose("");
      setError("");
      queryClient.invalidateQueries({ queryKey: ["remote"] });
    },
    onError: (err) => setError(err.message),
  });
  const cancelMutation = useMutation({
    mutationFn: (id) => api.cancelWorkLocationRequest(id),
    onSuccess: () => {
      toast.success("Đã huỷ phiếu");
      queryClient.invalidateQueries({ queryKey: ["remote", "mine"] });
    },
    onError: (err) => toast.error(err.message),
  });
  const reportMutation = useMutation({
    mutationFn: (data) => api.submitWeeklyReport(data),
    onSuccess: () => {
      toast.success("Đã nộp báo cáo công việc tuần");
      setReportText("");
      setReportError("");
      queryClient.invalidateQueries({ queryKey: ["remote", "reports"] });
    },
    onError: (err) => setReportError(err.message),
  });

  function handleSubmit(event) {
    event.preventDefault();
    const msg = validateWorkLocation({ type, start, end, purpose, today: todayKey(), remainingDays });
    if (msg) return setError(msg);
    setError("");
    createMutation.mutate({ type, start_date: start, end_date: end, purpose: purpose.trim() });
  }

  function handleReport(event) {
    event.preventDefault();
    const msg = validateReport(reportText);
    if (msg) return setReportError(msg);
    if (!reportWeek) return setReportError("Chọn tuần cần báo cáo");
    setReportError("");
    reportMutation.mutate({ week_start: reportWeek, content: reportText.trim() });
  }

  const reports = reportsQuery.data ?? [];
  const weeks = lastMondays();

  return (
    <div className="space-y-8">
      <PageHeader
        eyebrow="Công việc"
        title="Làm từ xa và công tác"
        description={`Làm từ xa tối đa ${REMOTE_MONTHLY_DAYS} ngày/tháng. Công tác được tính đủ ngày công. Phiếu cần HR duyệt.`}
      />

      <Card>
        <CardHeader>
          <CardTitle className="flex items-center gap-2"><Briefcase className="size-4" /> Gửi phiếu</CardTitle>
          <CardDescription>
            {type === "REMOTE" ? `Còn ${remainingDays} ngày làm từ xa trong tháng ${month}.` : "Mỗi ngày làm việc trong phiếu được tính đủ ngày công."}
          </CardDescription>
        </CardHeader>
        <CardContent>
          <form className="grid gap-4 sm:grid-cols-2" onSubmit={handleSubmit}>
            <div className="grid gap-2 sm:col-span-2">
              <Label>Loại phiếu</Label>
              <Select value={type} onValueChange={setType}>
                <SelectTrigger aria-label="Loại phiếu" className="w-full"><SelectValue /></SelectTrigger>
                <SelectContent>
                  <SelectItem value="REMOTE">Làm từ xa</SelectItem>
                  <SelectItem value="BUSINESS_TRIP">Công tác</SelectItem>
                </SelectContent>
              </Select>
            </div>
            <div className="grid gap-2">
              <Label htmlFor="wl-start">Từ ngày</Label>
              <Input id="wl-start" type="date" min={todayKey()} value={start} onChange={(e) => setStart(e.target.value)} />
            </div>
            <div className="grid gap-2">
              <Label htmlFor="wl-end">Đến ngày</Label>
              <Input id="wl-end" type="date" min={start || todayKey()} value={end} onChange={(e) => setEnd(e.target.value)} />
            </div>
            <div className="grid gap-2 sm:col-span-2">
              <Label htmlFor="wl-purpose">Mục đích</Label>
              <Textarea id="wl-purpose" rows={2} value={purpose} onChange={(e) => setPurpose(e.target.value)} placeholder="Từ 10 đến 500 ký tự" />
            </div>
            <div className="sm:col-span-2 space-y-3">
              <FormError message={error} />
              <Button type="submit" disabled={createMutation.isPending}><Send /> {createMutation.isPending ? "Đang gửi…" : "Gửi phiếu"}</Button>
            </div>
          </form>
        </CardContent>
      </Card>

      <section aria-labelledby="wl-mine" className="space-y-3">
        <h2 id="wl-mine" className="font-display text-[18px] font-semibold tracking-[-0.02em]">Phiếu của tôi</h2>
        {requestsQuery.isPending ? (
          <LoadingState rows={2} />
        ) : requestsQuery.error ? (
          <ErrorState error={requestsQuery.error} onRetry={requestsQuery.refetch} />
        ) : requests.length === 0 ? (
          <EmptyState title="Chưa có phiếu nào" />
        ) : (
          <Table>
            <TableHeader>
              <TableRow className="hover:bg-transparent">
                <TableHead>Loại</TableHead>
                <TableHead>Thời gian</TableHead>
                <TableHead className="text-right">Số ngày</TableHead>
                <TableHead>Trạng thái</TableHead>
                <TableHead>Ghi chú HR</TableHead>
                <TableHead className="w-24"><span className="sr-only">Thao tác</span></TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {requests.map((r) => (
                <TableRow key={r.id}>
                  <TableCell>{WL_TYPE_LABEL[r.type]}</TableCell>
                  <TableCell>{formatDate(r.start_date)} – {formatDate(r.end_date)}</TableCell>
                  <TableCell className="tabular text-right">{r.days}</TableCell>
                  <TableCell><Badge variant="outline">{WL_STATUS_LABEL[r.status] ?? r.status}</Badge></TableCell>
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

      <section aria-labelledby="wr-title" className="space-y-4">
        <h2 id="wr-title" className="font-display text-[18px] font-semibold tracking-[-0.02em]">Báo cáo công việc hằng tuần</h2>
        <p className="text-[13px] text-muted-foreground">
          Tuần có ngày làm từ xa đã được duyệt thì bắt buộc nộp báo cáo. Nêu rõ công việc đã làm trong tuần.
        </p>
        {reportsQuery.isPending ? (
          <LoadingState rows={2} />
        ) : reportsQuery.error ? (
          <ErrorState error={reportsQuery.error} onRetry={reportsQuery.refetch} />
        ) : (
          <ul className="divide-y divide-border rounded-xl border border-border">
            {reports.map((w) => (
              <li key={w.week_start} className="flex flex-wrap items-center justify-between gap-3 px-4 py-3 text-[14px]">
                <span>Tuần từ {formatDate(w.week_start)}</span>
                <span className="flex items-center gap-2">
                  {w.required && <Badge variant="destructive">Bắt buộc</Badge>}
                  {w.report ? <Badge variant="outline">Đã nộp</Badge> : w.required ? <Badge variant="destructive">Chưa nộp</Badge> : null}
                </span>
              </li>
            ))}
          </ul>
        )}

        <form className="grid gap-3" onSubmit={handleReport}>
          <div className="grid gap-2 sm:max-w-xs">
            <Label>Tuần báo cáo</Label>
            <Select value={reportWeek} onValueChange={setReportWeek}>
              <SelectTrigger aria-label="Tuần báo cáo" className="w-full"><SelectValue placeholder="Chọn tuần" /></SelectTrigger>
              <SelectContent>
                {weeks.map((w) => <SelectItem key={w} value={w}>Tuần từ {formatDate(w)}</SelectItem>)}
              </SelectContent>
            </Select>
          </div>
          <div className="grid gap-2">
            <Label htmlFor="wr-content">Nội dung báo cáo</Label>
            <Textarea id="wr-content" rows={4} value={reportText} onChange={(e) => setReportText(e.target.value)} placeholder="Từ 50 đến 2000 ký tự" />
          </div>
          <FormError message={reportError} />
          <div>
            <Button type="submit" disabled={reportMutation.isPending}>{reportMutation.isPending ? "Đang nộp…" : "Nộp báo cáo"}</Button>
          </div>
        </form>
      </section>
    </div>
  );
}
