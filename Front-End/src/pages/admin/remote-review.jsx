import { useState } from "react";
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { Check, X } from "lucide-react";
import { toast } from "sonner";
import { Button } from "@/components/animate-ui/components/buttons/button";
import { EmptyState, ErrorState, FormError, LoadingState, PageHeader } from "@/components/app/kit";
import { Badge } from "@/components/ui/badge";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from "@/components/ui/select";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";
import { Textarea } from "@/components/ui/textarea";
import { useAuth } from "@/hooks/use-auth";
import { api } from "@/lib/api";
import { formatDate } from "@/lib/format";
import { lastMondays, WL_STATUS_LABEL, WL_TYPE_LABEL } from "@/pages/employee/remote-work";

/** Khớp WorkLocationController::review: từ chối cần lý do tối thiểu 3 ký tự. */
export function rejectNoteError(note) {
  return note.trim().length < 3 ? "Từ chối phiếu cần ghi lý do (tối thiểu 3 ký tự)" : "";
}

const currentMonth = () => {
  const d = new Date();
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, "0")}`;
};

export default function RemoteReviewPage() {
  const queryClient = useQueryClient();
  const { user } = useAuth();
  const isOwn = (row) => Number(row.user_id) === Number(user?.id);
  const [status, setStatus] = useState("PENDING");
  const [month, setMonth] = useState(currentMonth());
  const [rejectingId, setRejectingId] = useState(null);
  const [rejectNote, setRejectNote] = useState("");
  const [error, setError] = useState("");
  const [week, setWeek] = useState(lastMondays()[0]);

  const requestsQuery = useQuery({
    queryKey: ["remote", "requests", status, month],
    queryFn: () => api.workLocationRequests({ status: status === "ALL" ? undefined : status, month }),
  });
  const missingQuery = useQuery({
    queryKey: ["remote", "missing", week],
    queryFn: () => api.missingWeeklyReports(week),
  });

  const reviewMutation = useMutation({
    mutationFn: (payload) => api.reviewWorkLocationRequest(payload),
    onSuccess: (_res, vars) => {
      toast.success(vars.decision === "APPROVED" ? "Đã duyệt và ghi ngày công" : "Đã từ chối phiếu");
      setRejectingId(null);
      setRejectNote("");
      setError("");
      queryClient.invalidateQueries({ queryKey: ["remote"] });
    },
    onError: (err) => setError(err.message),
  });

  function reject(id) {
    const msg = rejectNoteError(rejectNote);
    if (msg) return setError(msg);
    reviewMutation.mutate({ id, decision: "REJECTED", note: rejectNote.trim() });
  }

  const rows = requestsQuery.data ?? [];
  const missing = missingQuery.data ?? [];

  return (
    <div className="space-y-8">
      <PageHeader
        eyebrow="Nhân sự"
        title="Làm từ xa và công tác"
        description="Duyệt phiếu làm từ xa và công tác. Duyệt xong, các ngày được ghi vào chấm công. Người tạo phiếu không tự duyệt."
        actions={<Input type="month" aria-label="Chọn tháng" className="w-44" value={month} onChange={(e) => setMonth(e.target.value)} />}
      />

      <Card>
        <CardHeader>
          <CardTitle>Phiếu</CardTitle>
          <CardDescription>Lọc theo trạng thái và tháng bắt đầu.</CardDescription>
        </CardHeader>
        <CardContent className="space-y-4">
          <Select value={status} onValueChange={setStatus}>
            <SelectTrigger aria-label="Lọc trạng thái" className="w-48"><SelectValue /></SelectTrigger>
            <SelectContent>
              <SelectItem value="PENDING">Chờ duyệt</SelectItem>
              <SelectItem value="APPROVED">Đã duyệt</SelectItem>
              <SelectItem value="REJECTED">Từ chối</SelectItem>
              <SelectItem value="ALL">Tất cả</SelectItem>
            </SelectContent>
          </Select>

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
                  <TableHead>Loại</TableHead>
                  <TableHead>Thời gian</TableHead>
                  <TableHead className="text-right">Số ngày</TableHead>
                  <TableHead>Mục đích</TableHead>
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
                    <TableCell>{WL_TYPE_LABEL[r.type]}</TableCell>
                    <TableCell>{formatDate(r.start_date)} – {formatDate(r.end_date)}</TableCell>
                    <TableCell className="tabular text-right">{r.days}</TableCell>
                    <TableCell className="max-w-xs truncate">{r.purpose}</TableCell>
                    <TableCell><Badge variant="outline">{WL_STATUS_LABEL[r.status] ?? r.status}</Badge></TableCell>
                    <TableCell className="text-right">
                      {r.status === "PENDING" && isOwn(r) && (
                        <span className="text-sm text-muted-foreground">Phiếu của bạn, cần HR khác duyệt</span>
                      )}
                      {r.status === "PENDING" && !isOwn(r) && rejectingId !== r.id && (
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
          <CardTitle>Nhân viên chưa nộp báo cáo tuần</CardTitle>
          <CardDescription>Những người có ngày làm từ xa đã duyệt trong tuần nhưng chưa nộp báo cáo.</CardDescription>
        </CardHeader>
        <CardContent className="space-y-4">
          <Select value={week} onValueChange={setWeek}>
            <SelectTrigger aria-label="Chọn tuần" className="w-64"><SelectValue /></SelectTrigger>
            <SelectContent>
              {lastMondays().map((w) => <SelectItem key={w} value={w}>Tuần từ {formatDate(w)}</SelectItem>)}
            </SelectContent>
          </Select>
          {missingQuery.isPending ? (
            <LoadingState rows={2} />
          ) : missing.length === 0 ? (
            <EmptyState title="Không có ai thiếu báo cáo tuần này" />
          ) : (
            <ul className="divide-y divide-border rounded-xl border border-border">
              {missing.map((m) => (
                <li key={m.user_id} className="flex items-center justify-between px-4 py-3 text-[14px]">
                  <span className="font-medium">{m.full_name}</span>
                  <span className="font-mono text-[12px] text-muted-foreground">{m.employee_code}</span>
                </li>
              ))}
            </ul>
          )}
        </CardContent>
      </Card>
    </div>
  );
}
